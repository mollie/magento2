<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Service\OrderEvent;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Zend_Db_Expr;

class OrderEventStorage
{
    public const TABLE = 'mollie_order_event';

    private const MAX_PER_ORDER = 500;

    public function __construct(
        private readonly OrderEventConnection $orderEventConnection,
        private readonly ResourceConnection $resourceConnection,
    ) {
    }

    /**
     * @param array<string, int|string|null> $row
     */
    public function record(array $row): void
    {
        $this->orderEventConnection->execute(
            fn (AdapterInterface $connection): int => $connection->insertOnDuplicate($this->table(), $row, [
                'repeat_count' => new Zend_Db_Expr('repeat_count + 1'),
                'last_seen_at' => new Zend_Db_Expr('VALUES(created_at)'),
                'run_id',
                'process_id',
                'transaction_level',
            ]),
        );
    }

    /**
     * @return OrderEvent[]
     */
    public function forOrder(int $orderId): array
    {
        $rows = $this->orderEventConnection->execute(
            fn (AdapterInterface $connection): array => $connection->fetchAll(
                $connection->select()
                    ->from($this->table())
                    ->where('order_id = ?', $orderId)
                    ->order(['created_at DESC', 'microseconds DESC', 'entity_id DESC'])
                    ->limit(self::MAX_PER_ORDER),
            ),
        );

        return array_map(OrderEvent::fromRow(...), array_reverse($rows));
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

    /**
     * @return array<int, array{entity_id: string, order_id: string, created_at: string}>
     */
    public function batchAfter(int $afterId, int $size): array
    {
        return $this->orderEventConnection->execute(
            fn (AdapterInterface $connection): array => $connection->fetchAll(
                $connection->select()
                    ->from($this->table(), ['entity_id', 'order_id', 'created_at'])
                    ->where('entity_id > ?', $afterId)
                    ->order('entity_id ASC')
                    ->limit($size),
            ),
        );
    }

    /**
     * @param int[] $ids
     */
    public function delete(array $ids): void
    {
        if ($ids === []) {
            return;
        }

        $this->orderEventConnection->execute(
            fn (AdapterInterface $connection): int => $connection->delete(
                $this->table(),
                ['entity_id IN (?)' => $ids],
            ),
        );
    }

    private function table(): string
    {
        return $this->resourceConnection->getTableName(self::TABLE);
    }
}
