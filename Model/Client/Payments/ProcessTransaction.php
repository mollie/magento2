<?php
/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Model\Client\Payments;

use Magento\Framework\Exception\LocalizedException;
use Magento\Sales\Api\Data\OrderInterface;
use Mollie\Api\Types\PaymentStatus;
use Mollie\Payment\Helper\General as MollieHelper;
use Mollie\Payment\Model\Client\ProcessTransactionResponse;
use Mollie\Payment\Model\Client\ProcessTransactionResponseFactory;
use Mollie\Payment\Service\Mollie\MollieApiClient;
use Mollie\Payment\Service\Mollie\Order\GetTransactionId;
use Mollie\Payment\Service\Mollie\Order\ResolvePaymentId;
use Mollie\Payment\Service\OrderEvent\OrderEventType;
use Mollie\Payment\Service\OrderEvent\RecordOrderEvent;
use Throwable;

class ProcessTransaction
{
    public function __construct(
        private ProcessTransactionResponseFactory $processTransactionResponseFactory,
        private PaymentProcessors $paymentProcessors,
        private MollieApiClient $mollieApiClient,
        private MollieHelper $mollieHelper,
        private GetTransactionId $getTransactionId,
        private ResolvePaymentId $resolvePaymentId,
        private RecordOrderEvent $recordOrderEvent,
    ) {}

    public function execute(
        OrderInterface $magentoOrder,
        string $type = 'webhook',
    ): ProcessTransactionResponse {
        return $this->recordOrderEvent->duringRun(fn () => $this->recordedProcess($magentoOrder, $type));
    }

    private function recordedProcess(OrderInterface $magentoOrder, string $type): ProcessTransactionResponse
    {
        $orderId = (int) $magentoOrder->getEntityId();
        $this->recordOrderEvent->execute($orderId, OrderEventType::ProcessingStarted, [
            'transaction_id' => $magentoOrder->getMollieTransactionId(),
            'type' => $type,
        ]);

        try {
            $response = $this->processTransaction($magentoOrder, $type);
        } catch (Throwable $throwable) {
            $this->recordOrderEvent->failed($orderId, OrderEventType::ProcessingFailed, $throwable, ['type' => $type]);

            throw $throwable;
        }

        $this->recordOrderEvent->execute($orderId, OrderEventType::ProcessingFinished, [
            'type' => $type,
            'mollie_status' => $response->getStatus(),
            'is_successful' => $response->isSuccess(),
        ]);

        return $response;
    }

    private function processTransaction(
        OrderInterface $magentoOrder,
        string $type,
    ): ProcessTransactionResponse {
        $mollieApi = $this->mollieApiClient->loadByStore((int) $magentoOrder->getStoreId());
        $transactionId = $this->getTransactionId->forOrder($magentoOrder);
        $paymentId = $this->resolvePaymentId->execute($mollieApi, $transactionId);
        $molliePayment = $mollieApi->payments->get($paymentId);
        $this->mollieHelper->addTolog($type, $molliePayment);
        $status = $molliePayment->status;

        $response = $this->processTransactionResponseFactory->create([
            'success' => true,
            'status' => $status,
            'order_id' => $magentoOrder->getEntityId(),
            'type' => $type,
        ]);

        $this->paymentProcessors->process(
            'preprocess',
            $magentoOrder,
            $molliePayment,
            $type,
            $response,
        );

        $isPaid = in_array($status, [PaymentStatus::PAID, PaymentStatus::AUTHORIZED], true);

        if ($isPaid) {
            $response = $this->paymentProcessors->process(
                'paid',
                $magentoOrder,
                $molliePayment,
                $type,
                $response,
            );
        }

        if ($molliePayment->hasRefunds()) {
            return $this->paymentProcessors->process(
                'refunded',
                $magentoOrder,
                $molliePayment,
                $type,
                $response,
            );
        }

        if ($isPaid) {
            return $response;
        }

        if ($status == 'open') {
            return $this->paymentProcessors->process(
                'open',
                $magentoOrder,
                $molliePayment,
                $type,
                $response,
            );
        }

        if ($status == 'pending') {
            return $this->paymentProcessors->process(
                'pending',
                $magentoOrder,
                $molliePayment,
                $type,
                $response,
            );
        }

        if ($status == 'expired') {
            return $this->paymentProcessors->process(
                'expired',
                $magentoOrder,
                $molliePayment,
                $type,
                $response,
            );
        }

        if ($status == 'canceled' || $status == 'failed' || $status == 'expired') {
            return $this->paymentProcessors->process(
                'failed',
                $magentoOrder,
                $molliePayment,
                $type,
                $response,
            );
        }

        throw new LocalizedException(__('Unknown status'));
    }
}
