<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Test\Integration\Cron;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use Magento\Framework\App\ResourceConnection;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Mollie\Payment\Cron\RemoveOldOrderEvents;
use Mollie\Payment\Service\OrderEvent\OrderEvent;
use Mollie\Payment\Service\OrderEvent\OrderEventErrorStorage;
use Mollie\Payment\Service\OrderEvent\OrderEventStorage;
use Mollie\Payment\Service\OrderEvent\SeparateConnection;
use Mollie\Payment\Test\Integration\IntegrationTestCase;
use Mollie\Payment\Test\Integration\Service\OrderEvent\ClearsRecordedOrderEvents;

class RemoveOldOrderEventsTest extends IntegrationTestCase
{
    use ClearsRecordedOrderEvents;

    private const DELETED_ORDER_ID = 987654;

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testRemovesTheEventsOfAPaidAndInvoicedOrderAfterThreeDays(): void
    {
        $orderId = $this->givenAnOrder(Order::STATE_PROCESSING, 100.0);
        $this->givenAnEventOfAge($orderId, 'P4D', 'webhook_received');
        $this->givenAnEventOfAge($orderId, 'P2D', 'customer_returned');

        $this->objectManager->create(RemoveOldOrderEvents::class)->execute();

        $this->assertSame(['customer_returned'], $this->typesOf($orderId));
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testKeepsTheEventsOfAnOrderThatIsNotPaidYetForThirtyDays(): void
    {
        $orderId = $this->givenAnOrder(Order::STATE_PENDING_PAYMENT, 0.0);
        $this->givenAnEventOfAge($orderId, 'P31D', 'transaction_started');
        $this->givenAnEventOfAge($orderId, 'P29D', 'webhook_received');
        $this->givenAnEventOfAge($orderId, 'P4D', 'customer_returned');

        $this->objectManager->create(RemoveOldOrderEvents::class)->execute();

        $this->assertSame(['webhook_received', 'customer_returned'], $this->typesOf($orderId));
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testKeepsTheEventsOfAProcessingOrderThatIsNotFullyInvoiced(): void
    {
        $orderId = $this->givenAnOrder(Order::STATE_PROCESSING, 40.0);
        $this->givenAnEventOfAge($orderId, 'P4D', 'webhook_received');

        $this->objectManager->create(RemoveOldOrderEvents::class)->execute();

        $this->assertSame(['webhook_received'], $this->typesOf($orderId));
    }

    public function testRemovesTheEventsOfADeletedOrderAfterThreeDays(): void
    {
        $this->givenAnEventOfAge(self::DELETED_ORDER_ID, 'P4D', 'webhook_received');
        $this->givenAnEventOfAge(self::DELETED_ORDER_ID, 'P1D', 'customer_returned');

        $this->objectManager->create(RemoveOldOrderEvents::class)->execute();

        $this->assertSame(['customer_returned'], $this->typesOf(self::DELETED_ORDER_ID));
    }

    public function testWorksThroughTheTableInSeveralBatches(): void
    {
        array_map(
            fn (int $number) => $this->givenAnEventOfAge(self::DELETED_ORDER_ID, 'P4D', 'webhook_received'),
            range(1, 5),
        );
        $this->givenAnEventOfAge(self::DELETED_ORDER_ID, 'P1D', 'customer_returned');

        $this->objectManager->create(RemoveOldOrderEvents::class, ['batchSize' => 2])->execute();

        $this->assertSame(['customer_returned'], $this->typesOf(self::DELETED_ORDER_ID));
    }

    public function testRemovesTechnicalDetailsAfterSevenDaysInSeveralBatches(): void
    {
        $storage = $this->objectManager->get(OrderEventErrorStorage::class);
        array_map(
            fn (int $number) => $storage->store(self::DELETED_ORDER_ID + $number, 'oldrun0' . $number, '{}'),
            range(1, 5),
        );
        $storage->store(self::DELETED_ORDER_ID, 'newrun01', '{}');
        $this->objectManager->get(SeparateConnection::class)->get()->update(
            $this->objectManager->get(ResourceConnection::class)->getTableName(OrderEventErrorStorage::TABLE),
            ['created_at' => $this->momentOfAge('P8D')],
            ['run_id LIKE ?' => 'oldrun0%'],
        );

        $this->objectManager->create(RemoveOldOrderEvents::class, ['batchSize' => 2])->execute();

        $this->assertNull($storage->find(self::DELETED_ORDER_ID + 1, 'oldrun01'));
        $this->assertNull($storage->find(self::DELETED_ORDER_ID + 5, 'oldrun05'));
        $this->assertSame('{}', $storage->find(self::DELETED_ORDER_ID, 'newrun01'));
    }

    private function givenAnOrder(string $state, float $invoiced): int
    {
        $order = $this->loadOrder('100000001');
        $order->setState($state);
        $order->setBaseGrandTotal(100.0);
        $order->setBaseTotalInvoiced($invoiced);
        $this->objectManager->get(OrderRepositoryInterface::class)->save($order);

        return (int) $order->getEntityId();
    }

    private function givenAnEventOfAge(int $orderId, string $age, string $type): void
    {
        $this->objectManager->get(OrderEventStorage::class)->record([
            'order_id' => $orderId,
            'type' => $type,
            'created_at' => $this->momentOfAge($age),
        ]);
    }

    private function momentOfAge(string $age): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('UTC')))
            ->sub(new DateInterval($age))
            ->format('Y-m-d H:i:s');
    }

    /**
     * @return string[]
     */
    private function typesOf(int $orderId): array
    {
        return array_map(
            fn (OrderEvent $event): string => $event->type,
            $this->objectManager->get(OrderEventStorage::class)->forOrder($orderId),
        );
    }
}
