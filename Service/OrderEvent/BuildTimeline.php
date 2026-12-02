<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Service\OrderEvent;

use Magento\Framework\Phrase;
use Magento\Framework\Pricing\PriceCurrencyInterface;

class BuildTimeline
{
    private const TYPE_CUSTOMER_RETURN = 'success';

    private const PRECISION = 2;

    public function __construct(
        private readonly PriceCurrencyInterface $priceCurrency,
    ) {
    }

    /**
     * @param OrderEvent[] $events
     * @return TimelineRow[]
     */
    public function latest(array $events, string $orderTransactionId, int $limit): array
    {
        $events = array_values($events);
        $shown = array_slice($events, -$limit, null, true);

        return array_map(
            fn (OrderEvent $event, int $index): TimelineRow => new TimelineRow(
                $event,
                $event->label(),
                $this->failure($event),
                $this->details($event, array_slice($events, 0, $index), $orderTransactionId),
                OriginKind::fromOrigin($event->origin)->label(),
            ),
            $shown,
            array_keys($shown),
        );
    }

    /**
     * @param OrderEvent[] $earlierEvents
     * @return Phrase[]
     */
    private function details(OrderEvent $event, array $earlierEvents, string $orderTransactionId): array
    {
        $context = $event->context;
        $cause = FailureCause::tryFrom((string) ($context['cause'] ?? ''));

        return array_values(array_filter([
            $this->repeatedRun($event, $earlierEvents),
            $event->isRolledBack ? __('This step was undone because processing failed.') : null,
            $this->otherTransaction((string) ($context['transaction_id'] ?? ''), $orderTransactionId),
            isset($context['method']) ? __('Method: %1', $context['method']) : null,
            isset($context['amount']) ? __('Amount: %1', $this->amount($context)) : null,
            isset($context['mollie_status']) ? __('Mollie status: %1', $context['mollie_status']) : null,
            isset($context['type']) ? __('Triggered by: %1', $this->trigger($event, $earlierEvents)) : null,
            ($context['is_order_locked'] ?? false) === true
                ? __('The order was being updated at that moment, so Mollie was asked to send the webhook again.')
                : null,
            $cause?->explanation(),
            isset($context['mollie_error_detail']) ? __('Mollie said: "%1"', $context['mollie_error_detail']) : null,
            $cause === null ? null : __('What to do: %1', $cause->nextStep()),
        ]));
    }

    private function failure(OrderEvent $event): ?Phrase
    {
        if (OrderEventType::tryFrom($event->type)?->isFailure() === true) {
            return __('Failed:');
        }

        return $event->isRolledBack ? __('Undone:') : null;
    }

    private function otherTransaction(string $transactionId, string $orderTransactionId): ?Phrase
    {
        if ($transactionId === '' || $transactionId === $orderTransactionId) {
            return null;
        }

        return __('Other Mollie payment: %1', $transactionId);
    }

    /**
     * @param array<string, bool|float|int|string> $context
     */
    private function amount(array $context): string
    {
        return (string) $this->priceCurrency->format(
            (float) $context['amount'],
            false,
            self::PRECISION,
            null,
            isset($context['currency']) ? (string) $context['currency'] : null,
        );
    }

    /**
     * @param OrderEvent[] $earlierEvents
     */
    private function trigger(OrderEvent $event, array $earlierEvents): Phrase
    {
        if ($this->isCustomerReturn($event)) {
            return __('Customer return');
        }

        $source = OriginKind::fromOrigin($event->origin);
        if ($source !== OriginKind::Queue) {
            return $source->label();
        }

        return $this->publisherOf($event, $earlierEvents)->label();
    }

    /**
     * @param OrderEvent[] $earlierEvents
     */
    private function publisherOf(OrderEvent $event, array $earlierEvents): OriginKind
    {
        $published = array_filter(
            $earlierEvents,
            fn (OrderEvent $earlier): bool => $earlier->type === OrderEventType::QueuePublished->value
                && ($earlier->context['type'] ?? null) === ($event->context['type'] ?? null),
        );

        if ($published === []) {
            return OriginKind::MollieWebhook;
        }

        return OriginKind::fromOrigin(end($published)->origin);
    }

    /**
     * @param OrderEvent[] $earlierEvents
     */
    private function repeatedRun(OrderEvent $event, array $earlierEvents): ?Phrase
    {
        if ($event->type !== OrderEventType::ProcessingFinished->value || $event->isRolledBack) {
            return null;
        }

        if ($this->isCustomerReturn($event)) {
            return __('A customer return only checks the status. The webhook from Mollie updates the order.');
        }

        $earlierRuns = array_filter(
            $earlierEvents,
            fn (OrderEvent $earlier): bool => $earlier->type === OrderEventType::ProcessingFinished->value
                && !$earlier->isRolledBack
                && !$this->isCustomerReturn($earlier)
                && ($earlier->context['mollie_status'] ?? null) === ($event->context['mollie_status'] ?? null),
        );

        return $earlierRuns === [] ? null : __('Already processed, nothing changed.');
    }

    private function isCustomerReturn(OrderEvent $event): bool
    {
        return ($event->context['type'] ?? '') === self::TYPE_CUSTOMER_RETURN;
    }
}
