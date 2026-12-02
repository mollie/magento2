<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Test\Integration\Service\OrderEvent;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Adapter\Pdo\Mysql;
use Mollie\Payment\Service\OrderEvent\OrderEventConnection;
use Mollie\Payment\Service\OrderEvent\RecordOrderEvent;
use Mollie\Payment\Service\OrderEvent\SeparateConnection;
use Mollie\Payment\Test\Integration\IntegrationTestCase;

/**
 * @magentoDbIsolation disabled
 */
class OrderEventConnectionTest extends IntegrationTestCase
{
    private const CONNECTION_ID = 'SELECT CONNECTION_ID()';

    public function testUsesTheConnectionOfTheShopWhenNoTransactionIsOpen(): void
    {
        $shop = $this->shopConnection();

        $used = $this->connection()->execute(
            fn (AdapterInterface $connection): string => (string) $connection->fetchOne(self::CONNECTION_ID),
        );

        $this->assertSame((string) $shop->fetchOne(self::CONNECTION_ID), $used);
        $this->assertFalse($this->separateConnection()->isConnected());
    }

    public function testUsesASeparateConnectionInsideATransactionAndClosesItRightAfterwardsOutsideARun(): void
    {
        $shop = $this->shopConnection();
        $shop->beginTransaction();

        try {
            $used = $this->connection()->execute(
                fn (AdapterInterface $connection): string => (string) $connection->fetchOne(self::CONNECTION_ID),
            );
            $shopId = (string) $shop->fetchOne(self::CONNECTION_ID);
        } finally {
            $shop->rollBack();
        }

        $this->assertNotSame($shopId, $used);
        $this->assertFalse($this->separateConnection()->isConnected());
    }

    public function testKeepsTheSeparateConnectionOpenDuringARunAndClosesItWhenTheRunEnds(): void
    {
        $shop = $this->shopConnection();
        $recorder = $this->objectManager->get(RecordOrderEvent::class);

        $isOpenDuringTheRun = $recorder->duringRun(function () use ($shop): bool {
            $shop->beginTransaction();

            try {
                $first = $this->connection()->execute(
                    fn (AdapterInterface $connection): string => (string) $connection->fetchOne(self::CONNECTION_ID),
                );
                $second = $this->connection()->execute(
                    fn (AdapterInterface $connection): string => (string) $connection->fetchOne(self::CONNECTION_ID),
                );
            } finally {
                $shop->rollBack();
            }

            return $first === $second && $this->separateConnection()->isConnected();
        });

        $this->assertTrue($isOpenDuringTheRun);
        $this->assertFalse($this->separateConnection()->isConnected());
    }

    private function connection(): OrderEventConnection
    {
        return $this->objectManager->get(OrderEventConnection::class);
    }

    private function shopConnection(): AdapterInterface
    {
        return $this->objectManager->get(ResourceConnection::class)->getConnection(ResourceConnection::DEFAULT_CONNECTION);
    }

    private function separateConnection(): Mysql
    {
        /** @var Mysql $connection */
        $connection = $this->objectManager->get(SeparateConnection::class)->get();

        return $connection;
    }
}
