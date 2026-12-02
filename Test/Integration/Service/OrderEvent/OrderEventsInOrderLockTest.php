<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Test\Integration\Service\OrderEvent;

use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Api\OrderRepositoryInterfaceFactory;
use Mollie\Payment\Service\OrderEvent\MarkUndoneEvents;
use Mollie\Payment\Service\OrderEvent\OrderEvent;
use Mollie\Payment\Service\OrderEvent\OrderEventStorage;
use Mollie\Payment\Service\OrderEvent\OrderEventType;
use Mollie\Payment\Service\OrderEvent\RecordOrderEvent;
use Mollie\Payment\Service\OrderLockService;
use Mollie\Payment\Test\Fakes\Sales\SaveFailsOrderRepositoryFake;
use Mollie\Payment\Test\Integration\IntegrationTestCase;
use RuntimeException;

/**
 * @magentoDbIsolation disabled
 */
class OrderEventsInOrderLockTest extends IntegrationTestCase
{
    use ClearsRecordedOrderEvents;

    private ?int $orderId = null;

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testWritesOutsideTheOrderTransactionSoARollbackKeepsTheEvents(): void
    {
        $order = $this->givenAnOrder();

        try {
            $this->objectManager->get(OrderLockService::class)->execute($order, function (): void {
                $this->record(OrderEventType::ProcessingStarted);

                throw new RuntimeException('[TEST] Processing failed');
            });
        } catch (RuntimeException) {
            $this->record(OrderEventType::OrderCanceled);
        }

        $events = $this->events();
        $this->assertSame(['processing_started', 'order_canceled'], $this->types($events));
        $this->assertSame(1, $events[0]->transactionLevel);
        $this->assertSame(0, $events[1]->transactionLevel);
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testMarksTheStepsOfTheRunAsUndoneWhenSavingTheOrderFails(): void
    {
        $order = $this->givenAnOrder();
        $lock = $this->objectManager->create(OrderLockService::class, [
            'orderRepositoryFactory' => $this->repositoryFactoryWhoseSaveFails(),
        ]);

        try {
            $lock->execute($order, function (): void {
                $this->record(OrderEventType::ProcessingFinished);
                $this->record(OrderEventType::InvoicePaid);
            });
        } catch (CouldNotSaveException) {
        }

        $events = $this->objectManager->get(MarkUndoneEvents::class)->execute($this->events());
        $this->assertSame(['processing_finished', 'invoice_paid', 'order_save_failed'], $this->types($events));
        $this->assertTrue($events[0]->isRolledBack);
        $this->assertTrue($events[1]->isRolledBack);
        $this->assertNotNull($events[2]->runId);
        $this->assertSame($events[2]->runId, $events[0]->runId);
    }

    private function repositoryFactoryWhoseSaveFails(): OrderRepositoryInterfaceFactory
    {
        $repository = $this->objectManager->get(OrderRepositoryInterface::class);

        return new class ($repository) extends OrderRepositoryInterfaceFactory {
            public function __construct(private readonly OrderRepositoryInterface $repository)
            {
            }

            public function create(array $data = []): OrderRepositoryInterface
            {
                return new SaveFailsOrderRepositoryFake($this->repository);
            }
        };
    }

    private function givenAnOrder(): OrderInterface
    {
        $order = $this->loadOrder('100000001');
        $this->orderId = (int) $order->getEntityId();

        return $order;
    }

    private function record(OrderEventType $type): void
    {
        $this->objectManager->get(RecordOrderEvent::class)->execute((int) $this->orderId, $type);
    }

    /**
     * @return OrderEvent[]
     */
    private function events(): array
    {
        return $this->objectManager->get(OrderEventStorage::class)->forOrder((int) $this->orderId);
    }

    /**
     * @param OrderEvent[] $events
     * @return string[]
     */
    private function types(array $events): array
    {
        return array_map(fn (OrderEvent $event): string => $event->type, $events);
    }
}
