<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Queue\Handler;

use Magento\Framework\Phrase;
use Magento\Framework\Phrase\RendererInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Mollie\Payment\Api\Data\TransactionToProcessInterface;
use Mollie\Payment\Config;
use Mollie\Payment\Model\Mollie;
use Mollie\Payment\Service\RetryOnDatabaseLockFailure;
use Throwable;

class TransactionProcessor
{
    public function __construct(
        private OrderRepositoryInterface $orderRepository,
        private RendererInterface $phraseRenderer,
        private Config $config,
        private Mollie $mollieModel,
        private RetryOnDatabaseLockFailure $retryOnDatabaseLockFailure
    ) {}

    public function execute(TransactionToProcessInterface $data): void
    {
        try {
            // Make sure the translations are loaded
            Phrase::setRenderer($this->phraseRenderer);

            // Mollie only knows that the webhook got queued, so it will not call it again when processing fails.
            // A deadlock or lock wait timeout is over the moment it is reported, that is why it gets a new attempt.
            $this->retryOnDatabaseLockFailure->execute(function () use ($data): void {
                $this->processTransaction($data);
            });
        } catch (Throwable $throwable) {
            $this->config->addToLog('error', [
                'from' => 'TransactionProcessor consumer',
                'message' => $throwable->getMessage(),
                'trace' => $throwable->getTraceAsString(),
                'order_id' => $data->getOrderId(),
                'transaction_id' => $data->getTransactionId(),
            ]);
            throw $throwable;
        }
    }

    private function processTransaction(TransactionToProcessInterface $data): void
    {
        $order = $this->orderRepository->get($data->getOrderId());
        $order->setMollieTransactionId($data->getTransactionId());

        $this->mollieModel->processTransactionForOrder($order, $data->getType());
    }
}
