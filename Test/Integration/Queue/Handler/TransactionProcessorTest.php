<?php
/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Test\Integration\Queue\Handler;

use Exception;
use Magento\Framework\DB\Adapter\DeadlockException;
use Magento\Framework\DB\Adapter\LockWaitException;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Mollie\Api\Fake\MockResponse;
use Mollie\Api\Fake\SequenceMockResponse;
use Mollie\Api\Http\Requests\GetPaymentRequest;
use Mollie\Payment\Api\Data\TransactionToProcessInterface;
use Mollie\Payment\Model\Client\Payments\ProcessTransaction;
use Mollie\Payment\Model\Mollie;
use Mollie\Payment\Queue\Handler\TransactionProcessor;
use Mollie\Payment\Test\Fakes\Model\Client\Payments\ProcessTransactionFake;
use Mollie\Payment\Test\Integration\IntegrationTestCase;
use RuntimeException;

class TransactionProcessorTest extends IntegrationTestCase
{
    private const TRANSACTION_ID = 'tr_TestTransaction';
    private const MAX_ATTEMPTS = 3;
    private const DEADLOCK_MESSAGE = 'SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying ' .
        'to get lock; try restarting transaction';
    private const LOCK_WAIT_MESSAGE = 'SQLSTATE[HY000]: General error: 1205 Lock wait timeout exceeded; ' .
        'try restarting transaction';

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoDbIsolation disabled
     */
    public function testProcessesThePaymentWhenTheFirstAttemptHitsADeadlock(): void
    {
        $order = $this->prepareOrderWithPaidPayment();
        $processTransaction = $this->loadProcessTransactionFake();
        $processTransaction->failNextCallsWith(new DeadlockException(self::DEADLOCK_MESSAGE));

        $this->consumeTheWebhookLikeTheMagentoConsumer($order);

        $processedOrder = $this->loadOrder('100000001');
        $this->assertSame(Order::STATE_PROCESSING, $processedOrder->getState());
        $this->assertSame(1, $processedOrder->getInvoiceCollection()->count());
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoDbIsolation disabled
     */
    public function testProcessesThePaymentWhenTheFirstAttemptHitsALockWaitTimeout(): void
    {
        $order = $this->prepareOrderWithPaidPayment();
        $processTransaction = $this->loadProcessTransactionFake();
        $processTransaction->failNextCallsWith(new LockWaitException(self::LOCK_WAIT_MESSAGE));

        $this->consumeTheWebhookLikeTheMagentoConsumer($order);

        $this->assertSame(Order::STATE_PROCESSING, $this->loadOrder('100000001')->getState());
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoDbIsolation disabled
     */
    public function testGivesUpWhenTheDeadlockKeepsHappening(): void
    {
        $order = $this->prepareOrderWithPaidPayment();
        $processTransaction = $this->loadProcessTransactionFake();
        $processTransaction->failNextCallsWith(
            new DeadlockException(self::DEADLOCK_MESSAGE),
            new DeadlockException(self::DEADLOCK_MESSAGE),
            new DeadlockException(self::DEADLOCK_MESSAGE),
            new DeadlockException(self::DEADLOCK_MESSAGE),
        );

        $exception = $this->consumeTheWebhookLikeTheMagentoConsumer($order);

        $this->assertInstanceOf(DeadlockException::class, $exception);
        $this->assertSame(self::MAX_ATTEMPTS, $processTransaction->getTimesCalled());
        $this->assertSame(Order::STATE_PENDING_PAYMENT, $this->loadOrder('100000001')->getState());
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoDbIsolation disabled
     */
    public function testDoesNotRetryFailuresThatAreNotCausedByADatabaseLock(): void
    {
        $order = $this->prepareOrderWithPaidPayment();
        $processTransaction = $this->loadProcessTransactionFake();
        $processTransaction->failNextCallsWith(new RuntimeException('Something else went wrong'));

        $exception = $this->consumeTheWebhookLikeTheMagentoConsumer($order);

        $this->assertInstanceOf(RuntimeException::class, $exception);
        $this->assertSame(1, $processTransaction->getTimesCalled());
    }

    private function prepareOrderWithPaidPayment(): OrderInterface
    {
        $order = $this->loadOrder('100000001');
        $order->setMollieTransactionId(self::TRANSACTION_ID);
        $order->setBaseCurrencyCode('EUR');
        $order->setOrderCurrencyCode('EUR');
        $order->setState(Order::STATE_PENDING_PAYMENT);
        $order->setStatus(Order::STATE_PENDING_PAYMENT);
        $this->objectManager->get(OrderRepositoryInterface::class)->save($order);

        $this->loadFakeMollieApiClient()->fake([
            GetPaymentRequest::class => new SequenceMockResponse(
                ...array_fill(0, self::MAX_ATTEMPTS, $this->paidPaymentFor($order)),
            ),
        ]);

        return $order;
    }

    private function paidPaymentFor(OrderInterface $order): MockResponse
    {
        return MockResponse::ok(json_encode([
            'resource' => 'payment',
            'id' => self::TRANSACTION_ID,
            'status' => 'paid',
            'method' => 'ideal',
            'amount' => [
                'value' => number_format((float)$order->getBaseGrandTotal(), 2, '.', ''),
                'currency' => 'EUR',
            ],
        ]));
    }

    private function loadProcessTransactionFake(): ProcessTransactionFake
    {
        $processTransaction = $this->objectManager->create(ProcessTransactionFake::class);
        $this->objectManager->addSharedInstance($processTransaction, ProcessTransaction::class);

        return $processTransaction;
    }

    /**
     * The Magento consumer catches every exception a handler throws and rejects the message without putting it
     * back on the queue. So whatever the handler has not done by then, never gets done.
     */
    private function consumeTheWebhookLikeTheMagentoConsumer(OrderInterface $order): ?Exception
    {
        /** @var TransactionToProcessInterface $message */
        $message = $this->objectManager->create(TransactionToProcessInterface::class);
        $message->setOrderId((int)$order->getEntityId());
        $message->setTransactionId(self::TRANSACTION_ID);
        $message->setType('webhook');

        /** @var TransactionProcessor $handler */
        $handler = $this->objectManager->create(TransactionProcessor::class, [
            'mollieModel' => $this->objectManager->create(Mollie::class),
        ]);

        try {
            $handler->execute($message);
        } catch (Exception $exception) {
            return $exception;
        }

        return null;
    }
}
