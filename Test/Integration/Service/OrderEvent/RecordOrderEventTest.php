<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Test\Integration\Service\OrderEvent;

use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\ResourceConnection;
use Mollie\Payment\Service\OrderEvent\BuildOrderEventRow;
use Mollie\Payment\Service\OrderEvent\CurrentRun;
use Mollie\Payment\Service\OrderEvent\OrderEvent;
use Mollie\Payment\Service\OrderEvent\OrderEventStorage;
use Mollie\Payment\Service\OrderEvent\OrderEventType;
use Mollie\Payment\Service\OrderEvent\RecordOrderEvent;
use Mollie\Payment\Service\OrderEvent\RequestOrigin;
use Mollie\Payment\Service\OrderEvent\SeparateConnection;
use Mollie\Payment\Test\Fakes\Logger\LoggerFake;
use Mollie\Payment\Test\Fakes\Service\OrderEvent\OrderEventStorageFake;
use Mollie\Payment\Test\Integration\IntegrationTestCase;
use PDO;
use RuntimeException;

class RecordOrderEventTest extends IntegrationTestCase
{
    use ClearsRecordedOrderEvents;

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoConfigFixture current_store payment/mollie_general/record_payment_flow 1
     */
    public function testRecordsTheEventWithItsOriginProcessIdAndMoment(): void
    {
        $orderId = $this->orderId();
        $origin = $this->objectManager->create(RequestOrigin::class, [
            'sapi' => 'cli',
            'arguments' => ['bin/magento', 'queue:consumers:start', 'mollie.transaction.processor'],
        ]);
        $buildRow = $this->objectManager->create(BuildOrderEventRow::class, ['requestOrigin' => $origin]);

        $this->objectManager->create(RecordOrderEvent::class, ['buildOrderEventRow' => $buildRow])
            ->execute($orderId, OrderEventType::WebhookReceived, ['transaction_id' => 'tr_recorded']);

        $event = $this->onlyEventOf($orderId);
        $this->assertSame('webhook_received', $event->type);
        $this->assertSame('cli: queue:consumers:start mollie.transaction.processor', $event->origin);
        $this->assertSame(getmypid(), $event->processId);
        $this->assertSame(['transaction_id' => 'tr_recorded'], $event->context);
        $this->assertFalse($event->isRolledBack);
        $this->assertSame(1, $event->repeatCount);
        $this->assertMatchesRegularExpression(
            '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{6}\+00:00$/',
            $event->timestamp(),
        );
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoConfigFixture current_store payment/mollie_general/record_payment_flow 0
     * @magentoConfigFixture current_store payment/mollie_general/debug 1
     */
    public function testRecordsNothingAndDoesNotTouchTheDatabaseWhileRecordingIsOff(): void
    {
        $orderId = $this->orderId();
        $storage = $this->objectManager->create(OrderEventStorageFake::class);
        $recorder = $this->objectManager->create(RecordOrderEvent::class, ['storage' => $storage]);

        $recorder->execute($orderId, OrderEventType::WebhookReceived);
        $recorder->failed($orderId, OrderEventType::ProcessingFailed, new RuntimeException('[TEST] Failed'));

        $this->assertSame(0, $storage->getTimesRecorded());
        $this->assertSame([], $this->eventsOf($orderId));
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoConfigFixture current_store payment/mollie_general/record_payment_flow 1
     * @magentoConfigFixture current_store payment/mollie_general/debug 0
     */
    public function testRecordsWhileDebugRequestsIsOff(): void
    {
        $orderId = $this->orderId();

        $this->objectManager->create(RecordOrderEvent::class)->execute($orderId, OrderEventType::WebhookReceived);

        $this->assertCount(1, $this->eventsOf($orderId));
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testWritesExactlyOnceForEveryEvent(): void
    {
        $orderId = $this->orderId();
        $storage = $this->objectManager->create(OrderEventStorageFake::class);
        $recorder = $this->objectManager->create(RecordOrderEvent::class, ['storage' => $storage]);

        $recorder->execute($orderId, OrderEventType::ProcessingStarted, ['type' => 'webhook']);
        $recorder->execute($orderId, OrderEventType::ProcessingStarted, ['type' => 'webhook']);
        $recorder->execute($orderId, OrderEventType::ProcessingFinished, ['mollie_status' => 'open']);

        $this->assertSame(3, $storage->getTimesRecorded());
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testCountsARepeatedIdenticalEventOnOneRow(): void
    {
        $orderId = $this->orderId();
        $recorder = $this->objectManager->create(RecordOrderEvent::class);

        $recorder->execute($orderId, OrderEventType::ProcessingFinished, ['type' => 'webhook', 'mollie_status' => 'open']);
        $recorder->execute($orderId, OrderEventType::ProcessingFinished, ['type' => 'webhook', 'mollie_status' => 'open']);
        $recorder->execute($orderId, OrderEventType::ProcessingFinished, ['type' => 'webhook', 'mollie_status' => 'open']);

        $event = $this->onlyEventOf($orderId);
        $this->assertSame(3, $event->repeatCount);
        $this->assertNotNull($event->lastSeenAt);
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testKeepsEventsWithADifferentOutcomeApart(): void
    {
        $orderId = $this->orderId();
        $recorder = $this->objectManager->create(RecordOrderEvent::class);

        $recorder->execute($orderId, OrderEventType::ProcessingFinished, ['mollie_status' => 'open']);
        $recorder->execute($orderId, OrderEventType::ProcessingFinished, ['mollie_status' => 'paid']);
        $recorder->execute($orderId, OrderEventType::ProcessingStarted, ['mollie_status' => 'paid']);

        $this->assertSame([1, 1, 1], array_map(
            fn (OrderEvent $event): int => $event->repeatCount,
            $this->eventsOf($orderId),
        ));
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testNeverCollapsesNewTransactionsAndPaidInvoices(): void
    {
        $orderId = $this->orderId();
        $recorder = $this->objectManager->create(RecordOrderEvent::class);

        $recorder->execute($orderId, OrderEventType::InvoicePaid, ['amount' => '50.00', 'currency' => 'EUR']);
        $recorder->execute($orderId, OrderEventType::InvoicePaid, ['amount' => '50.00', 'currency' => 'EUR']);
        $recorder->execute($orderId, OrderEventType::TransactionStarted, ['transaction_id' => 'tr_same']);
        $recorder->execute($orderId, OrderEventType::TransactionStarted, ['transaction_id' => 'tr_same']);

        $this->assertCount(4, $this->eventsOf($orderId));
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testGivesEveryEventOfARunTheSameRunId(): void
    {
        $orderId = $this->orderId();
        $recorder = $this->objectManager->get(RecordOrderEvent::class);

        $recorder->duringRun(function () use ($recorder, $orderId): void {
            $recorder->execute($orderId, OrderEventType::ProcessingStarted);
            $recorder->execute($orderId, OrderEventType::ProcessingFinished);
        });
        $recorder->execute($orderId, OrderEventType::OrderCanceled);

        [$started, $finished, $canceled] = $this->eventsOf($orderId);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{8}$/', (string) $started->runId);
        $this->assertSame($started->runId, $finished->runId);
        $this->assertNull($canceled->runId);
        $this->assertNull($this->objectManager->get(CurrentRun::class)->id());
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testLeavesOutContextThatIsNotOnTheAllowlist(): void
    {
        $orderId = $this->orderId();

        $this->objectManager->create(RecordOrderEvent::class)->execute($orderId, OrderEventType::TransactionStarted, [
            'transaction_id' => 'tr_allowed',
            'email' => 'customer@example.com',
            'amount' => ['value' => '10.00'],
            'mollie_status' => 'open',
        ]);

        $this->assertSame(
            ['transaction_id' => 'tr_allowed', 'mollie_status' => 'open'],
            $this->onlyEventOf($orderId)->context,
        );
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoConfigFixture current_store payment/mollie_general/debug 0
     */
    public function testLogsTheFailureOncePerProcessInsteadOfThrowingWhenTheEventCannotBeStored(): void
    {
        $orderId = $this->orderId();
        $logger = new LoggerFake();
        $storage = $this->objectManager->create(OrderEventStorageFake::class);
        $storage->givenRecordingFails();
        $recorder = $this->objectManager->create(RecordOrderEvent::class, ['storage' => $storage, 'logger' => $logger]);

        $recorder->execute($orderId, OrderEventType::WebhookReceived);
        $recorder->failed($orderId, OrderEventType::ProcessingFailed, new RuntimeException('[TEST] Failed'));

        $this->assertSame([], $this->eventsOf($orderId));
        $this->assertCount(1, $logger->getMessages());
        $this->assertStringContainsString('unable to record the payment flow of an order', $logger->getMessages()[0]);
    }

    public function testNeverSharesAPersistentConnectionWithTheShop(): void
    {
        $default = $this->objectManager->get(DeploymentConfig::class)->get('db/connection/default');
        $deploymentConfig = $this->objectManager->create(DeploymentConfig::class, [
            'overrideData' => ['db' => ['connection' => ['default' => ['persistent' => '1'] + $default]]],
        ]);

        $connection = $this->objectManager
            ->create(SeparateConnection::class, ['deploymentConfig' => $deploymentConfig])
            ->get();

        $this->assertNotSame(
            $this->objectManager->get(ResourceConnection::class)->getConnection()->fetchOne('SELECT CONNECTION_ID()'),
            $connection->fetchOne('SELECT CONNECTION_ID()'),
        );
        $this->assertEmpty($connection->getConnection()->getAttribute(PDO::ATTR_PERSISTENT));
    }

    private function orderId(): int
    {
        return (int) $this->loadOrder('100000001')->getEntityId();
    }

    private function onlyEventOf(int $orderId): OrderEvent
    {
        $events = $this->eventsOf($orderId);
        $this->assertCount(1, $events);

        return $events[0];
    }

    /**
     * @return OrderEvent[]
     */
    private function eventsOf(int $orderId): array
    {
        return $this->objectManager->get(OrderEventStorage::class)->forOrder($orderId);
    }
}
