<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Service\OrderEvent;

class MarkUndoneEvents
{
    /**
     * A step that was written inside the order transaction of a run that failed has been rolled back with it.
     *
     * @param OrderEvent[] $events
     * @return OrderEvent[]
     */
    public function execute(array $events): array
    {
        $failedRuns = array_filter(array_map(
            fn (OrderEvent $event): ?string => $this->isFailure($event) ? $event->runId : null,
            $events,
        ));

        return array_map(
            fn (OrderEvent $event): OrderEvent => $this->isUndone($event, $failedRuns) ? $event->asRolledBack() : $event,
            $events,
        );
    }

    /**
     * A repeated step only keeps the run of its latest occurrence, so a failure of that run says nothing about the
     * earlier occurrences. Only a step that happened once can be marked as undone.
     *
     * @param array<int, string|null> $failedRuns
     */
    private function isUndone(OrderEvent $event, array $failedRuns): bool
    {
        return $event->transactionLevel > 0
            && $event->repeatCount === 1
            && !$this->isFailure($event)
            && in_array($event->runId, $failedRuns, true);
    }

    private function isFailure(OrderEvent $event): bool
    {
        return OrderEventType::tryFrom($event->type)?->isFailure() === true;
    }
}
