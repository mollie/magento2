<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Test\Integration\Service\OrderEvent;

use Magento\Framework\MessageQueue\PublisherInterface;
use Magento\Quote\Model\Quote;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Mollie\Api\Exceptions\ApiException;
use Mollie\Api\Fake\MockResponse;
use Mollie\Api\Http\Requests\CreatePaymentRequest;
use Mollie\Api\Http\Requests\GetPaymentRequest;
use Mollie\Payment\Api\Data\TransactionToProcessInterface;
use Mollie\Payment\Model\Client\Payments\ProcessTransaction;
use Mollie\Payment\Queue\Publisher\PublishTransactionToProcess;
use Mollie\Payment\Service\Mollie\StartTransaction;
use Mollie\Payment\Service\OrderEvent\OrderEvent;
use Mollie\Payment\Service\OrderEvent\OrderEventStorage;
use Mollie\Payment\Test\Fakes\Framework\MessageQueue\PublisherFake;
use Mollie\Payment\Test\Integration\IntegrationTestCase;

class PaymentFlowEventsTest extends IntegrationTestCase
{
    use ClearsRecordedOrderEvents;

    private const FIXTURE_QUOTE = 'test01';
    private const FIXTURE_ORDER = '100000001';

    protected function setUp(): void
    {
        parent::setUp();

        $this->loadFakeOrderLockService();
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/quote.php
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoConfigFixture current_store payment/mollie_general/record_payment_flow 1
     */
    public function testRecordsTheTransactionThatWasStartedAtMollie(): void
    {
        $order = $this->givenAMollieOrder();
        $this->loadFakeMollieApiClient()->fake([
            CreatePaymentRequest::class => MockResponse::created('payment', 'tr_started'),
        ]);

        $this->objectManager->create(StartTransaction::class)->execute($order);

        $event = $this->eventOfType($order, 'transaction_started');
        $this->assertSame('tr_started', $event->context['transaction_id']);
        $this->assertSame('open', $event->context['mollie_status']);
        $this->assertSame('ideal', $event->context['method']);
        $this->assertArrayHasKey('amount', $event->context);
        $this->assertArrayHasKey('currency', $event->context);
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/quote.php
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoConfigFixture current_store payment/mollie_general/record_payment_flow 1
     */
    public function testRecordsThatStartingTheTransactionFailed(): void
    {
        $order = $this->givenAMollieOrder();
        $this->loadFakeMollieApiClient()->fake([
            CreatePaymentRequest::class => MockResponse::unprocessableEntity('The amount is too high', 'amount'),
        ]);

        try {
            $this->objectManager->create(StartTransaction::class)->execute($order);
            $this->fail('Expected starting the transaction to fail.');
        } catch (ApiException) {
            $event = $this->eventOfType($order, 'transaction_start_failed');
        }

        $this->assertSame('rejected', $event->context['cause']);
        $this->assertSame(422, $event->context['mollie_error_status']);
        $this->assertSame('The amount is too high', $event->context['mollie_error_detail']);
        $this->assertStringContainsString('Exception', $event->context['exception']);
        $this->assertStringNotContainsString('Request body', json_encode($event->context));
        $this->assertStringNotContainsString('@', json_encode($event->context));
        $this->assertNotNull($event->runId);
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/quote.php
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testRecordsThatTheApiKeyWasRejectedBeforeAPaymentCouldBeCreated(): void
    {
        $order = $this->givenAMollieOrder();
        $this->loadFakeMollieApiClient()->fake([
            CreatePaymentRequest::class => MockResponse::error(401, 'Unauthorized Request', 'Missing authentication'),
        ]);

        try {
            $this->objectManager->create(StartTransaction::class)->execute($order);
            $this->fail('Expected starting the transaction to fail.');
        } catch (ApiException) {
            $event = $this->eventOfType($order, 'transaction_start_failed');
        }

        $this->assertSame('invalid_api_key', $event->context['cause']);
        $this->assertSame('ideal', $event->context['method']);
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoConfigFixture current_store payment/mollie_general/record_payment_flow 1
     */
    public function testRecordsTheStartAndTheResultOfProcessingATransaction(): void
    {
        $order = $this->givenAMollieOrder();
        $order->setMollieTransactionId('tr_processed');
        $this->loadFakeMollieApiClient()->fake([
            GetPaymentRequest::class => MockResponse::ok('payment', 'tr_processed'),
        ]);

        $this->objectManager->create(ProcessTransaction::class)->execute($order, 'webhook');

        $this->assertSame(['processing_started', 'processing_finished'], $this->types($order));
        $this->assertSame('tr_processed', $this->eventOfType($order, 'processing_started')->context['transaction_id']);
        $this->assertSame('open', $this->eventOfType($order, 'processing_finished')->context['mollie_status']);
        $this->assertSame('webhook', $this->eventOfType($order, 'processing_finished')->context['type']);
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoConfigFixture current_store payment/mollie_general/record_payment_flow 1
     */
    public function testRecordsThatProcessingATransactionFailed(): void
    {
        $order = $this->givenAMollieOrder();
        $order->setMollieTransactionId('tr_missing');
        $this->loadFakeMollieApiClient()->fake([GetPaymentRequest::class => MockResponse::notFound()]);

        try {
            $this->objectManager->create(ProcessTransaction::class)->execute($order, 'webhook');
            $this->fail('Expected processing the transaction to fail.');
        } catch (ApiException $exception) {
            $event = $this->eventOfType($order, 'processing_failed');
        }

        $this->assertSame(['processing_started', 'processing_failed'], $this->types($order));
        $this->assertSame($exception::class, $event->context['exception']);
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoConfigFixture current_store payment/mollie_general/record_payment_flow 1
     */
    public function testRecordsThatTheTransactionWasPublishedToTheQueue(): void
    {
        $order = $this->givenAMollieOrder();
        $publisher = $this->objectManager->create(PublisherFake::class);
        $this->objectManager->addSharedInstance($publisher, PublisherInterface::class);
        /** @var TransactionToProcessInterface $transaction */
        $transaction = $this->objectManager->create(TransactionToProcessInterface::class);
        $transaction->setOrderId((int) $order->getEntityId());
        $transaction->setTransactionId('tr_queued');
        $transaction->setType('webhook');

        $this->objectManager->create(PublishTransactionToProcess::class, ['publisher' => $publisher])
            ->publish($transaction);

        $this->assertSame([PublishTransactionToProcess::TOPIC_NAME], $publisher->getPublishedTopics());
        $this->assertSame(
            ['transaction_id' => 'tr_queued', 'type' => 'webhook'],
            $this->eventOfType($order, 'queue_published')->context,
        );
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoConfigFixture current_store payment/mollie_general/record_payment_flow 1
     */
    public function testRecordsThatAMollieOrderWasCanceled(): void
    {
        $order = $this->givenAMollieOrder();

        $order->cancel();

        $this->assertSame(['order_canceled'], $this->types($order));
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoConfigFixture current_store payment/mollie_general/record_payment_flow 1
     */
    public function testDoesNotRecordTheCancelationOfAnOrderPaidWithAnotherMethod(): void
    {
        $order = $this->loadOrder(self::FIXTURE_ORDER);

        $order->cancel();

        $this->assertSame([], $this->types($order));
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     * @magentoConfigFixture current_store payment/mollie_general/record_payment_flow 1
     */
    public function testRecordsThatAnInvoiceOfAMollieOrderWasPaid(): void
    {
        $order = $this->givenAMollieOrder();
        /** @var Order\Invoice $invoice */
        $invoice = $order->getInvoiceCollection()->getFirstItem();
        $invoice->setOrder($order);
        $invoice->setState(Order\Invoice::STATE_OPEN);

        $invoice->pay();

        $event = $this->eventOfType($order, 'invoice_paid');
        $this->assertSame(number_format((float) $invoice->getGrandTotal(), 2, '.', ''), $event->context['amount']);
    }

    private function givenAMollieOrder(): OrderInterface
    {
        $order = $this->loadOrder(self::FIXTURE_ORDER);
        $order->setQuoteId((int) $this->objectManager->create(Quote::class)
            ->load(self::FIXTURE_QUOTE, 'reserved_order_id')
            ->getId());
        $order->getPayment()->setMethod('mollie_methods_ideal');
        $this->objectManager->get(OrderRepositoryInterface::class)->save($order);

        return $order;
    }

    private function eventOfType(OrderInterface $order, string $type): OrderEvent
    {
        $events = array_values(array_filter(
            $this->events($order),
            fn (OrderEvent $event): bool => $event->type === $type,
        ));
        $this->assertCount(1, $events, 'Expected exactly one "' . $type . '" event.');

        return $events[0];
    }

    /**
     * @return string[]
     */
    private function types(OrderInterface $order): array
    {
        return array_map(fn (OrderEvent $event): string => $event->type, $this->events($order));
    }

    /**
     * @return OrderEvent[]
     */
    private function events(OrderInterface $order): array
    {
        return $this->objectManager->get(OrderEventStorage::class)->forOrder((int) $order->getEntityId());
    }
}
