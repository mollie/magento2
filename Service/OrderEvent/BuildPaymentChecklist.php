<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Service\OrderEvent;

use Magento\Framework\Phrase;

class BuildPaymentChecklist
{
    private const TYPE_CUSTOMER_RETURN = 'success';

    /**
     * @param OrderEvent[] $events
     * @return ChecklistStep[]
     */
    public function execute(array $events): array
    {
        return [
            $this->step(
                $events,
                OrderEventType::TransactionStarted,
                __('Payment created at Mollie'),
                __('Magento asked Mollie to start the payment.'),
                $this->isRecorded($events, OrderEventType::TransactionStartFailed)
                    ? __('Creating the payment at Mollie failed. See the failed step in the list below.')
                    : __('Magento has no record of starting this payment.'),
            ),
            $this->step(
                $events,
                OrderEventType::CustomerReturned,
                __('Customer returned to the shop (optional)'),
                __('The customer came back to the shop after the payment page.'),
                __('This is normal: customers often close the payment page without returning to the shop.'),
            ),
            $this->step(
                $events,
                OrderEventType::WebhookReceived,
                __('Webhook received from Mollie'),
                __('Mollie told Magento that the payment status changed.'),
                __(
                    'Magento has no record of a message from Mollie. When the payment is paid at Mollie, a '
                    . 'missing webhook is the most common reason for a paid order that stays pending.',
                ),
            ),
            new ChecklistStep(
                OrderEventType::ProcessingFinished->value,
                __('Payment status processed'),
                $this->isProcessed($events),
                $this->isProcessed($events)
                    ? __('Magento fetched the status from Mollie and handled it for this order.')
                    : __('Magento has no record of handling the status from Mollie for this order.'),
            ),
            $this->step(
                $events,
                OrderEventType::InvoicePaid,
                __('Invoice paid'),
                __('Magento registered the payment on an invoice.'),
                __(
                    'No invoice was paid while recording. This is expected while the payment is not paid yet, '
                    . 'when the payment is captured later, or when invoices are created by hand.',
                ),
            ),
        ];
    }

    /**
     * @param OrderEvent[] $events
     */
    public function isRecordedFromTheStart(array $events): bool
    {
        return $this->isRecorded($events, OrderEventType::TransactionStarted)
            || $this->isRecorded($events, OrderEventType::TransactionStartFailed);
    }

    /**
     * @param OrderEvent[] $events
     */
    private function isProcessed(array $events): bool
    {
        return array_filter(
            $events,
            fn (OrderEvent $event): bool => $event->type === OrderEventType::ProcessingFinished->value
                && !$event->isRolledBack
                && ($event->context['type'] ?? '') !== self::TYPE_CUSTOMER_RETURN,
        ) !== [];
    }

    /**
     * @param OrderEvent[] $events
     */
    private function step(
        array $events,
        OrderEventType $type,
        Phrase $label,
        Phrase $whenRecorded,
        Phrase $whenNotRecorded,
    ): ChecklistStep {
        $isRecorded = $this->isRecorded($events, $type);

        return new ChecklistStep($type->value, $label, $isRecorded, $isRecorded ? $whenRecorded : $whenNotRecorded);
    }

    /**
     * @param OrderEvent[] $events
     */
    private function isRecorded(array $events, OrderEventType $type): bool
    {
        return array_filter(
            $events,
            fn (OrderEvent $event): bool => $event->type === $type->value && !$event->isRolledBack,
        ) !== [];
    }
}
