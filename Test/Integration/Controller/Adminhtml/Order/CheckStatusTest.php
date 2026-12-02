<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Test\Integration\Controller\Adminhtml\Order;

use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Mollie\Api\Fake\MockResponse;
use Mollie\Api\Http\Requests\GetPaymentRequest;
use Mollie\Payment\Service\Mollie\MollieApiClient;
use Mollie\Payment\Test\Fakes\Service\Mollie\FakeMollieApiClient;
use Mollie\Payment\Test\Integration\BackendControllerTestCase;

class CheckStatusTest extends BackendControllerTestCase
{
    private const ENDPOINT = 'backend/mollie/order/checkStatus';

    /**
     * @var string
     */
    protected $resource = 'Mollie_Payment::order_diagnostics';

    /**
     * @var string
     */
    protected $uri = self::ENDPOINT;

    /**
     * @var string
     */
    protected $httpMethod = 'POST';

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testReturnsTheComparisonWithMollieAsJson(): void
    {
        $order = $this->givenAPendingMollieOrder();
        $this->givenMollieReportsThePaymentAsPaid();

        $this->dispatchFor((int) $order->getEntityId());

        $json = json_decode($this->getResponse()->getContent(), true);
        $this->assertSame(200, $this->getResponse()->getHttpResponseCode());
        $this->assertSame('paid', $json['mollie_status']);
        $this->assertFalse($json['is_consistent']);
        $this->assertSame('warning', $json['severity']);
        $this->assertStringContainsString('Use Fetch Status', $json['message']);
        $this->assertSame('Pending Payment', $json['details'][2]['value']);
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testRefusesAnOrderThatIsNotPaidWithMollie(): void
    {
        $order = $this->_objectManager->create(Order::class)->loadByIncrementId('100000001');

        $this->dispatchFor((int) $order->getEntityId());

        $json = json_decode($this->getResponse()->getContent(), true);
        $this->assertSame(422, $this->getResponse()->getHttpResponseCode());
        $this->assertSame('This order has no Mollie payment to check.', $json['message']);
    }

    public function testReportsAnOrderThatDoesNotExistAsNotFound(): void
    {
        $this->dispatchFor(987654321);

        $json = json_decode($this->getResponse()->getContent(), true);
        $this->assertSame(404, $this->getResponse()->getHttpResponseCode());
        $this->assertSame('This order could not be found.', $json['message']);
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testExplainsAFailureAtMollieWithoutLeakingInternals(): void
    {
        $order = $this->givenAPendingMollieOrder();
        $this->givenMollieRespondsWith(MockResponse::error(401, 'Unauthorized Request', 'Missing authentication'));

        $this->dispatchFor((int) $order->getEntityId());

        $json = json_decode($this->getResponse()->getContent(), true);
        $this->assertSame(502, $this->getResponse()->getHttpResponseCode());
        $this->assertStringStartsWith('The status could not be fetched from Mollie: ', $json['message']);
        $this->assertStringContainsString('Check that the API key for this store is valid', $json['message']);
        $this->assertStringNotContainsString('.php', $json['message']);
        $this->assertStringNotContainsString('Exception', $json['message']);
    }

    private function dispatchFor(int $orderId): void
    {
        $this->getRequest()->setMethod('POST');
        $this->getRequest()->setParams(['order_id' => $orderId]);
        $this->dispatch(self::ENDPOINT);
    }

    private function givenAPendingMollieOrder(): Order
    {
        $order = $this->_objectManager->create(Order::class)->loadByIncrementId('100000001');
        $order->setState(Order::STATE_PENDING_PAYMENT);
        $order->setStatus(Order::STATE_PENDING_PAYMENT);
        $order->setMollieTransactionId('tr_checked');
        $order->getPayment()->setMethod('mollie_methods_ideal');
        $this->_objectManager->get(OrderRepositoryInterface::class)->save($order);

        return $order;
    }

    private function givenMollieReportsThePaymentAsPaid(): void
    {
        $this->givenMollieRespondsWith(MockResponse::ok([
            'resource' => 'payment',
            'id' => 'tr_checked',
            'status' => 'paid',
            'amount' => ['value' => '100.00', 'currency' => 'EUR'],
        ]));
    }

    private function givenMollieRespondsWith(MockResponse $response): void
    {
        $fake = $this->_objectManager->create(FakeMollieApiClient::class);
        $fake->fake([GetPaymentRequest::class => $response]);
        $this->_objectManager->addSharedInstance($fake, MollieApiClient::class);
    }
}
