<?php
/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Plugin\Sales\Model\Order;

use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\OrderRepositoryInterfaceFactory;
use Magento\Sales\Model\Order\CustomerAssignment;
use Throwable;

class LockOrderWhenAssigningCustomer
{
    private const METHOD_PREFIX = 'mollie_methods_';
    private const SALES_CONNECTION = 'sales';

    public function __construct(
        private OrderRepositoryInterfaceFactory $orderRepositoryFactory,
        private ResourceConnection $resourceConnection
    ) {}

    public function aroundExecute(
        CustomerAssignment $subject,
        callable $proceed,
        OrderInterface $order,
        CustomerInterface $customer
    ): void {
        if (!$this->isMollieOrder($order)) {
            $proceed($order, $customer);
            return;
        }

        $order->setData($this->assignToTheCurrentOrder($proceed, $order, $customer)->getData());
    }

    private function assignToTheCurrentOrder(
        callable $proceed,
        OrderInterface $order,
        CustomerInterface $customer
    ): OrderInterface {
        $connection = $this->resourceConnection->getConnection(self::SALES_CONNECTION);
        $connection->beginTransaction();

        try {
            $currentOrder = $this->lockAndReloadTheOrder($connection, (int)$order->getEntityId());
            $proceed($currentOrder, $customer);
            $connection->commit();
        } catch (Throwable $exception) {
            $connection->rollBack();
            throw $exception;
        }

        return $currentOrder;
    }

    private function lockAndReloadTheOrder(AdapterInterface $connection, int $orderId): OrderInterface
    {
        $connection->query(
            $connection->select()
                ->from($this->resourceConnection->getTableName('sales_order'), 'entity_id')
                ->where('entity_id = ?', $orderId)
                ->forUpdate(true)
        );

        return $this->orderRepositoryFactory->create()->get($orderId);
    }

    private function isMollieOrder(OrderInterface $order): bool
    {
        return str_starts_with((string)$order->getPayment()?->getMethod(), self::METHOD_PREFIX);
    }
}
