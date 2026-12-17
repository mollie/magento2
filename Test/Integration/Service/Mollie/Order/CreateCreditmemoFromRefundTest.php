<?php
/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Test\Integration\Service\Mollie\Order;

use Magento\CatalogInventory\Api\StockConfigurationInterface;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Creditmemo;
use Magento\Sales\Model\Order\Creditmemo\Item as CreditmemoItem;
use Magento\Sales\Model\Order\CreditmemoFactory;
use Magento\Sales\Model\Order\Invoice;
use Magento\Sales\Model\Order\Payment;
use Magento\Sales\Model\Service\CreditmemoService;
use Mollie\Payment\Service\Mollie\Order\CreateCreditmemoFromRefund;
use Mollie\Payment\Test\Fakes\Api\Resources\PaymentWithRefundsFake;
use PHPUnit\Framework\TestCase;

class CreateCreditmemoFromRefundTest extends TestCase
{
    public function testCreatesACreditmemoForEachRefundOnThePassedOrder(): void
    {
        $transactionIds = [];
        $lastTransIds = [];
        $payment = $this->createMock(Payment::class);
        $payment->expects($this->exactly(2))
            ->method('setTransactionId')
            ->willReturnCallback(function (string $id) use (&$transactionIds, &$payment): Payment {
                $transactionIds[] = $id;

                return $payment;
            });
        $payment->expects($this->exactly(2))
            ->method('setLastTransId')
            ->willReturnCallback(function (string $id) use (&$lastTransIds, &$payment): Payment {
                $lastTransIds[] = $id;

                return $payment;
            });

        $order = $this->createStub(Order::class);
        $order->method('getId')->willReturn(1);
        $order->method('canCreditmemo')->willReturn(true);
        $order->method('getPayment')->willReturn($payment);
        $order->method('getAllItems')->willReturn([]);

        $invoice = $this->createMock(Invoice::class);
        $invoice->method('getId')->willReturn(1);
        $invoice->expects($this->exactly(2))->method('setOrder')->with($this->identicalTo($order));

        $creditmemoFactory = $this->createStub(CreditmemoFactory::class);
        $creditmemoFactory->method('createByInvoice')->willReturnCallback(
            function (Invoice $invoice, array $data) use ($order): Creditmemo {
                $creditmemo = $this->getMockBuilder(Creditmemo::class)
                    ->disableOriginalConstructor()
                    ->onlyMethods(['getAllItems', 'addComment', 'getOrder'])
                    ->getMock();
                $creditmemo->method('getOrder')->willReturn($order);
                $creditmemo->method('getAllItems')->willReturn([]);
                $creditmemo->expects($this->once())->method('addComment');
                $creditmemo->setData('adjustment_positive', $data['adjustment_positive']);

                return $creditmemo;
            }
        );

        $refundedCreditmemos = [];
        $creditmemoService = $this->createMock(CreditmemoService::class);
        $creditmemoService->expects($this->exactly(2))
            ->method('refund')
            ->willReturnCallback(function (Creditmemo $creditmemo) use (&$refundedCreditmemos): Creditmemo {
                $refundedCreditmemos[] = $creditmemo;

                return $creditmemo;
            });

        $instance = $this->createInstance($creditmemoFactory, $creditmemoService);

        $refunds = (new PaymentWithRefundsFake())
            ->withRefund('re_external_123', 10)
            ->withRefund('re_external_456', 5)
            ->refunds();

        foreach ($refunds as $refund) {
            $instance->execute($order, $invoice, $refund);
        }

        $this->assertCount(2, $refundedCreditmemos);
        $this->assertNotSame($refundedCreditmemos[0], $refundedCreditmemos[1]);
        $this->assertSame($order, $refundedCreditmemos[0]->getOrder());
        $this->assertSame('10.00', $refundedCreditmemos[0]->getData('adjustment_positive'));
        $this->assertSame('5.00', $refundedCreditmemos[1]->getData('adjustment_positive'));
        $this->assertSame('re_external_123', $refundedCreditmemos[0]->getMollieTransactionId());
        $this->assertSame('re_external_456', $refundedCreditmemos[1]->getMollieTransactionId());
        $this->assertSame(['re_external_123', 're_external_456'], $transactionIds);
        $this->assertSame(['re_external_123', 're_external_456'], $lastTransIds);
    }

    public function testDoesNothingWhenTheOrderCannotBeRefunded(): void
    {
        $order = $this->createStub(Order::class);
        $order->method('canCreditmemo')->willReturn(false);

        $creditmemoService = $this->createMock(CreditmemoService::class);
        $creditmemoService->expects($this->never())->method('refund');

        $instance = $this->createInstance($this->createStub(CreditmemoFactory::class), $creditmemoService);

        $instance->execute(
            $order,
            $this->createStub(Invoice::class),
            (new PaymentWithRefundsFake())->withRefund('re_external_123', 10)->refunds()[0],
        );
    }

    public function testRefundsOnlyAnAmountWhenTheRefundIsPartial(): void
    {
        $order = $this->createRefundableOrder(100, 0);
        $receivedData = [];
        $item = $this->createCreditmemoItem();

        $instance = $this->createInstance(
            $this->createFactoryThatRecords($order, $receivedData, [$item], 100),
            $this->createStub(CreditmemoService::class),
        );
        $instance->execute(
            $order,
            $this->createInvoice(),
            (new PaymentWithRefundsFake())->withRefund('re_partial', 25)->refunds()[0],
        );

        $this->assertCount(1, $receivedData);
        $this->assertSame(['11' => 0], $receivedData[0]['qtys']);
        $this->assertSame('25.00', $receivedData[0]['adjustment_positive']);
        $this->assertSame(0, $receivedData[0]['shipping_amount']);
        $this->assertFalse($item->getBackToStock());
    }

    public function testRefundsTheRemainingItemsWhenTheRefundCoversTheRemainingAmount(): void
    {
        // 25 was refunded earlier as an amount only, so the items are still refundable for their full 100.
        $order = $this->createRefundableOrder(100, 25);
        $receivedData = [];
        $item = $this->createCreditmemoItem();

        $instance = $this->createInstance(
            $this->createFactoryThatRecords($order, $receivedData, [$item], 100),
            $this->createStub(CreditmemoService::class),
            true,
        );
        $instance->execute(
            $order,
            $this->createInvoice(),
            (new PaymentWithRefundsFake())->withRefund('re_rest', 75)->refunds()[0],
        );

        $last = end($receivedData);
        $this->assertSame([], $last['qtys']);
        $this->assertArrayNotHasKey('shipping_amount', $last);
        $this->assertSame('25.00', $last['adjustment_negative']);
        $this->assertSame('0.00', $last['adjustment_positive']);
        // Follows Stores -> Configuration -> Catalog -> Inventory -> "Automatically Return Credit Memo Item to Stock".
        $this->assertTrue($item->getBackToStock());
    }

    private function createInstance(
        CreditmemoFactory $creditmemoFactory,
        CreditmemoService $creditmemoService,
        bool $autoReturn = false,
    ): CreateCreditmemoFromRefund {
        $stockConfiguration = $this->createStub(StockConfigurationInterface::class);
        $stockConfiguration->method('isAutoReturnEnabled')->willReturn($autoReturn);

        $priceCurrency = $this->createStub(PriceCurrencyInterface::class);
        $priceCurrency->method('round')->willReturnCallback(fn ($price): float => round((float)$price, 2));

        return new CreateCreditmemoFromRefund(
            $creditmemoFactory,
            $creditmemoService,
            $stockConfiguration,
            $priceCurrency,
        );
    }

    private function createCreditmemoItem(): CreditmemoItem
    {
        return $this->getMockBuilder(CreditmemoItem::class)
            ->disableOriginalConstructor()
            ->onlyMethods([])
            ->getMock();
    }

    private function createRefundableOrder(float $paid, float $refunded): Order
    {
        $orderItem = $this->createStub(Order\Item::class);
        $orderItem->method('getId')->willReturn(11);

        $order = $this->createStub(Order::class);
        $order->method('canCreditmemo')->willReturn(true);
        $order->method('getBaseTotalPaid')->willReturn($paid);
        $order->method('getBaseTotalRefunded')->willReturn($refunded);
        $order->method('getAllItems')->willReturn([$orderItem]);
        $order->method('getPayment')->willReturn($this->createStub(Payment::class));

        return $order;
    }

    private function createInvoice(): Invoice
    {
        $invoice = $this->createStub(Invoice::class);
        $invoice->method('getId')->willReturn(1);

        return $invoice;
    }

    /**
     * @param array<int, array<string, mixed>> $receivedData
     * @param CreditmemoItem[] $items
     */
    private function createFactoryThatRecords(
        Order $order,
        array &$receivedData,
        array $items,
        float $baseGrandTotalOfAllItems,
    ): CreditmemoFactory {
        $factory = $this->createStub(CreditmemoFactory::class);
        $factory->method('createByInvoice')->willReturnCallback(
            function (Invoice $invoice, array $data) use ($order, &$receivedData, $items, $baseGrandTotalOfAllItems) {
                $receivedData[] = $data;
                $creditmemo = $this->getMockBuilder(Creditmemo::class)
                    ->disableOriginalConstructor()
                    ->onlyMethods(['getAllItems', 'addComment', 'getOrder'])
                    ->getMock();
                $creditmemo->method('getOrder')->willReturn($order);
                $creditmemo->method('getAllItems')->willReturn($items);
                if ($data['qtys'] === []) {
                    $creditmemo->setData('base_grand_total', $baseGrandTotalOfAllItems);
                }

                return $creditmemo;
            }
        );

        return $factory;
    }
}
