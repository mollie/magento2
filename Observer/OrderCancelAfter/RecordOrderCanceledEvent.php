<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Observer\OrderCancelAfter;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Sales\Api\Data\OrderInterface;
use Mollie\Payment\Service\OrderEvent\IsPaidWithMollie;
use Mollie\Payment\Service\OrderEvent\OrderEventType;
use Mollie\Payment\Service\OrderEvent\RecordOrderEvent;

class RecordOrderCanceledEvent implements ObserverInterface
{
    public function __construct(
        private readonly IsPaidWithMollie $isPaidWithMollie,
        private readonly RecordOrderEvent $recordOrderEvent,
    ) {
    }

    public function execute(Observer $observer): void
    {
        /** @var OrderInterface $order */
        $order = $observer->getEvent()->getData('order');
        if (!$this->isPaidWithMollie->execute($order)) {
            return;
        }

        $this->recordOrderEvent->execute((int) $order->getEntityId(), OrderEventType::OrderCanceled, [
            'transaction_id' => $order->getMollieTransactionId(),
        ]);
    }
}
