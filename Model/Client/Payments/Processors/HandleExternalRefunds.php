<?php
/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Model\Client\Payments\Processors;

use Magento\Framework\Api\FilterBuilder;
use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Framework\Api\SortOrderBuilder;
use Magento\Sales\Api\CreditmemoRepositoryInterface;
use Magento\Sales\Api\Data\CreditmemoInterface;
use Magento\Sales\Api\Data\InvoiceInterface;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\OrderStatusHistoryRepositoryInterface;
use Magento\Sales\Api\TransactionRepositoryInterface;
use Mollie\Api\Resources\Payment;
use Mollie\Api\Resources\Refund;
use Mollie\Payment\Config;
use Mollie\Payment\Model\Client\PaymentProcessorInterface;
use Mollie\Payment\Model\Client\ProcessTransactionResponse;
use Mollie\Payment\Service\Mollie\Order\CreateCreditmemoFromRefund;
use Mollie\Payment\Service\Order\OrderCommentHistory;

class HandleExternalRefunds implements PaymentProcessorInterface
{
    private const CLOCK_SKEW_IN_SECONDS = 300;

    public function __construct(
        private readonly SearchCriteriaBuilder $searchCriteriaBuilder,
        private readonly FilterBuilder $filterBuilder,
        private readonly TransactionRepositoryInterface $transactionRepository,
        private readonly CreateCreditmemoFromRefund $createCreditmemoFromRefund,
        private readonly Config $config,
        private readonly OrderCommentHistory $orderCommentHistory,
        private readonly OrderStatusHistoryRepositoryInterface $orderStatusHistoryRepository,
        private readonly CreditmemoRepositoryInterface $creditmemoRepository,
        private readonly SortOrderBuilder $sortOrderBuilder,
    ) {}

    public function process(
        OrderInterface $magentoOrder,
        Payment $molliePayment,
        string $type,
        ProcessTransactionResponse $response,
    ): ?ProcessTransactionResponse {
        $unprocessedRefunds = $this->getUnprocessedRefunds($magentoOrder, $molliePayment);

        if ($unprocessedRefunds === []) {
            return $response;
        }

        if (!$this->config->createCreditmemoForExternalRefunds(storeId($magentoOrder->getStoreId()))) {
            $this->addCommentsForSkippedRefunds($magentoOrder, $unprocessedRefunds);

            return $response;
        }

        $invoices = $magentoOrder->getInvoiceCollection();
        /** @var InvoiceInterface $invoice */
        $invoice = $invoices->getFirstItem();
        foreach ($unprocessedRefunds as $refund) {
            $this->createCreditmemoFromRefund->execute($magentoOrder, $invoice, $refund);
        }

        return $response;
    }

    /**
     * @return Refund[]
     */
    private function getUnprocessedRefunds(OrderInterface $order, Payment $molliePayment): array
    {
        $transactions = $this->getTransactions($order);

        $refunds = array_values(array_filter(
            iterator_to_array($molliePayment->refunds()),
            fn (Refund $refund): bool => !in_array($refund->id, $transactions, true),
        ));

        return $this->removeLegacyRefunds($order, $refunds);
    }

    /**
     * Module v2.x did not store the Mollie refund ID. Magento generated "<payment_id>-refund" as transaction ID
     * instead, shared by all refunds of the payment. Every credit memo with that transaction ID stands for one
     * refund that is already processed, so remove one refund per legacy credit memo: preferably the one with the
     * same amount, otherwise the oldest one. Only refunds created before the credit memo qualify, so refunds made
     * after the upgrade are never mistaken for a legacy refund.
     *
     * @param Refund[] $refunds
     * @return Refund[]
     */
    private function removeLegacyRefunds(OrderInterface $order, array $refunds): array
    {
        if ($refunds === []) {
            return [];
        }

        usort(
            $refunds,
            fn (Refund $left, Refund $right): int => strcmp((string) $left->createdAt, (string) $right->createdAt),
        );

        foreach ($this->getLegacyCreditmemos($order) as $creditmemo) {
            if ($refunds === []) {
                break;
            }

            $candidates = array_filter(
                $refunds,
                fn (Refund $refund): bool => $this->isCreatedBefore($refund, $creditmemo),
            );

            if ($candidates === []) {
                continue;
            }

            $index = $this->findRefundWithSameAmount($candidates, $creditmemo) ?? array_key_first($candidates);
            unset($refunds[$index]);
        }

        return array_values($refunds);
    }

    /**
     * The refund is created in Mollie before Magento saves the credit memo. Allow some clock skew between both.
     */
    private function isCreatedBefore(Refund $refund, CreditmemoInterface $creditmemo): bool
    {
        if (empty($refund->createdAt) || empty($creditmemo->getCreatedAt())) {
            return true;
        }

        $refundCreatedAt = strtotime($refund->createdAt);
        $creditmemoCreatedAt = strtotime($creditmemo->getCreatedAt() . ' UTC');
        if ($refundCreatedAt === false || $creditmemoCreatedAt === false) {
            return true;
        }

        return $refundCreatedAt <= $creditmemoCreatedAt + self::CLOCK_SKEW_IN_SECONDS;
    }

    /**
     * @param Refund[] $refunds
     */
    private function findRefundWithSameAmount(array $refunds, CreditmemoInterface $creditmemo): ?int
    {
        $amounts = [
            number_format((float) $creditmemo->getGrandTotal(), 2, '.', ''),
            number_format((float) $creditmemo->getBaseGrandTotal(), 2, '.', ''),
        ];

        foreach ($refunds as $index => $refund) {
            if (in_array(number_format((float) $refund->amount->value, 2, '.', ''), $amounts, true)) {
                return $index;
            }
        }

        return null;
    }

    /**
     * @return CreditmemoInterface[]
     */
    private function getLegacyCreditmemos(OrderInterface $order): array
    {
        $searchCriteria = $this->searchCriteriaBuilder
            ->addFilter('order_id', $order->getEntityId())
            ->addFilter('transaction_id', '%-refund', 'like')
            ->addSortOrder(
                $this->sortOrderBuilder->setField('entity_id')->setAscendingDirection()->create(),
            )
            ->create();

        return array_values($this->creditmemoRepository->getList($searchCriteria)->getItems());
    }

    /**
     * @param Refund[] $refunds
     */
    private function addCommentsForSkippedRefunds(OrderInterface $order, array $refunds): void
    {
        $newRefunds = array_filter(
            $refunds,
            fn (Refund $refund): bool => !$this->isRefundInOrderHistory($order, $refund),
        );

        foreach ($newRefunds as $refund) {
            $this->orderCommentHistory->add(
                $order,
                __(
                    'Refund %1 of %2 was made outside Magento, possibly through the Mollie Dashboard. No credit memo was created.',
                    $refund->id,
                    $order->getOrderCurrency()->formatTxt($refund->amount->value),
                ),
            );
        }
    }

    private function isRefundInOrderHistory(OrderInterface $order, Refund $refund): bool
    {
        $searchCriteria = $this->searchCriteriaBuilder
            ->addFilter('parent_id', $order->getEntityId())
            ->addFilter('comment', '%' . $refund->id . '%', 'like')
            ->setPageSize(1)
            ->create();

        return $this->orderStatusHistoryRepository->getList($searchCriteria)->getTotalCount() > 0;
    }

    /**
     * @return string[]
     */
    private function getTransactions(OrderInterface $order): array
    {
        $filters[] = $this->filterBuilder->setField('payment_id')
            ->setValue($order->getPayment()->getId())
            ->create();

        $filters[] = $this->filterBuilder->setField('order_id')
            ->setValue($order->getId())
            ->create();

        $searchCriteria = $this->searchCriteriaBuilder->addFilters($filters)
            ->create();

        $transactionList = $this->transactionRepository->getList($searchCriteria);

        $output = [];
        foreach ($transactionList->getItems() as $transaction) {
            $output[] = $transaction->getTxnId();
        }

        return $output;
    }
}
