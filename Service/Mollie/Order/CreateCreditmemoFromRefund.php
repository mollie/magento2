<?php
/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Service\Mollie\Order;

use Magento\CatalogInventory\Api\StockConfigurationInterface;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Sales\Api\Data\InvoiceInterface;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Model\Order\Creditmemo;
use Magento\Sales\Model\Order\CreditmemoFactory;
use Magento\Sales\Model\Service\CreditmemoService;
use Mollie\Api\Resources\Refund;

class CreateCreditmemoFromRefund
{
    public function __construct(
        private readonly CreditmemoFactory $creditmemoFactory,
        private readonly CreditmemoService $creditmemoService,
        private readonly StockConfigurationInterface $stockConfiguration,
        private readonly PriceCurrencyInterface $priceCurrency,
    ) {}

    /**
     * The creditmemo is created on the order instance that is passed in. This is the instance the caller (for
     * example OrderLockService) saves afterwards, so it must carry the refunded totals and the new state.
     * Loading a separate order instance here would let that later save write the outdated totals back.
     */
    public function execute(OrderInterface $order, InvoiceInterface $invoice, Refund $refund): void
    {
        if (!$order->canCreditmemo()) {
            return;
        }

        $amount = (float)$refund->amount->value;
        if ($this->refundsTheRemainingAmount($order, $amount)) {
            $creditmemo = $this->createForTheRemainingItems($order, $invoice, $amount);
        } else {
            $creditmemo = $this->createForAnAmountOnly($order, $invoice, $amount);
        }

        $order->getPayment()->setTransactionId($refund->id);
        $order->getPayment()->setLastTransId($refund->id);

        // Prevent a refund loop by setting the Mollie transaction ID so we can recognize that the refund
        // has already been processed on the Mollie side.
        $creditmemo->setMollieTransactionId($refund->id);

        $creditmemo->addComment(
            __('This refund was created outside Magento, possible through the Mollie Dashboard.'),
            false,
            false,
        );

        $this->creditmemoService->refund($creditmemo, false);
    }

    private function refundsTheRemainingAmount(OrderInterface $order, float $amount): bool
    {
        $remaining = $this->priceCurrency->round(
            (float)$order->getBaseTotalPaid() - (float)$order->getBaseTotalRefunded()
        );

        return $remaining > 0 && $this->priceCurrency->round($amount) >= $remaining;
    }

    /**
     * A partial refund in Mollie does not say which items are refunded, so only the amount is refunded.
     */
    private function createForAnAmountOnly(OrderInterface $order, InvoiceInterface $invoice, float $amount): Creditmemo
    {
        $qtys = [];
        foreach ($order->getAllItems() as $item) {
            $qtys[$item->getId()] = 0;
        }

        $creditmemo = $this->create($order, $invoice, [
            'shipping_amount' => 0,
            'adjustment_negative' => 0,
            'adjustment_positive' => $this->format($amount),
            'qtys' => $qtys,
        ]);

        foreach ($creditmemo->getAllItems() as $creditmemoItem) {
            $creditmemoItem->setBackToStock(false);
        }

        return $creditmemo;
    }

    /**
     * The refund covers everything that is left, so refund all remaining items and shipping, like a full
     * creditmemo in the admin. Without this, an order that is not (fully) shipped stays in processing,
     * because Magento only closes an order when nothing is left to ship. Earlier amount-only refunds are
     * corrected with an adjustment, so the creditmemo total always matches the amount refunded in Mollie.
     */
    private function createForTheRemainingItems(
        OrderInterface $order,
        InvoiceInterface $invoice,
        float $amount
    ): Creditmemo {
        $difference = $this->priceCurrency->round(
            (float)$this->create($order, $invoice, ['qtys' => []])->getBaseGrandTotal() - $amount
        );

        $creditmemo = $this->create($order, $invoice, [
            'qtys' => [],
            'adjustment_negative' => $this->format(max($difference, 0)),
            'adjustment_positive' => $this->format(max(-$difference, 0)),
        ]);

        $backToStock = $this->stockConfiguration->isAutoReturnEnabled();
        foreach ($creditmemo->getAllItems() as $creditmemoItem) {
            $creditmemoItem->setBackToStock($backToStock);
        }

        return $creditmemo;
    }

    private function format(float $amount): string
    {
        return number_format($amount, 2, '.', '');
    }

    private function create(OrderInterface $order, InvoiceInterface $invoice, array $data): Creditmemo
    {
        if ($invoice->getId()) {
            $invoice->setOrder($order);

            return $this->creditmemoFactory->createByInvoice($invoice, $data);
        }

        return $this->creditmemoFactory->createByOrder($order, $data);
    }
}
