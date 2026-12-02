<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Test\Integration\Controller\Adminhtml\Order;

use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Mollie\Payment\Service\OrderEvent\OrderEventStorage;
use Mollie\Payment\Test\Integration\BackendControllerTestCase;
use Mollie\Payment\Test\Integration\Service\OrderEvent\ClearsRecordedOrderEvents;

class DiagnosticsTest extends BackendControllerTestCase
{
    use ClearsRecordedOrderEvents;

    private const ENDPOINT = 'backend/mollie/order/diagnostics';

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
    public function testReturnsTheContentOfTheTabWhenItIsOpened(): void
    {
        $order = $this->givenAnOrderPaidWith('mollie_methods_ideal');
        $this->_objectManager->get(OrderEventStorage::class)->record([
            'order_id' => (int) $order->getEntityId(),
            'type' => 'webhook_received',
            'created_at' => '2026-11-30 10:00:00',
        ]);

        $this->dispatchFor((int) $order->getEntityId());

        $html = $this->getResponse()->getBody();
        $this->assertSame(200, $this->getResponse()->getHttpResponseCode());
        $this->assertStringContainsString('data-role="mollie-order-diagnostics"', $html);
        $this->assertStringContainsString('data-role="mollie-verdict"', $html);
        $this->assertStringContainsString('data-event-type="webhook_received"', $html);
        $this->assertStringContainsString('Mollie_Payment/js/order/diagnostics', $html);
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoConfigFixture current_store payment/mollie_general/record_payment_flow 0
     */
    public function testStillShowsTheVerdictAndTheLiveCheckWhileRecordingIsOff(): void
    {
        $order = $this->givenAnOrderPaidWith('mollie_methods_ideal');

        $this->dispatchFor((int) $order->getEntityId());

        $html = $this->getResponse()->getBody();
        $this->assertStringContainsString('data-role="mollie-verdict"', $html);
        $this->assertStringContainsString('data-role="mollie-check-status"', $html);
        $this->assertStringContainsString('Recording is off', $html);
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testPointsToTheDebugInformationDownloadForSharingWithSupport(): void
    {
        $order = $this->givenAnOrderPaidWith('mollie_methods_ideal');
        $this->_objectManager->get(OrderEventStorage::class)->record([
            'order_id' => (int) $order->getEntityId(),
            'type' => 'webhook_received',
            'created_at' => '2026-11-30 10:00:00',
        ]);

        $this->dispatchFor((int) $order->getEntityId());

        $html = $this->getResponse()->getBody();
        $this->assertStringContainsString('data-role="mollie-support-hint"', $html);
        $this->assertStringContainsString('data-role="mollie-technical-support-hint"', $html);
        $this->assertMatchesRegularExpression(
            '#<a href="[^"]*section/mollie_developer_settings[^"]*">Download debug information</a>#',
            $html,
        );
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testHasNothingToShowForAnOrderPaidWithAnotherMethod(): void
    {
        $order = $this->givenAnOrderPaidWith('checkmo');

        $this->dispatchFor((int) $order->getEntityId());

        $this->assertStringContainsString('data-role="mollie-no-diagnostics"', $this->getResponse()->getBody());
        $this->assertStringNotContainsString('data-role="mollie-order-diagnostics"', $this->getResponse()->getBody());
    }

    private function dispatchFor(int $orderId): void
    {
        $this->getRequest()->setMethod('POST');
        $this->getRequest()->setParams(['order_id' => $orderId]);
        $this->dispatch(self::ENDPOINT);
    }

    private function givenAnOrderPaidWith(string $method): Order
    {
        $order = $this->_objectManager->create(Order::class)->loadByIncrementId('100000001');
        $order->getPayment()->setMethod($method);
        $this->_objectManager->get(OrderRepositoryInterface::class)->save($order);

        return $order;
    }
}
