<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Test\Integration\Controller\Checkout;

use Magento\Checkout\Model\Session;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\TestFramework\Request;
use Mollie\Payment\Api\Data\TransactionToOrderInterface;
use Mollie\Payment\Api\TransactionToOrderRepositoryInterface;
use Mollie\Payment\Model\Methods\Ideal;
use Mollie\Payment\Service\Mollie\GetMollieStatusResult;
use Mollie\Payment\Service\Mollie\Order\RedirectUrl;
use Mollie\Payment\Service\Mollie\ProcessTransaction;
use Mollie\Payment\Service\Mollie\ValidateProcessRequest;
use Mollie\Payment\Service\OrderEvent\OrderEvent;
use Mollie\Payment\Service\OrderEvent\OrderEventStorage;
use Mollie\Payment\Test\Fakes\Service\Mollie\FakeValidateProcessRequest;
use Mollie\Payment\Test\Fakes\Service\Mollie\Order\RedirectUrlFake;
use Mollie\Payment\Test\Fakes\Service\Mollie\ProcessTransactionFake;
use Mollie\Payment\Test\Integration\ControllerTestCase;
use Mollie\Payment\Test\Integration\Service\OrderEvent\ClearsRecordedOrderEvents;

class OrderEventsTest extends ControllerTestCase
{
    use ClearsRecordedOrderEvents;

    private const TRANSACTION_ID = 'tr_orderEvents';

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoConfigFixture current_store payment/mollie_general/record_payment_flow 1
     */
    public function testRecordsThatTheCustomerWasRedirectedToMollie(): void
    {
        $order = $this->givenAMollieOrderAwaitingPayment();
        $this->_objectManager->get(Session::class)->setLastRealOrderId($order->getIncrementId());
        $redirectUrl = $this->_objectManager->create(RedirectUrlFake::class);
        $redirectUrl->givenTheRedirectUrlIs('https://www.mollie.com/checkout/test-redirect');
        $this->_objectManager->addSharedInstance($redirectUrl, RedirectUrl::class);

        $this->dispatch('mollie/checkout/redirect');

        $event = $this->onlyEventOf($order);
        $this->assertSame('customer_redirected', $event->type);
        $this->assertSame(self::TRANSACTION_ID, $event->context['transaction_id']);
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoConfigFixture current_store payment/mollie_general/record_payment_flow 1
     */
    public function testRecordsThatTheCustomerReturnedToTheShop(): void
    {
        $order = $this->givenAMollieOrderAwaitingPayment();
        $this->givenProcessingTheTransactionReturns('paid');
        $validateProcessRequest = $this->_objectManager->create(FakeValidateProcessRequest::class);
        $validateProcessRequest->setResponse([(string) $order->getEntityId() => 'payment-token']);
        $this->_objectManager->addSharedInstance($validateProcessRequest, ValidateProcessRequest::class);

        $this->dispatch('mollie/checkout/process?order_id=' . $order->getEntityId() . '&payment_token=payment-token');

        $event = $this->onlyEventOf($order);
        $this->assertSame('customer_returned', $event->type);
        $this->assertSame(self::TRANSACTION_ID, $event->context['transaction_id']);
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoConfigFixture current_store payment/mollie_general/record_payment_flow 1
     */
    public function testRecordsThatAWebhookWasReceived(): void
    {
        $order = $this->givenAMollieOrderAwaitingPayment();
        $this->givenProcessingTheTransactionReturns('paid');
        /** @var TransactionToOrderInterface $transactionToOrder */
        $transactionToOrder = $this->_objectManager->create(TransactionToOrderInterface::class);
        $transactionToOrder->setOrderId((int) $order->getEntityId());
        $transactionToOrder->setTransactionId(self::TRANSACTION_ID);
        $this->_objectManager->get(TransactionToOrderRepositoryInterface::class)->save($transactionToOrder);

        $this->getRequest()->setMethod(Request::METHOD_POST);
        $this->getRequest()->setParams(['id' => self::TRANSACTION_ID]);
        $this->dispatch('mollie/checkout/webhook');

        $event = $this->onlyEventOf($order);
        $this->assertSame('webhook_received', $event->type);
        $this->assertSame(
            ['transaction_id' => self::TRANSACTION_ID, 'is_order_locked' => false],
            $event->context,
        );
    }

    private function givenAMollieOrderAwaitingPayment(): Order
    {
        $order = $this->_objectManager->create(Order::class)->loadByIncrementId('100000001');
        $order->getPayment()->setMethod(Ideal::CODE);
        $order->setState(Order::STATE_PENDING_PAYMENT);
        $order->setMollieTransactionId(self::TRANSACTION_ID);
        $this->_objectManager->get(OrderRepositoryInterface::class)->save($order);

        return $order;
    }

    private function givenProcessingTheTransactionReturns(string $status): void
    {
        $processTransaction = $this->_objectManager->create(ProcessTransactionFake::class);
        $processTransaction->setResponse($this->_objectManager->create(
            GetMollieStatusResult::class,
            ['status' => $status, 'method' => 'ideal'],
        ));

        $this->_objectManager->addSharedInstance($processTransaction, ProcessTransaction::class);
    }

    private function onlyEventOf(Order $order): OrderEvent
    {
        $events = $this->_objectManager->get(OrderEventStorage::class)->forOrder((int) $order->getEntityId());
        $this->assertCount(1, $events);

        return $events[0];
    }
}
