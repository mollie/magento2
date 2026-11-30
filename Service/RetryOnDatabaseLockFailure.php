<?php
/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Service;

use Magento\Framework\DB\Adapter\DeadlockException;
use Magento\Framework\DB\Adapter\LockWaitException;
use Mollie\Payment\Config;

class RetryOnDatabaseLockFailure
{
    private const MAX_ATTEMPTS = 3;

    public function __construct(
        private Config $config
    ) {}

    /**
     * MySQL rolls back the transaction of the process that loses a deadlock or waits too long for a lock, and asks
     * to restart it. The callback must therefore start its own transaction and read everything it needs again.
     *
     * @template T
     * @param callable(): T $callback
     * @return T The result of the callback
     * @throws DeadlockException
     * @throws LockWaitException
     */
    public function execute(callable $callback): mixed
    {
        return $this->attempt($callback, 1);
    }

    /**
     * @template T
     * @param callable(): T $callback
     * @return T
     * @throws DeadlockException
     * @throws LockWaitException
     */
    private function attempt(callable $callback, int $attempt): mixed
    {
        try {
            return $callback();
        } catch (DeadlockException | LockWaitException $exception) {
            if ($attempt >= self::MAX_ATTEMPTS) {
                throw $exception;
            }

            $this->config->addToLog('info', sprintf(
                'Attempt %d of %d failed on a database lock, trying again: %s',
                $attempt,
                self::MAX_ATTEMPTS,
                $exception->getMessage(),
            ));

            return $this->attempt($callback, $attempt + 1);
        }
    }
}
