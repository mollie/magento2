<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Test\Integration\Service\OrderEvent;

use Mollie\Payment\Service\OrderEvent\BuildTimeline;
use Mollie\Payment\Service\OrderEvent\OrderEvent;
use Mollie\Payment\Service\OrderEvent\TimelineRow;
use Mollie\Payment\Test\Integration\IntegrationTestCase;

class BuildTimelineTest extends IntegrationTestCase
{
    private const ORDER_TRANSACTION = 'tr_order';
    private const WEBHOOK = 'POST /mollie/checkout/webhook/';
    private const CUSTOMER_RETURN = 'GET /mollie/checkout/process/';
    private const ADMIN_FETCH = 'POST /admin/mollie/action/fetchOrderStatus/key/*/';
    private const QUEUE = 'cli: queue:consumers:start mollie.transaction.processor';
    private const CRON = 'cli: cron:run';

    public function testNamesTheAdminAsTriggerWhenFetchStatusReusesTheWebhookType(): void
    {
        $rows = $this->build([
            $this->event('processing_started', self::ADMIN_FETCH, ['type' => 'webhook']),
        ]);

        $this->assertContains('Triggered by: Admin: Fetch Status', $this->details($rows[0]));
        $this->assertSame('Admin: Fetch Status', (string) $rows[0]->source);
    }

    public function testNamesTheCronAsTriggerWhenItReusesTheWebhookType(): void
    {
        $rows = $this->build([$this->event('processing_started', self::CRON, ['type' => 'webhook'])]);

        $this->assertContains('Triggered by: Scheduled task (cron)', $this->details($rows[0]));
    }

    public function testNamesWhoQueuedTheRunThatTheQueueProcesses(): void
    {
        $rows = $this->build([
            $this->event('queue_published', self::WEBHOOK, ['type' => 'webhook']),
            $this->event('queue_published', self::CUSTOMER_RETURN, ['type' => 'success']),
            $this->event('processing_started', self::QUEUE, ['type' => 'webhook']),
            $this->event('processing_started', self::QUEUE, ['type' => 'success']),
        ]);

        $this->assertContains('Triggered by: Mollie webhook', $this->details($rows[0]));
        $this->assertContains('Triggered by: Customer return', $this->details($rows[1]));
        $this->assertContains('Triggered by: Mollie webhook', $this->details($rows[2]));
        $this->assertContains('Triggered by: Customer return', $this->details($rows[3]));
        $this->assertSame('Background queue', (string) $rows[2]->source);
    }

    public function testMarksALaterWebhookRunWithTheSameResultAsAlreadyProcessed(): void
    {
        $rows = $this->build([
            $this->finished('webhook', 'paid'),
            $this->finished('webhook', 'paid'),
            $this->finished('webhook', 'expired'),
        ]);

        $this->assertNotContains('Already processed, nothing changed.', $this->details($rows[0]));
        $this->assertContains('Already processed, nothing changed.', $this->details($rows[1]));
        $this->assertNotContains('Already processed, nothing changed.', $this->details($rows[2]));
    }

    public function testDoesNotBlameTheWebhookRunWhenTheCustomerReturnedFirst(): void
    {
        $rows = $this->build([
            $this->finished('success', 'paid'),
            $this->finished('webhook', 'paid'),
        ]);

        $this->assertContains(
            'A customer return only checks the status. The webhook from Mollie updates the order.',
            $this->details($rows[0]),
        );
        $this->assertNotContains('Already processed, nothing changed.', $this->details($rows[1]));
    }

    public function testDoesNotCallANormalNotPaidOutcomeAFailure(): void
    {
        $rows = $this->build([
            $this->event('processing_finished', self::WEBHOOK, [
                'type' => 'webhook',
                'mollie_status' => 'expired',
                'is_successful' => false,
            ]),
        ]);

        $this->assertNull($rows[0]->failure);
        $this->assertSame(
            ['Mollie status: expired', 'Triggered by: Mollie webhook'],
            $this->details($rows[0]),
        );
    }

    public function testOnlyBuildsTheLatestRowsButStillLooksAtEarlierSteps(): void
    {
        $rows = $this->objectManager->create(BuildTimeline::class)->latest(
            [
                $this->finished('webhook', 'paid'),
                $this->event('webhook_received', self::WEBHOOK),
                $this->finished('webhook', 'paid'),
            ],
            self::ORDER_TRANSACTION,
            2,
        );

        $this->assertCount(2, $rows);
        $this->assertSame('webhook_received', $rows[0]->event->type);
        $this->assertContains('Already processed, nothing changed.', $this->details($rows[1]));
    }

    public function testOnlyShowsATransactionThatDiffersFromTheOneOfTheOrder(): void
    {
        $rows = $this->build([
            $this->event('webhook_received', self::WEBHOOK, ['transaction_id' => self::ORDER_TRANSACTION]),
            $this->event('webhook_received', self::WEBHOOK, ['transaction_id' => 'tr_other']),
        ]);

        $this->assertSame([], $this->details($rows[0]));
        $this->assertSame(['Other Mollie payment: tr_other'], $this->details($rows[1]));
    }

    public function testMarksFailedAndUndoneSteps(): void
    {
        $rows = $this->build([
            $this->event('processing_started', self::WEBHOOK, [], true),
            $this->event('processing_failed', self::WEBHOOK, ['exception' => 'RuntimeException'], true),
            $this->event('transaction_start_failed', self::CUSTOMER_RETURN, [
                'cause' => 'rejected',
                'mollie_error_status' => 422,
                'mollie_error_detail' => 'The amount is higher than the maximum',
            ]),
            $this->event('webhook_received', self::WEBHOOK),
        ]);

        $this->assertSame('Undone:', (string) $rows[0]->failure);
        $this->assertContains('This step was undone because processing failed.', $this->details($rows[0]));
        $this->assertSame('Failed:', (string) $rows[1]->failure);
        $this->assertSame('Failed:', (string) $rows[2]->failure);
        $this->assertSame(
            [
                'Mollie rejected the payment details, for example the amount or the payment method.',
                'Mollie said: "The amount is higher than the maximum"',
                'What to do: Read the message from Mollie above. The customer can try again or pick another method.',
            ],
            $this->details($rows[2]),
        );
        $this->assertNull($rows[3]->failure);
    }

    public function testShowsAnOrderThatCouldNotBeLockedAsAFailedStep(): void
    {
        $rows = $this->build([
            $this->event('order_lock_failed', self::WEBHOOK, ['cause' => 'order_locked']),
        ]);

        $this->assertSame('Failed:', (string) $rows[0]->failure);
        $this->assertContains('Another process was updating this order at the same moment.', $this->details($rows[0]));
    }

    public function testDescribesTheContextInPlainWords(): void
    {
        $rows = $this->build([
            $this->event('transaction_started', self::CUSTOMER_RETURN, [
                'transaction_id' => self::ORDER_TRANSACTION,
                'method' => 'ideal',
                'mollie_status' => 'open',
                'amount' => '39.00',
                'currency' => 'EUR',
            ]),
            $this->event('webhook_received', self::WEBHOOK, ['is_order_locked' => true]),
            $this->event('webhook_received', self::WEBHOOK, ['is_order_locked' => false]),
        ]);

        $this->assertSame(
            ['Method: ideal', 'Amount: €39.00', 'Mollie status: open'],
            $this->details($rows[0]),
        );
        $this->assertStringContainsString('send the webhook again', $this->details($rows[1])[0]);
        $this->assertSame([], $this->details($rows[2]));
    }

    /**
     * @param OrderEvent[] $events
     * @return TimelineRow[]
     */
    private function build(array $events): array
    {
        return $this->objectManager->create(BuildTimeline::class)
            ->latest($events, self::ORDER_TRANSACTION, count($events));
    }

    private function event(string $type, string $origin, array $context = [], bool $isRolledBack = false): OrderEvent
    {
        return new OrderEvent($type, '2026-11-30 10:00:00', 0, $origin, 1234, $context, $isRolledBack);
    }

    private function finished(string $type, string $mollieStatus): OrderEvent
    {
        return $this->event('processing_finished', self::QUEUE, [
            'type' => $type,
            'mollie_status' => $mollieStatus,
            'is_successful' => true,
        ]);
    }

    /**
     * @return string[]
     */
    private function details(TimelineRow $row): array
    {
        return array_map('strval', $row->details);
    }
}
