<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Queue\Publisher;

use Magento\Framework\MessageQueue\PublisherInterface;
use Mollie\Payment\Api\Data\TransactionToProcessInterface;
use Mollie\Payment\Service\OrderEvent\OrderEventType;
use Mollie\Payment\Service\OrderEvent\RecordOrderEvent;

class PublishTransactionToProcess
{
    /**
     * @var string
     */
    public const TOPIC_NAME = 'mollie.transaction.process';

    public function __construct(
        protected PublisherInterface $publisher,
        private RecordOrderEvent $recordOrderEvent,
    ) {
    }

    public function publish(TransactionToProcessInterface $data): void
    {
        $this->publisher->publish(self::TOPIC_NAME, $data);

        $this->recordOrderEvent->execute((int) $data->getOrderId(), OrderEventType::QueuePublished, [
            'transaction_id' => $data->getTransactionId(),
            'type' => $data->getType(),
        ]);
    }
}
