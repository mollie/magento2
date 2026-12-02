<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Test\Integration\Service\OrderEvent;

use Mollie\Payment\Service\OrderEvent\MarkUndoneEvents;
use Mollie\Payment\Service\OrderEvent\OrderEvent;
use PHPUnit\Framework\TestCase;

class MarkUndoneEventsTest extends TestCase
{
    public function testMarksTheStepsOfAFailedRunThatWereWrittenInsideTheOrderTransaction(): void
    {
        $events = (new MarkUndoneEvents())->execute([
            $this->event('webhook_received', 'failedrun', 0),
            $this->event('processing_started', 'failedrun', 1),
            $this->event('invoice_paid', 'failedrun', 1),
            $this->event('processing_failed', 'failedrun', 1),
        ]);

        $this->assertSame([false, true, true, false], $this->undone($events));
    }

    public function testLeavesTheStepsOfASuccessfulRunAlone(): void
    {
        $events = (new MarkUndoneEvents())->execute([
            $this->event('processing_started', 'goodrun1', 1),
            $this->event('processing_finished', 'goodrun1', 1),
            $this->event('processing_failed', 'otherrun', 1),
            $this->event('invoice_paid', null, 1),
        ]);

        $this->assertSame([false, false, false, false], $this->undone($events));
    }

    public function testKeepsARepeatedStepDoneBecauseAnEarlierRunCompletedIt(): void
    {
        $events = (new MarkUndoneEvents())->execute([
            $this->event('processing_finished', 'laterrun', 1, 2),
            $this->event('order_save_failed', 'laterrun', 0),
        ]);

        $this->assertSame([false, false], $this->undone($events));
    }

    private function event(string $type, ?string $runId, int $transactionLevel, int $repeatCount = 1): OrderEvent
    {
        return new OrderEvent(
            $type,
            '2026-11-30 10:00:00',
            0,
            '',
            null,
            [],
            false,
            $repeatCount,
            null,
            $runId,
            $transactionLevel,
        );
    }

    /**
     * @param OrderEvent[] $events
     * @return bool[]
     */
    private function undone(array $events): array
    {
        return array_map(fn (OrderEvent $event): bool => $event->isRolledBack, $events);
    }
}
