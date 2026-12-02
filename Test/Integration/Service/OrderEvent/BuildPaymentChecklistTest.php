<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Test\Integration\Service\OrderEvent;

use Mollie\Payment\Service\OrderEvent\BuildPaymentChecklist;
use Mollie\Payment\Service\OrderEvent\ChecklistStep;
use Mollie\Payment\Service\OrderEvent\OrderEvent;
use PHPUnit\Framework\TestCase;

class BuildPaymentChecklistTest extends TestCase
{
    public function testMarksTheStepsThatWereRecorded(): void
    {
        $steps = (new BuildPaymentChecklist())->execute([
            $this->event('transaction_started'),
            $this->event('webhook_received'),
            $this->event('processing_finished'),
        ]);

        $this->assertSame(
            [
                'transaction_started' => true,
                'customer_returned' => false,
                'webhook_received' => true,
                'processing_finished' => true,
                'invoice_paid' => false,
            ],
            $this->recordedByCode($steps),
        );
    }

    public function testExplainsThatAMissingCustomerReturnIsNormal(): void
    {
        $steps = (new BuildPaymentChecklist())->execute([$this->event('transaction_started')]);

        $this->assertStringContainsString('optional', (string) $steps[1]->label);
        $this->assertStringContainsString('This is normal', (string) $steps[1]->explanation);
    }

    public function testPointsAtAMissingWebhookAsTheLikelyCauseOfAPendingOrder(): void
    {
        $steps = (new BuildPaymentChecklist())->execute([$this->event('transaction_started')]);

        $this->assertFalse($steps[2]->isRecorded);
        $this->assertStringContainsString('paid order that stays pending', (string) $steps[2]->explanation);
    }

    public function testDoesNotCountACustomerReturnAsProcessingThePayment(): void
    {
        $steps = (new BuildPaymentChecklist())->execute([
            new OrderEvent('processing_finished', '2026-11-30 10:00:00', 0, '', null, ['type' => 'success'], false),
        ]);

        $this->assertFalse($this->recordedByCode($steps)['processing_finished']);
        $this->assertStringContainsString('has no record', (string) $steps[3]->explanation);
    }

    public function testDoesNotCountAStepThatWasRolledBack(): void
    {
        $steps = (new BuildPaymentChecklist())->execute([
            $this->event('processing_finished', true),
            $this->event('invoice_paid', true),
        ]);

        $this->assertFalse($this->recordedByCode($steps)['processing_finished']);
        $this->assertFalse($this->recordedByCode($steps)['invoice_paid']);
    }

    public function testPointsAtTheFailedStepWhenCreatingThePaymentFailed(): void
    {
        $checklist = new BuildPaymentChecklist();
        $events = [$this->event('transaction_start_failed')];

        $steps = $checklist->execute($events);

        $this->assertFalse($steps[0]->isRecorded);
        $this->assertStringContainsString('See the failed step', (string) $steps[0]->explanation);
        $this->assertTrue($checklist->isRecordedFromTheStart($events));
    }

    public function testKnowsWhetherTheOrderWasRecordedFromTheStart(): void
    {
        $checklist = new BuildPaymentChecklist();

        $this->assertTrue($checklist->isRecordedFromTheStart([$this->event('transaction_started')]));
        $this->assertFalse($checklist->isRecordedFromTheStart([$this->event('webhook_received')]));
    }

    private function event(string $type, bool $isRolledBack = false): OrderEvent
    {
        return new OrderEvent($type, '2026-11-30 10:00:00', 0, '', null, [], $isRolledBack);
    }

    /**
     * @param ChecklistStep[] $steps
     * @return array<string, bool>
     */
    private function recordedByCode(array $steps): array
    {
        return array_combine(
            array_map(fn (ChecklistStep $step): string => $step->code, $steps),
            array_map(fn (ChecklistStep $step): bool => $step->isRecorded, $steps),
        );
    }
}
