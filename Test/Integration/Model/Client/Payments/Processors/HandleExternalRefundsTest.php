<?php
/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Test\Integration\Model\Client\Payments\Processors;

use Magento\Sales\Api\Data\CreditmemoCommentInterface;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\Data\OrderStatusHistoryInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Mollie\Api\MollieApiClient;
use Mollie\Api\Resources\Refund;
use Mollie\Payment\Model\Client\Payments\Processors\HandleExternalRefunds;
use Mollie\Payment\Model\Client\ProcessTransactionResponse;
use Mollie\Payment\Service\Mollie\Order\CreateCreditmemoFromRefund;
use Mollie\Payment\Test\Fakes\Api\Resources\PaymentWithRefundsFake;
use Mollie\Payment\Test\Integration\IntegrationTestCase;
use stdClass;

class HandleExternalRefundsTest extends IntegrationTestCase
{
    /**
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     */
    public function testCreatesACreditmemoForAnExternalRefundByDefault(): void
    {
        $order = $this->loadPreparedOrder();
        $payment = (new PaymentWithRefundsFake())->withRefund('re_external_123', 10);

        $this->processRefunds($order, $payment);

        $freshOrder = $this->loadOrder($order->getIncrementId());
        $this->assertSame(1, $freshOrder->getCreditmemosCollection()->getSize());
        $this->assertSame([], array_filter(
            $this->getCommentsMentioning($freshOrder, 're_external_123'),
            fn (OrderStatusHistoryInterface $history): bool => str_contains(
                (string) $history->getComment(),
                'No credit memo was created',
            ),
        ));
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     */
    public function testCreatesACreditmemoForEachExternalRefundInTheSameCall(): void
    {
        $order = $this->loadPreparedOrder();
        $payment = (new PaymentWithRefundsFake())
            ->withRefund('re_external_123', 10)
            ->withRefund('re_external_456', 5);

        $this->processRefunds($order, $payment);

        $this->assertCreditmemoBaseGrandTotals($order, [5.0, 10.0]);
        foreach ($this->loadOrder($order->getIncrementId())->getCreditmemosCollection() as $creditmemo) {
            $comments = array_map(
                fn (CreditmemoCommentInterface $comment): string => (string) $comment->getComment(),
                array_values($creditmemo->getCommentsCollection()->getItems()),
            );
            $this->assertContains(
                'This refund was created outside Magento, possible through the Mollie Dashboard.',
                $comments,
            );
        }
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     */
    public function testDoesNotCreateTheCreditmemosAgainWhenThePaymentIsProcessedAgain(): void
    {
        $order = $this->loadPreparedOrder();
        $payment = (new PaymentWithRefundsFake())
            ->withRefund('re_external_123', 10)
            ->withRefund('re_external_456', 5);

        $this->processRefunds($order, $payment);
        $this->processRefunds($this->loadOrder($order->getIncrementId()), $payment);

        $this->assertCreditmemoBaseGrandTotals($order, [5.0, 10.0]);
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     * @magentoConfigFixture current_store payment/mollie_general/create_creditmemo_for_external_refunds 0
     */
    public function testAddsAnOrderCommentInsteadOfACreditmemoWhenDisabled(): void
    {
        $order = $this->loadPreparedOrder();
        $payment = (new PaymentWithRefundsFake())->withRefund('re_external_123', 10);

        $this->processRefunds($order, $payment);

        $freshOrder = $this->loadOrder($order->getIncrementId());
        $this->assertSame(0, $freshOrder->getCreditmemosCollection()->getSize());
        $this->assertCount(1, $this->getCommentsMentioning($freshOrder, 're_external_123'));
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     * @magentoConfigFixture current_store payment/mollie_general/create_creditmemo_for_external_refunds 0
     */
    public function testAddsTheCommentOnlyOnceWhenThePaymentIsProcessedAgain(): void
    {
        $order = $this->loadPreparedOrder();
        $payment = (new PaymentWithRefundsFake())->withRefund('re_external_123', 10);

        $this->processRefunds($order, $payment);
        $this->processRefunds($order, $payment);

        $freshOrder = $this->loadOrder($order->getIncrementId());
        $this->assertCount(1, $this->getCommentsMentioning($freshOrder, 're_external_123'));
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     * @magentoConfigFixture current_store payment/mollie_general/create_creditmemo_for_external_refunds 0
     */
    public function testAddsACommentForEachNewRefund(): void
    {
        $order = $this->loadPreparedOrder();
        $firstPayment = (new PaymentWithRefundsFake())->withRefund('re_external_123', 10);
        $secondPayment = (new PaymentWithRefundsFake())
            ->withRefund('re_external_123', 10)
            ->withRefund('re_external_456', 5);

        $this->processRefunds($order, $firstPayment);
        $this->processRefunds($order, $secondPayment);

        $freshOrder = $this->loadOrder($order->getIncrementId());
        $this->assertCount(1, $this->getCommentsMentioning($freshOrder, 're_external_123'));
        $this->assertCount(1, $this->getCommentsMentioning($freshOrder, 're_external_456'));
    }

    /**
     * Module v2.x did not set a transaction ID when refunding, so Magento stored the refund as
     * "<payment_id>-refund" instead of the Mollie refund ID.
     *
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     */
    public function testDoesNotCreateACreditmemoAgainForALegacyRefund(): void
    {
        $order = $this->loadPreparedOrder();
        $this->createLegacyCreditmemo($order, 23.71);

        $payment = (new PaymentWithRefundsFake())
            ->withRefund('re_legacy_123', 23.71, 'EUR', '2026-01-20T10:00:00+00:00')
            ->withRefund('re_new_456', 16.99, 'EUR', '2026-10-07T09:37:00+00:00');

        $this->processRefunds($this->loadOrder($order->getIncrementId()), $payment);

        $this->assertCreditmemoBaseGrandTotals($order, [16.99, 23.71]);
    }

    /**
     * Multiple v2.x refunds on the same payment all share the same "<payment_id>-refund" transaction.
     *
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     */
    public function testDoesNotCreateCreditmemosAgainForMultipleLegacyRefunds(): void
    {
        $order = $this->loadPreparedOrder();
        $this->createLegacyCreditmemo($order, 10);
        $this->createLegacyCreditmemo($this->loadOrder($order->getIncrementId()), 5);

        $payment = (new PaymentWithRefundsFake())
            ->withRefund('re_new_789', 3, 'EUR', '2026-10-01T15:51:00+00:00')
            ->withRefund('re_legacy_456', 5, 'EUR', '2026-08-19T10:00:00+00:00')
            ->withRefund('re_legacy_123', 10, 'EUR', '2026-01-20T10:00:00+00:00');

        $this->processRefunds($this->loadOrder($order->getIncrementId()), $payment);
        $this->processRefunds($this->loadOrder($order->getIncrementId()), $payment);

        $this->assertCreditmemoBaseGrandTotals($order, [3.0, 5.0, 10.0]);
    }

    /**
     * An older refund made in the Mollie Dashboard under v2.x never got a credit memo, so the legacy credit memo
     * belongs to the refund with the matching amount, not simply to the oldest refund.
     *
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     */
    public function testMatchesALegacyRefundByAmount(): void
    {
        $order = $this->loadPreparedOrder();
        $this->createLegacyCreditmemo($order, 5);

        $payment = (new PaymentWithRefundsFake())
            ->withRefund('re_dashboard_123', 10, 'EUR', '2026-01-01T10:00:00+00:00')
            ->withRefund('re_legacy_456', 5, 'EUR', '2026-02-01T10:00:00+00:00');

        $this->processRefunds($this->loadOrder($order->getIncrementId()), $payment);

        $this->assertCreditmemoBaseGrandTotals($order, [5.0, 10.0]);
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     * @magentoConfigFixture current_store payment/mollie_general/create_creditmemo_for_external_refunds 0
     */
    public function testDoesNotAddACommentForALegacyRefund(): void
    {
        $order = $this->loadPreparedOrder();
        $this->createLegacyCreditmemo($order, 10);

        $payment = (new PaymentWithRefundsFake())->withRefund('re_legacy_123', 10);

        $this->processRefunds($this->loadOrder($order->getIncrementId()), $payment);

        $freshOrder = $this->loadOrder($order->getIncrementId());
        $this->assertCount(0, $this->getCommentsMentioning($freshOrder, 're_legacy_123'));
    }

    /**
     * Orders that already received a duplicate credit memo before this fix still have the legacy credit memo, but
     * the legacy refund is matched by ID now. A newer refund must not be consumed by the legacy credit memo.
     *
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     */
    public function testDoesNotUseARefundCreatedAfterTheLegacyCreditmemo(): void
    {
        $order = $this->loadPreparedOrder();
        $this->createLegacyCreditmemo($order, 23.71);

        $alreadyDuplicated = (new PaymentWithRefundsFake())
            ->withRefund('re_legacy_123', 23.71, 'EUR', '2026-01-20T10:00:00+00:00');
        $this->createCreditmemoFor($this->loadOrder($order->getIncrementId()), $alreadyDuplicated);

        $payment = (new PaymentWithRefundsFake())
            ->withRefund('re_legacy_123', 23.71, 'EUR', '2026-01-20T10:00:00+00:00')
            ->withRefund('re_new_456', 16.99, 'EUR', date('c', strtotime('+1 day')));

        $this->processRefunds($this->loadOrder($order->getIncrementId()), $payment);

        $this->assertCreditmemoBaseGrandTotals($order, [16.99, 23.71, 23.71]);
    }

    /**
     * When the amounts differ, the legacy credit memo consumes the oldest refund created before it.
     *
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     */
    public function testFallsBackToTheOldestRefundCreatedBeforeTheLegacyCreditmemo(): void
    {
        $order = $this->loadPreparedOrder();
        $this->createLegacyCreditmemo($order, 12);

        $payment = (new PaymentWithRefundsFake())
            ->withRefund('re_new_789', 3, 'EUR', date('c', strtotime('+1 day')))
            ->withRefund('re_legacy_456', 11.5, 'EUR', '2026-02-01T10:00:00+00:00');

        $this->processRefunds($this->loadOrder($order->getIncrementId()), $payment);

        $this->assertCreditmemoBaseGrandTotals($order, [3.0, 12.0]);
    }

    private function loadPreparedOrder(): OrderInterface
    {
        $order = $this->loadOrder('100000001');
        $order->setBaseCurrencyCode('EUR');
        $order->setOrderCurrencyCode('EUR');
        $order->setMollieTransactionId('tr_external_refunds');

        $this->objectManager->get(OrderRepositoryInterface::class)->save($order);

        return $order;
    }

    /**
     * Creates a credit memo the way module v2.x left it behind: the credit memo and the refund transaction use
     * Magento's generated "<payment_id>-refund" transaction ID.
     */
    private function createLegacyCreditmemo(OrderInterface $order, float $amount): void
    {
        $refund = new Refund(new MollieApiClient());
        $refund->id = $order->getMollieTransactionId() . '-refund';
        $refund->amount = new stdClass();
        $refund->amount->value = number_format($amount, 2, '.', '');
        $refund->amount->currency = 'EUR';

        $invoice = $order->getInvoiceCollection()->getFirstItem();
        $this->objectManager->create(CreateCreditmemoFromRefund::class)->execute($order, $invoice, $refund);
    }

    private function createCreditmemoFor(OrderInterface $order, PaymentWithRefundsFake $payment): void
    {
        $invoice = $order->getInvoiceCollection()->getFirstItem();
        foreach ($payment->refunds() as $refund) {
            $this->objectManager->create(CreateCreditmemoFromRefund::class)->execute($order, $invoice, $refund);
        }
    }

    private function processRefunds(OrderInterface $order, PaymentWithRefundsFake $payment): void
    {
        $this->objectManager->create(HandleExternalRefunds::class)->process(
            $order,
            $payment,
            'webhook',
            $this->objectManager->create(ProcessTransactionResponse::class, [
                'success' => true,
                'status' => 'paid',
                'order_id' => $order->getIncrementId(),
                'type' => 'webhook',
            ]),
        );
    }

    /**
     * @param float[] $expected
     */
    private function assertCreditmemoBaseGrandTotals(OrderInterface $order, array $expected): void
    {
        $freshOrder = $this->loadOrder($order->getIncrementId());
        $grandTotals = array_map(
            'floatval',
            $freshOrder->getCreditmemosCollection()->getColumnValues('base_grand_total'),
        );
        sort($grandTotals);

        $this->assertSame($expected, $grandTotals);
    }

    /**
     * @return OrderStatusHistoryInterface[]
     */
    private function getCommentsMentioning(OrderInterface $order, string $refundId): array
    {
        return array_values(array_filter(
            $order->getStatusHistories() ?? [],
            fn (OrderStatusHistoryInterface $history): bool => str_contains((string) $history->getComment(), $refundId),
        ));
    }
}
