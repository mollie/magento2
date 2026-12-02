<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Service\OrderEvent;

use DateTimeImmutable;
use DateTimeZone;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;

class OrderEventErrorStorage
{
    public const TABLE = 'mollie_order_event_error';

    public const MAX_PER_ORDER = 3;

    public const MAX_ROWS = 2000;

    public const LIMIT_REACHED = '{"limit_reached":true}';

    private const MARKER_ORDER_ID = 0;

    public function __construct(
        private readonly OrderEventConnection $orderEventConnection,
        private readonly ResourceConnection $resourceConnection,
        private readonly int $maxRows = self::MAX_ROWS,
    ) {
    }

    public function store(int $orderId, ?string $runId, string $details): void
    {
        $this->orderEventConnection->execute(function (AdapterInterface $connection) use ($orderId, $runId, $details): void {
            if ($this->count($connection) >= $this->maxRows) {
                $this->markLimitReached($connection);

                return;
            }

            $this->insert($connection, $orderId, $runId, $details);
            $this->keepLatestOfOrder($connection, $orderId);
        });
    }

    public function find(int $orderId, string $runId): ?string
    {
        $details = $this->orderEventConnection->execute(
            fn (AdapterInterface $connection): array => $connection->fetchCol(
                $connection->select()
                    ->from($this->table(), 'details')
                    ->where('order_id = ?', $orderId)
                    ->where('run_id = ?', $runId)
                    ->order('entity_id DESC')
                    ->limit(1),
            ),
        );

        return $details === [] ? null : (string) $details[0];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function newestFirst(int $limit): array
    {
        return $this->orderEventConnection->execute(
            fn (AdapterInterface $connection): array => $connection->fetchAll(
                $connection->select()
                    ->from($this->table())
                    ->order('entity_id DESC')
                    ->limit($limit),
            ),
        );
    }

    public function deleteBatchOlderThan(string $moment, int $batchSize): int
    {
        return $this->orderEventConnection->execute(function (AdapterInterface $connection) use ($moment, $batchSize): int {
            $ids = $connection->fetchCol(
                $connection->select()
                    ->from($this->table(), 'entity_id')
                    ->where('created_at < ?', $moment)
                    ->order('entity_id ASC')
                    ->limit($batchSize),
            );
            if ($ids === []) {
                return 0;
            }

            return $connection->delete($this->table(), ['entity_id IN (?)' => $ids]);
        });
    }

    private function count(AdapterInterface $connection): int
    {
        return (int) $connection->fetchOne($connection->select()->from($this->table(), 'COUNT(*)'));
    }

    private function markLimitReached(AdapterInterface $connection): void
    {
        $select = $connection->select()
            ->from($this->table(), 'entity_id')
            ->where('order_id = ?', self::MARKER_ORDER_ID)
            ->limit(1);

        if ($connection->fetchCol($select) !== []) {
            return;
        }

        $this->insert($connection, self::MARKER_ORDER_ID, null, self::LIMIT_REACHED);
    }

    private function insert(AdapterInterface $connection, int $orderId, ?string $runId, string $details): void
    {
        $connection->insert($this->table(), [
            'order_id' => $orderId,
            'run_id' => $runId,
            'details' => $details,
            'created_at' => (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s'),
        ]);
    }

    private function keepLatestOfOrder(AdapterInterface $connection, int $orderId): void
    {
        $select = $connection->select()
            ->from($this->table(), 'entity_id')
            ->where('order_id = ?', $orderId)
            ->order('entity_id DESC');

        $outdated = array_slice($connection->fetchCol($select), self::MAX_PER_ORDER);
        if ($outdated === []) {
            return;
        }

        $connection->delete($this->table(), ['entity_id IN (?)' => $outdated]);
    }

    private function table(): string
    {
        return $this->resourceConnection->getTableName(self::TABLE);
    }
}
