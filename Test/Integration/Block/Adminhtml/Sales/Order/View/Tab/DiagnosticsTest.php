<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Test\Integration\Block\Adminhtml\Sales\Order\View\Tab;

use Magento\Framework\Acl\Builder;
use Magento\Framework\Registry;
use Magento\Framework\View\LayoutInterface;
use Magento\Sales\Model\Order;
use Mollie\Payment\Block\Adminhtml\Sales\Order\View\Tab\Diagnostics;
use Mollie\Payment\Service\OrderEvent\OrderEventStorage;
use Mollie\Payment\Test\Fakes\Service\OrderEvent\OrderEventStorageFake;
use Mollie\Payment\Test\Integration\BackendControllerTestCase;

/**
 * @magentoAppArea adminhtml
 */
class DiagnosticsTest extends BackendControllerTestCase
{
    protected function tearDown(): void
    {
        $this->_objectManager->get(Registry::class)->unregister('current_order');

        parent::tearDown();
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testIsShownForAnOrderPaidWithMollie(): void
    {
        $this->assertTrue($this->tabFor('mollie_methods_ideal')->canShowTab());
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testIsHiddenForAnOrderPaidWithAnotherMethod(): void
    {
        $this->assertFalse($this->tabFor('checkmo')->canShowTab());
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testIsHiddenWithoutTheDiagnosticsPermission(): void
    {
        $this->_objectManager->get(Builder::class)->getAcl()
            ->deny($this->_auth->getUser()->getRoles(), 'Mollie_Payment::order_diagnostics');

        $this->assertFalse($this->tabFor('mollie_methods_ideal')->canShowTab());
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testAddsNothingToTheOrderPageUntilTheTabIsOpened(): void
    {
        $storage = $this->_objectManager->create(OrderEventStorageFake::class);
        $this->_objectManager->addSharedInstance($storage, OrderEventStorage::class);
        $tab = $this->tabFor('mollie_methods_ideal');

        $this->assertSame('', $tab->toHtml());
        $this->assertSame('ajax only', $tab->getTabClass());
        $this->assertMatchesRegularExpression('#mollie/order/diagnostics/order_id/\d+/#', $tab->getTabUrl());
    }

    public function testIsAddedAfterTheTransactionsTab(): void
    {
        $layout = $this->_objectManager->create(LayoutInterface::class);
        $layout->getUpdate()->load('sales_order_view');

        $action = $layout->getUpdate()->asSimplexml()->xpath(
            '//referenceBlock[@name="sales_order_tabs"]/action[@method="addTabAfter"]'
            . '[argument="mollie_order_diagnostics"]',
        );

        $this->assertCount(1, $action);
        $this->assertSame('order_transactions', (string) $action[0]->xpath('argument[@name="after"]')[0]);
    }

    private function tabFor(string $method): Diagnostics
    {
        $order = $this->_objectManager->create(Order::class)->loadByIncrementId('100000001');
        $order->getPayment()->setMethod($method);

        $registry = $this->_objectManager->get(Registry::class);
        $registry->unregister('current_order');
        $registry->register('current_order', $order);

        return $this->_objectManager->get(LayoutInterface::class)->createBlock(Diagnostics::class);
    }
}
