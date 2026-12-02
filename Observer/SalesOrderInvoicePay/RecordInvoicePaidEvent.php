<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Observer\SalesOrderInvoicePay;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Model\Order\Invoice;
use Mollie\Payment\Service\OrderEvent\IsPaidWithMollie;
use Mollie\Payment\Service\OrderEvent\OrderEventType;
use Mollie\Payment\Service\OrderEvent\RecordOrderEvent;

class RecordInvoicePaidEvent implements ObserverInterface
{
    public function __construct(
        private readonly IsPaidWithMollie $isPaidWithMollie,
        private readonly RecordOrderEvent $recordOrderEvent,
    ) {
    }

    public function execute(Observer $observer): void
    {
        /** @var Invoice $invoice */
        $invoice = $observer->getEvent()->getData('invoice');
        /** @var OrderInterface $order */
        $order = $invoice->getOrder();
        if (!$this->isPaidWithMollie->execute($order)) {
            return;
        }

        $this->recordOrderEvent->execute((int) $order->getEntityId(), OrderEventType::InvoicePaid, [
            'transaction_id' => $order->getMollieTransactionId(),
            'amount' => number_format((float) $invoice->getGrandTotal(), 2, '.', ''),
            'currency' => $invoice->getOrderCurrencyCode(),
        ]);
    }
}
