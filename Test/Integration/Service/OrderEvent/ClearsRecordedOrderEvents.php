<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Test\Integration\Service\OrderEvent;

use Magento\Framework\App\ResourceConnection;
use Magento\TestFramework\Helper\Bootstrap;
use Mollie\Payment\Service\OrderEvent\OrderEventErrorStorage;
use Mollie\Payment\Service\OrderEvent\OrderEventStorage;
use Mollie\Payment\Service\OrderEvent\SeparateConnection;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;

/**
 * Events written inside a transaction go over a separate connection, so the transaction of a test does not roll
 * them back.
 */
trait ClearsRecordedOrderEvents
{
    /**
     * @before
     * @after
     */
    #[Before]
    #[After]
    public function clearRecordedOrderEvents(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $resource = $objectManager->get(ResourceConnection::class);
        $connection = $objectManager->get(SeparateConnection::class)->get();

        $connection->delete($resource->getTableName(OrderEventStorage::TABLE));
        $connection->delete($resource->getTableName(OrderEventErrorStorage::TABLE));
    }
}
