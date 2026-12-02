<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Test\Integration\Service\OrderEvent;

use Mollie\Payment\Service\OrderEvent\OrderEventErrorStorage;
use Mollie\Payment\Test\Integration\IntegrationTestCase;

class OrderEventErrorStorageTest extends IntegrationTestCase
{
    use ClearsRecordedOrderEvents;

    private const ORDER_ID = 987656;
    private const OTHER_ORDER_ID = 987657;

    public function testFindsTheDetailsOfARun(): void
    {
        $storage = $this->objectManager->create(OrderEventErrorStorage::class);

        $storage->store(self::ORDER_ID, 'aaaa1111', '{"exception":"First"}');
        $storage->store(self::OTHER_ORDER_ID, 'bbbb2222', '{"exception":"Other"}');

        $this->assertSame('{"exception":"First"}', $storage->find(self::ORDER_ID, 'aaaa1111'));
        $this->assertNull($storage->find(self::ORDER_ID, 'bbbb2222'));
    }

    public function testKeepsOnlyTheLatestThreeOfAnOrder(): void
    {
        $storage = $this->objectManager->create(OrderEventErrorStorage::class);

        array_map(
            fn (int $number) => $storage->store(self::ORDER_ID, 'run0000' . $number, '{"number":' . $number . '}'),
            range(1, 5),
        );
        $storage->store(self::OTHER_ORDER_ID, 'other001', '{}');

        $this->assertSame(['run00005', 'run00004', 'run00003'], $this->runIdsOf(self::ORDER_ID));
        $this->assertSame(['other001'], $this->runIdsOf(self::OTHER_ORDER_ID));
    }

    public function testStopsAtTheShopWideLimitAndWritesOneMarker(): void
    {
        $storage = $this->objectManager->create(OrderEventErrorStorage::class, ['maxRows' => $this->rowCount() + 2]);

        $storage->store(self::ORDER_ID, 'run00001', '{}');
        $storage->store(self::ORDER_ID, 'run00002', '{}');
        $storage->store(self::ORDER_ID, 'run00003', '{}');
        $storage->store(self::OTHER_ORDER_ID, 'run00004', '{}');

        $this->assertSame(['run00002', 'run00001'], $this->runIdsOf(self::ORDER_ID));
        $this->assertSame([], $this->runIdsOf(self::OTHER_ORDER_ID));
        $this->assertSame([OrderEventErrorStorage::LIMIT_REACHED], $this->detailsOf(0));
    }

    /**
     * @return string[]
     */
    private function runIdsOf(int $orderId): array
    {
        return array_column($this->rowsOf($orderId), 'run_id');
    }

    /**
     * @return string[]
     */
    private function detailsOf(int $orderId): array
    {
        return array_column($this->rowsOf($orderId), 'details');
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function rowsOf(int $orderId): array
    {
        return array_values(array_filter(
            $this->objectManager->get(OrderEventErrorStorage::class)->newestFirst(5000),
            fn (array $row): bool => (int) $row['order_id'] === $orderId,
        ));
    }

    private function rowCount(): int
    {
        return count($this->objectManager->get(OrderEventErrorStorage::class)->newestFirst(5000));
    }
}
