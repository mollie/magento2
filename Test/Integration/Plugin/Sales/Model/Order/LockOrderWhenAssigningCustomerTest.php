<?php
/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Test\Integration\Plugin\Sales\Model\Order;

use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\ResourceConnection\ConnectionFactory;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Adapter\LockWaitException;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Api\OrderRepositoryInterfaceFactory;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\CustomerAssignment;
use Mollie\Payment\Plugin\Sales\Model\Order\LockOrderWhenAssigningCustomer;
use Mollie\Payment\Test\Integration\IntegrationTestCase;
use Throwable;

class LockOrderWhenAssigningCustomerTest extends IntegrationTestCase
{
    private const PAID_AMOUNT = 100.0;
    private const LOCK_WAIT_TIMEOUT_SECONDS = 1;

    private ?AdapterInterface $otherConnection = null;

    private ?int $originalLockWaitTimeout = null;

    protected function tearDownWithoutVoid()
    {
        $this->otherConnection?->rollBack();
        $this->otherConnection?->closeConnection();
        $this->otherConnection = null;

        $this->restoreTheLockWaitTimeout();
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoDataFixture Magento/Customer/_files/customer.php
     * @return void
     */
    public function testKeepsThePaidOrderWhenItWasProcessedAfterTheOrderWasLoaded(): void
    {
        $outdatedOrder = $this->loadPendingGuestOrder('mollie_methods_creditcard');
        $this->processThePaymentInAnotherProcess($outdatedOrder);

        $this->objectManager->create(CustomerAssignment::class)->execute($outdatedOrder, $this->loadCustomer());

        $row = $this->fetchOrderRow($outdatedOrder);
        $this->assertSame(Order::STATE_PROCESSING, $row['state']);
        $this->assertSame(Order::STATE_PROCESSING, $row['status']);
        $this->assertEquals(self::PAID_AMOUNT, $row['total_paid']);
        $this->assertEquals(self::PAID_AMOUNT, $row['base_total_paid']);
        $this->assertEquals(self::PAID_AMOUNT, $row['total_invoiced']);
        $this->assertEquals(self::PAID_AMOUNT, $row['base_total_invoiced']);
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoDataFixture Magento/Customer/_files/customer.php
     * @return void
     */
    public function testAssignsTheCustomerToTheOrder(): void
    {
        $outdatedOrder = $this->loadPendingGuestOrder('mollie_methods_creditcard');
        $this->processThePaymentInAnotherProcess($outdatedOrder);
        $customer = $this->loadCustomer();

        $this->objectManager->create(CustomerAssignment::class)->execute($outdatedOrder, $customer);

        $row = $this->fetchOrderRow($outdatedOrder);
        $this->assertEquals($customer->getId(), $row['customer_id']);
        $this->assertEquals(0, $row['customer_is_guest']);
        $this->assertSame($customer->getEmail(), $row['customer_email']);
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoDataFixture Magento/Customer/_files/customer.php
     * @return void
     */
    public function testUpdatesTheOrderThatWasPassedIn(): void
    {
        $outdatedOrder = $this->loadPendingGuestOrder('mollie_methods_creditcard');
        $this->processThePaymentInAnotherProcess($outdatedOrder);
        $customer = $this->loadCustomer();

        $this->objectManager->create(CustomerAssignment::class)->execute($outdatedOrder, $customer);

        $this->assertSame(Order::STATE_PROCESSING, $outdatedOrder->getState());
        $this->assertEquals(self::PAID_AMOUNT, $outdatedOrder->getTotalPaid());
        $this->assertEquals($customer->getId(), $outdatedOrder->getCustomerId());
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoDataFixture Magento/Customer/_files/customer.php
     * @return void
     */
    public function testLeavesTheTransactionLevelUntouched(): void
    {
        $order = $this->loadPendingGuestOrder('mollie_methods_creditcard');
        $connection = $this->objectManager->get(ResourceConnection::class)->getConnection('sales');
        $transactionLevelBefore = $connection->getTransactionLevel();

        $this->objectManager->create(CustomerAssignment::class)->execute($order, $this->loadCustomer());

        $this->assertSame($transactionLevelBefore, $connection->getTransactionLevel());
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoDataFixture Magento/Customer/_files/customer.php
     * @return void
     */
    public function testLeavesOrdersOfOtherPaymentMethodsToMagento(): void
    {
        $outdatedOrder = $this->loadPendingGuestOrder('checkmo');
        $this->processThePaymentInAnotherProcess($outdatedOrder);
        $customer = $this->loadCustomer();

        $this->objectManager->create(CustomerAssignment::class)->execute($outdatedOrder, $customer);

        $row = $this->fetchOrderRow($outdatedOrder);
        $this->assertEquals($customer->getId(), $row['customer_id']);
        $this->assertSame(Order::STATE_PENDING_PAYMENT, $row['state']);
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoDataFixture Magento/Customer/_files/customer.php
     * @magentoDbIsolation disabled
     * @return void
     */
    public function testWaitsForAnotherTransactionThatIsProcessingThePayment(): void
    {
        $order = $this->loadPendingGuestOrder('mollie_methods_creditcard');
        $customer = $this->loadCustomer();
        $transactionLevelBefore = $this->getSalesConnection()->getTransactionLevel();
        $this->startAnotherTransactionThatProcessesThePayment($order);
        $this->limitTheLockWaitTimeout(self::LOCK_WAIT_TIMEOUT_SECONDS);

        $exception = $this->captureException(function () use ($order, $customer): void {
            $this->objectManager->create(CustomerAssignment::class)->execute($order, $customer);
        });

        $this->assertInstanceOf(LockWaitException::class, $exception);
        $this->assertSame($transactionLevelBefore, $this->getSalesConnection()->getTransactionLevel());
        $this->assertNull($this->fetchOrderRow($order)['customer_id']);
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoDataFixture Magento/Customer/_files/customer.php
     * @magentoDbIsolation disabled
     * @return void
     */
    public function testLocksTheOrderBeforeReloadingIt(): void
    {
        $order = $this->loadPendingGuestOrder('mollie_methods_creditcard');
        $customer = $this->loadCustomer();
        $orderRepositoryFactory = $this->createCountingOrderRepositoryFactory();
        $instance = $this->objectManager->create(
            LockOrderWhenAssigningCustomer::class,
            ['orderRepositoryFactory' => $orderRepositoryFactory]
        );
        $this->startAnotherTransactionThatProcessesThePayment($order);
        $this->limitTheLockWaitTimeout(self::LOCK_WAIT_TIMEOUT_SECONDS);

        $exception = $this->captureException(function () use ($instance, $order, $customer): void {
            $instance->aroundExecute(
                $this->objectManager->get(CustomerAssignment::class),
                function (): void {
                    $this->fail('The customer should not be assigned while another transaction holds the order row');
                },
                $order,
                $customer
            );
        });

        $this->assertInstanceOf(LockWaitException::class, $exception);
        $this->assertSame(0, $orderRepositoryFactory->createdRepositories);
    }

    private function createCountingOrderRepositoryFactory(): OrderRepositoryInterfaceFactory
    {
        return new class ($this->objectManager) extends OrderRepositoryInterfaceFactory {
            public int $createdRepositories = 0;

            public function create(array $data = [])
            {
                $this->createdRepositories++;

                return parent::create($data);
            }
        };
    }

    private function captureException(callable $callable): ?Throwable
    {
        try {
            $callable();
        } catch (Throwable $exception) {
            return $exception;
        }

        return null;
    }

    private function startAnotherTransactionThatProcessesThePayment(OrderInterface $order): void
    {
        $connectionConfig = $this->objectManager->get(DeploymentConfig::class)->get('db/connection/default');

        $this->otherConnection = $this->objectManager->get(ConnectionFactory::class)->create($connectionConfig);
        $this->otherConnection->beginTransaction();
        $this->otherConnection->update(
            $this->objectManager->get(ResourceConnection::class)->getTableName('sales_order'),
            ['state' => Order::STATE_PROCESSING, 'status' => Order::STATE_PROCESSING],
            ['entity_id = ?' => (int)$order->getEntityId()]
        );
    }

    private function limitTheLockWaitTimeout(int $seconds): void
    {
        $this->originalLockWaitTimeout = (int)$this->getSalesConnection()->fetchOne(
            'SELECT @@SESSION.innodb_lock_wait_timeout'
        );

        $this->getSalesConnection()->query('SET SESSION innodb_lock_wait_timeout = ' . $seconds);
    }

    private function restoreTheLockWaitTimeout(): void
    {
        if ($this->originalLockWaitTimeout === null) {
            return;
        }

        $this->getSalesConnection()->query(
            'SET SESSION innodb_lock_wait_timeout = ' . $this->originalLockWaitTimeout
        );
        $this->originalLockWaitTimeout = null;
    }

    private function getSalesConnection(): AdapterInterface
    {
        return $this->objectManager->get(ResourceConnection::class)->getConnection('sales');
    }

    private function loadPendingGuestOrder(string $paymentMethod): OrderInterface
    {
        $order = $this->loadOrderById('100000001');
        $order->setState(Order::STATE_PENDING_PAYMENT);
        $order->setStatus(Order::STATE_PENDING_PAYMENT);
        $order->setCustomerId(null);
        $order->setCustomerIsGuest(true);
        $order->getPayment()->setMethod($paymentMethod);

        $repository = $this->objectManager->get(OrderRepositoryInterface::class);
        $repository->save($order);

        return $repository->get($order->getEntityId());
    }

    private function processThePaymentInAnotherProcess(OrderInterface $order): void
    {
        $resource = $this->objectManager->get(ResourceConnection::class);
        $resource->getConnection('sales')->update(
            $resource->getTableName('sales_order'),
            [
                'state' => Order::STATE_PROCESSING,
                'status' => Order::STATE_PROCESSING,
                'total_paid' => self::PAID_AMOUNT,
                'base_total_paid' => self::PAID_AMOUNT,
                'total_invoiced' => self::PAID_AMOUNT,
                'base_total_invoiced' => self::PAID_AMOUNT,
            ],
            ['entity_id = ?' => (int)$order->getEntityId()]
        );
    }

    private function fetchOrderRow(OrderInterface $order): array
    {
        $resource = $this->objectManager->get(ResourceConnection::class);
        $connection = $resource->getConnection('sales');

        return $connection->fetchRow(
            $connection->select()
                ->from($resource->getTableName('sales_order'))
                ->where('entity_id = ?', (int)$order->getEntityId())
        );
    }

    private function loadCustomer(): CustomerInterface
    {
        return $this->objectManager->get(CustomerRepositoryInterface::class)->get('customer@example.com');
    }
}
