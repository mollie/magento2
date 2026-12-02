<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Cron;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use Mollie\Payment\Service\OrderEvent\FindSettledOrders;
use Mollie\Payment\Service\OrderEvent\OrderEventErrorStorage;
use Mollie\Payment\Service\OrderEvent\OrderEventStorage;

class RemoveOldOrderEvents
{
    public const RETENTION = 'P30D';

    public const RETENTION_PAID_ORDERS = 'P3D';

    public const RETENTION_ERROR_DETAILS = 'P7D';

    private const BATCH_SIZE = 1000;

    private const DATE_FORMAT = 'Y-m-d H:i:s';

    public function __construct(
        private readonly OrderEventStorage $storage,
        private readonly OrderEventErrorStorage $errorStorage,
        private readonly FindSettledOrders $findSettledOrders,
        private readonly int $batchSize = self::BATCH_SIZE,
    ) {
    }

    public function execute(): void
    {
        $this->removeEvents($this->before(self::RETENTION_PAID_ORDERS), $this->before(self::RETENTION));
        $this->removeErrorDetails($this->before(self::RETENTION_ERROR_DETAILS));
    }

    private function removeEvents(string $settledOrdersBefore, string $allBefore): void
    {
        $lastId = 0;

        do {
            $batch = $this->storage->batchAfter($lastId, $this->batchSize);
            $this->storage->delete($this->expiredIds($batch, $settledOrdersBefore, $allBefore));
            $last = end($batch);
            $lastId = $last === false ? $lastId : (int) $last['entity_id'];
        } while (count($batch) === $this->batchSize && $last['created_at'] < $settledOrdersBefore);
    }

    /**
     * @param array<int, array{entity_id: string, order_id: string, created_at: string}> $batch
     * @return int[]
     */
    private function expiredIds(array $batch, string $settledOrdersBefore, string $allBefore): array
    {
        $candidates = array_filter($batch, fn (array $row): bool => $row['created_at'] < $settledOrdersBefore);
        $settledOrders = $this->findSettledOrders->execute(
            array_values(array_unique(array_map(fn (array $row): int => (int) $row['order_id'], $candidates))),
        );

        return array_map(
            fn (array $row): int => (int) $row['entity_id'],
            array_filter(
                $candidates,
                fn (array $row): bool => $row['created_at'] < $allBefore
                    || ($settledOrders[(int) $row['order_id']] ?? true),
            ),
        );
    }

    private function removeErrorDetails(string $before): void
    {
        do {
            $deleted = $this->errorStorage->deleteBatchOlderThan($before, $this->batchSize);
        } while ($deleted === $this->batchSize);
    }

    private function before(string $retention): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('UTC')))
            ->sub(new DateInterval($retention))
            ->format(self::DATE_FORMAT);
    }
}
