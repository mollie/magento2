<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Test\Integration\Service\OrderEvent;

use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Mollie\Api\Fake\MockResponse;
use Mollie\Api\Http\Requests\GetPaymentRequest;
use Mollie\Api\Types\PaymentStatus;
use Mollie\Payment\Exceptions\OrderHasNoMollieTransaction;
use Mollie\Payment\Service\OrderEvent\CheckMollieStatus;
use Mollie\Payment\Test\Integration\IntegrationTestCase;

class CheckMollieStatusTest extends IntegrationTestCase
{
    private const TRANSACTION_ID = 'tr_checked';

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testTellsWhatToDoWhenMollieIsPaidButTheOrderIsStillPending(): void
    {
        $order = $this->givenAMollieOrder(Order::STATE_PENDING_PAYMENT);
        $this->givenMollieReportsTheStatus(PaymentStatus::PAID);

        $result = $this->objectManager->create(CheckMollieStatus::class)->execute($order);

        $this->assertFalse($result->comparison->isConsistent);
        $this->assertSame('paid', $result->mollieStatus);
        $this->assertStringContainsString('Use Fetch Status', (string) $result->comparison->message);
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testReturnsReadableDetailsForTheAdmin(): void
    {
        $order = $this->givenAMollieOrder(Order::STATE_PROCESSING);
        $this->givenMollieReportsTheStatus(PaymentStatus::PAID);

        $result = $this->objectManager->create(CheckMollieStatus::class)->execute($order)->toArray();

        $this->assertTrue($result['is_consistent']);
        $this->assertSame('notice', $result['severity']);
        $this->assertStringContainsString('no paid invoice for the full amount yet', $result['message']);
        $this->assertSame(
            ['Status at Mollie', 'Amount at Mollie', 'Order status in Magento', 'Invoices'],
            array_column($result['details'], 'label'),
        );
        $this->assertSame('paid', $result['details'][0]['value']);
        $this->assertSame('€100.00', $result['details'][1]['value']);
        $this->assertSame((string) $order->getStatusLabel(), $result['details'][2]['value']);
        $this->assertMatchesRegularExpression('/^Checked at .*\d{1,2}:\d{2}:\d{2}/', $result['checked_at']);
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testOnlyReadsThePaymentAndLeavesTheOrderUntouched(): void
    {
        $order = $this->givenAMollieOrder(Order::STATE_PENDING_PAYMENT);
        $before = $this->storedOrder($order);
        $client = $this->givenMollieReportsTheStatus(PaymentStatus::PAID);

        $this->objectManager->create(CheckMollieStatus::class)->execute($order);

        $client->assertSentCount(1);
        $client->assertSent(GetPaymentRequest::class);
        $after = $this->storedOrder($order);
        $this->assertSame($before->getData(), $after->getData());
        $this->assertSame($before->getPayment()->getData(), $after->getPayment()->getData());
        $this->assertSame(0, $after->getInvoiceCollection()->getSize());
        $this->assertSame(
            $before->getStatusHistoryCollection()->getSize(),
            $after->getStatusHistoryCollection()->getSize(),
        );
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testRefusesAnOrderWithoutAMollieTransaction(): void
    {
        $order = $this->loadOrder('100000001');

        $this->expectException(OrderHasNoMollieTransaction::class);

        $this->objectManager->create(CheckMollieStatus::class)->execute($order);
    }

    private function givenAMollieOrder(string $state): Order
    {
        /** @var Order $order */
        $order = $this->loadOrder('100000001');
        $order->setState($state);
        $order->setStatus($state);
        $order->setMollieTransactionId(self::TRANSACTION_ID);
        $order->getPayment()->setMethod('mollie_methods_ideal');
        $this->objectManager->get(OrderRepositoryInterface::class)->save($order);

        return $order;
    }

    private function givenMollieReportsTheStatus(string $status): \Mollie\Api\MollieApiClient
    {
        $fake = $this->loadFakeMollieApiClient();
        $fake->fake([
            GetPaymentRequest::class => MockResponse::ok([
                'resource' => 'payment',
                'id' => self::TRANSACTION_ID,
                'status' => $status,
                'amount' => ['value' => '100.00', 'currency' => 'EUR'],
            ]),
        ], true);

        return $fake->loadByStore();
    }

    private function storedOrder(Order $order): Order
    {
        return $this->objectManager->create(Order::class)->load($order->getEntityId());
    }
}
