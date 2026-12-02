<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Service\OrderEvent;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Adapter\Pdo\Mysql;

/**
 * The tables live on the default connection. When that connection has no open transaction it is used directly, so
 * recording needs no extra connection. Inside a transaction a separate connection is used, so a recorded step never
 * becomes part of the order transaction. That connection stays open until the current run ends (one connect per
 * run), or is closed right away when there is no run, so it is never held for the rest of a request or by an idle
 * queue consumer.
 */
class OrderEventConnection
{
    public function __construct(
        private readonly ResourceConnection $resourceConnection,
        private readonly SeparateConnection $separateConnection,
        private readonly CurrentRun $currentRun,
    ) {
    }

    /**
     * @template T
     * @param callable(AdapterInterface): T $callback
     * @return T
     */
    public function execute(callable $callback): mixed
    {
        $connection = $this->resourceConnection->getConnection(ResourceConnection::DEFAULT_CONNECTION);
        if (!$this->isInTransaction($connection)) {
            return $callback($connection);
        }

        try {
            return $callback($this->separateConnection->get());
        } finally {
            $this->releaseOutsideARun();
        }
    }

    public function release(): void
    {
        $this->separateConnection->close();
    }

    private function releaseOutsideARun(): void
    {
        if ($this->currentRun->id() !== null) {
            return;
        }

        $this->release();
    }

    private function isInTransaction(AdapterInterface $connection): bool
    {
        return !$connection instanceof Mysql || $connection->getTransactionLevel() > 0;
    }
}
