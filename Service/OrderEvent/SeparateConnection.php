<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Service\OrderEvent;

use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\Config\ConfigOptionsListConstants;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Exception\RuntimeException;
use Magento\Framework\Model\ResourceModel\Type\Db\ConnectionFactoryInterface;

class SeparateConnection
{
    private const PERSISTENT = 'persistent';

    private ?AdapterInterface $connection = null;

    public function __construct(
        private readonly DeploymentConfig $deploymentConfig,
        private readonly ConnectionFactoryInterface $connectionFactory,
    ) {
    }

    /**
     * @throws RuntimeException
     */
    public function get(): AdapterInterface
    {
        return $this->connection ??= $this->create();
    }

    public function close(): void
    {
        $this->connection?->closeConnection();
    }

    /**
     * @throws RuntimeException
     */
    private function create(): AdapterInterface
    {
        $config = $this->deploymentConfig->get(ConfigOptionsListConstants::CONFIG_PATH_DB_CONNECTION_DEFAULT);
        if (!is_array($config)) {
            throw new RuntimeException(__('The default database connection is not configured.'));
        }

        return $this->connectionFactory->create([self::PERSISTENT => false] + $config);
    }
}
