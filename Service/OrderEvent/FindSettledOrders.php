<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Service\OrderEvent;

use Magento\Framework\App\ResourceConnection;
use Magento\Sales\Model\Order;
use Zend_Db_Expr;

class FindSettledOrders
{
    private const CONNECTION = 'sales';

    private const PAID_STATES = [Order::STATE_PROCESSING, Order::STATE_COMPLETE, Order::STATE_CLOSED];

    public function __construct(
        private readonly ResourceConnection $resourceConnection,
    ) {
    }

    /**
     * @param int[] $orderIds
     * @return array<int, bool> Whether the order is paid and fully invoiced, for every order that still exists
     */
    public function execute(array $orderIds): array
    {
        if ($orderIds === []) {
            return [];
        }

        $connection = $this->resourceConnection->getConnection(self::CONNECTION);
        $isSettled = 'base_total_invoiced >= base_grand_total AND '
            . $connection->quoteInto('state IN (?)', self::PAID_STATES);

        $select = $connection->select()
            ->from(
                $this->resourceConnection->getTableName('sales_order', self::CONNECTION),
                ['entity_id', 'is_settled' => new Zend_Db_Expr('COALESCE(' . $isSettled . ', 0)')],
            )
            ->where('entity_id IN (?)', $orderIds);

        return array_map(boolval(...), $connection->fetchPairs($select));
    }
}
