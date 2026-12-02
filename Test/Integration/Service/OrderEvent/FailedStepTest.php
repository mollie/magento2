<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Test\Integration\Service\OrderEvent;

use Magento\Sales\Api\Data\OrderInterface;
use Mollie\Payment\Exceptions\OrderLockUnavailable;
use Mollie\Payment\Service\OrderEvent\MarkUndoneEvents;
use Mollie\Payment\Service\OrderEvent\OrderEvent;
use Mollie\Payment\Service\OrderEvent\OrderEventErrorStorage;
use Mollie\Payment\Service\OrderEvent\OrderEventStorage;
use Mollie\Payment\Service\OrderEvent\OrderEventType;
use Mollie\Payment\Service\OrderEvent\RecordOrderEvent;
use Mollie\Payment\Service\OrderLockService;
use Mollie\Payment\Test\Fakes\Service\LockServiceFake;
use Mollie\Payment\Test\Integration\IntegrationTestCase;
use RuntimeException;

/**
 * @magentoDbIsolation disabled
 */
class FailedStepTest extends IntegrationTestCase
{
    use ClearsRecordedOrderEvents;

    private ?int $orderId = null;

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testStoresTheCauseOnTheEventAndTheDetailsUnderItsRun(): void
    {
        $this->givenAnOrder();
        $recorder = $this->objectManager->get(RecordOrderEvent::class);

        $recorder->duringRun(fn () => $recorder->failed(
            (int) $this->orderId,
            OrderEventType::ProcessingFailed,
            new RuntimeException('[TEST] Could not reach jane@example.com'),
            ['type' => 'webhook'],
        ));

        $event = $this->events()[0];
        $this->assertSame('processing_failed', $event->type);
        $this->assertSame('unknown', $event->context['cause']);
        $this->assertSame(RuntimeException::class, $event->context['exception']);
        $this->assertSame('[TEST] Could not reach [removed]', $event->context['exception_message']);
        $this->assertSame('webhook', $event->context['type']);
        $details = $this->detailsOf($event);
        $this->assertSame(RuntimeException::class, $details['exception']);
        $this->assertSame('[TEST] Could not reach [removed]', $details['message']);
        $this->assertNotSame([], $details['frames']);
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testGivesAFailureOutsideARunItsOwnRunSoTheDetailsCanBeFound(): void
    {
        $this->givenAnOrder();

        $this->objectManager->get(RecordOrderEvent::class)
            ->failed((int) $this->orderId, OrderEventType::ProcessingFailed, new RuntimeException('[TEST] Failed'));

        $event = $this->events()[0];
        $this->assertNotNull($event->runId);
        $this->assertSame(RuntimeException::class, $this->detailsOf($event)['exception']);
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testKeepsTheFailureItsDetailsAndTheUndoneStepsWhenTheOrderTransactionIsRolledBack(): void
    {
        $order = $this->givenAnOrder();
        $recorder = $this->objectManager->get(RecordOrderEvent::class);

        try {
            $recorder->duringRun(fn () => $this->objectManager->get(OrderLockService::class)->execute(
                $order,
                function () use ($recorder): void {
                    $failure = new RuntimeException('[TEST] Processing failed');
                    $recorder->execute((int) $this->orderId, OrderEventType::ProcessingStarted);
                    $recorder->failed((int) $this->orderId, OrderEventType::ProcessingFailed, $failure);

                    throw $failure;
                },
            ));
        } catch (RuntimeException) {
            [$started, $failed] = $this->objectManager->get(MarkUndoneEvents::class)->execute($this->events());
        }

        $this->assertSame('processing_started', $started->type);
        $this->assertGreaterThan(0, $started->transactionLevel);
        $this->assertTrue($started->isRolledBack);
        $this->assertSame('processing_failed', $failed->type);
        $this->assertFalse($failed->isRolledBack);
        $this->assertSame('[TEST] Processing failed', $this->detailsOf($failed)['message']);
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testCountsTheSameFailureAgainInsteadOfAddingRows(): void
    {
        $this->givenAnOrder();
        $recorder = $this->objectManager->get(RecordOrderEvent::class);

        array_map(
            fn (int $attempt) => $recorder->failed(
                (int) $this->orderId,
                OrderEventType::ProcessingFailed,
                new RuntimeException('[TEST] Attempt ' . $attempt . ' failed'),
            ),
            range(1, 4),
        );

        $events = $this->events();
        $this->assertCount(1, $events);
        $this->assertSame(4, $events[0]->repeatCount);
        $this->assertSame('[TEST] Attempt 4 failed', $this->detailsOf($events[0])['message']);
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testRecordsThatTheOrderWasLockedByAnotherProcess(): void
    {
        $order = $this->givenAnOrder();
        $lockService = $this->objectManager->create(LockServiceFake::class);
        $lockService->givenTheLockIsHeldByAnotherProcess();
        $orderLockService = $this->objectManager->create(OrderLockService::class, ['lockService' => $lockService]);

        try {
            $orderLockService->execute($order, fn () => null);
            $this->fail('Expected the lock to be unavailable.');
        } catch (OrderLockUnavailable) {
            $event = $this->events()[0];
        }

        $this->assertSame('order_lock_failed', $event->type);
        $this->assertSame('order_locked', $event->context['cause']);
    }

    private function givenAnOrder(): OrderInterface
    {
        $order = $this->loadOrder('100000001');
        $this->orderId = (int) $order->getEntityId();

        return $order;
    }

    /**
     * @return OrderEvent[]
     */
    private function events(): array
    {
        return $this->objectManager->get(OrderEventStorage::class)->forOrder((int) $this->orderId);
    }

    /**
     * @return array<string, mixed>
     */
    private function detailsOf(OrderEvent $event): array
    {
        return (array) json_decode((string) $this->objectManager->get(OrderEventErrorStorage::class)
            ->find((int) $this->orderId, (string) $event->runId), true);
    }
}
