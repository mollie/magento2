<?php
/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Test\Integration\Model\Client\Payments\Processors;

use Magento\Sales\Api\Data\CreditmemoCommentInterface;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\Data\OrderStatusHistoryInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Mollie\Payment\Model\Client\Payments\Processors\HandleExternalRefunds;
use Mollie\Payment\Model\Client\ProcessTransactionResponse;
use Mollie\Payment\Service\OrderLockService;
use Mollie\Payment\Test\Fakes\Api\Resources\PaymentWithRefundsFake;
use Mollie\Payment\Test\Integration\IntegrationTestCase;

class HandleExternalRefundsTest extends IntegrationTestCase
{
    /**
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     */
    public function testCreatesACreditmemoForAnExternalRefundByDefault(): void
    {
        $order = $this->loadPreparedOrder();
        $payment = (new PaymentWithRefundsFake())->withRefund('re_external_123', 10);

        $this->processRefunds($order, $payment);

        $freshOrder = $this->loadOrder($order->getIncrementId());
        $this->assertSame(1, $freshOrder->getCreditmemosCollection()->getSize());
        $this->assertSame([], array_filter(
            $this->getCommentsMentioning($freshOrder, 're_external_123'),
            fn (OrderStatusHistoryInterface $history): bool => str_contains(
                (string) $history->getComment(),
                'No credit memo was created',
            ),
        ));
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     */
    public function testCreatesACreditmemoForEachExternalRefundInTheSameCall(): void
    {
        $order = $this->loadPreparedOrder();
        $payment = (new PaymentWithRefundsFake())
            ->withRefund('re_external_123', 10)
            ->withRefund('re_external_456', 5);

        $this->processRefunds($order, $payment);

        $this->assertCreditmemoBaseGrandTotals($order, [5.0, 10.0]);
        foreach ($this->loadOrder($order->getIncrementId())->getCreditmemosCollection() as $creditmemo) {
            $comments = array_map(
                fn (CreditmemoCommentInterface $comment): string => (string) $comment->getComment(),
                array_values($creditmemo->getCommentsCollection()->getItems()),
            );
            $this->assertContains(
                'This refund was created outside Magento, possible through the Mollie Dashboard.',
                $comments,
            );
        }
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     */
    public function testDoesNotCreateTheCreditmemosAgainWhenThePaymentIsProcessedAgain(): void
    {
        $order = $this->loadPreparedOrder();
        $payment = (new PaymentWithRefundsFake())
            ->withRefund('re_external_123', 10)
            ->withRefund('re_external_456', 5);

        $this->processRefunds($order, $payment);
        $this->processRefunds($this->loadOrder($order->getIncrementId()), $payment);

        $this->assertCreditmemoBaseGrandTotals($order, [5.0, 10.0]);
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     * @magentoConfigFixture current_store payment/mollie_general/create_creditmemo_for_external_refunds 0
     */
    public function testAddsAnOrderCommentInsteadOfACreditmemoWhenDisabled(): void
    {
        $order = $this->loadPreparedOrder();
        $payment = (new PaymentWithRefundsFake())->withRefund('re_external_123', 10);

        $this->processRefunds($order, $payment);

        $freshOrder = $this->loadOrder($order->getIncrementId());
        $this->assertSame(0, $freshOrder->getCreditmemosCollection()->getSize());
        $this->assertCount(1, $this->getCommentsMentioning($freshOrder, 're_external_123'));
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     * @magentoConfigFixture current_store payment/mollie_general/create_creditmemo_for_external_refunds 0
     */
    public function testAddsTheCommentOnlyOnceWhenThePaymentIsProcessedAgain(): void
    {
        $order = $this->loadPreparedOrder();
        $payment = (new PaymentWithRefundsFake())->withRefund('re_external_123', 10);

        $this->processRefunds($order, $payment);
        $this->processRefunds($order, $payment);

        $freshOrder = $this->loadOrder($order->getIncrementId());
        $this->assertCount(1, $this->getCommentsMentioning($freshOrder, 're_external_123'));
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     * @magentoConfigFixture current_store payment/mollie_general/create_creditmemo_for_external_refunds 0
     */
    public function testAddsACommentForEachNewRefund(): void
    {
        $order = $this->loadPreparedOrder();
        $firstPayment = (new PaymentWithRefundsFake())->withRefund('re_external_123', 10);
        $secondPayment = (new PaymentWithRefundsFake())
            ->withRefund('re_external_123', 10)
            ->withRefund('re_external_456', 5);

        $this->processRefunds($order, $firstPayment);
        $this->processRefunds($order, $secondPayment);

        $freshOrder = $this->loadOrder($order->getIncrementId());
        $this->assertCount(1, $this->getCommentsMentioning($freshOrder, 're_external_123'));
        $this->assertCount(1, $this->getCommentsMentioning($freshOrder, 're_external_456'));
    }

    /**
     * The webhook processes the refund inside OrderLockService, the same way Mollie::processTransactionForOrder()
     * does. OrderLockService saves its own order instance at the end, so that save must contain the refunded
     * totals and the new state, and not write outdated values over the creditmemo's changes.
     *
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     */
    public function testKeepsTheRefundTotalsAndClosesAShippedOrderWhenAFullRefundIsProcessedInsideTheOrderLock(): void
    {
        $order = $this->loadPreparedOrder();
        $this->markAllItemsAsShipped($order);
        $payment = (new PaymentWithRefundsFake())->withRefund('re_external_full', 100);

        $this->processRefundsInsideTheOrderLock($order, $payment);

        $freshOrder = $this->loadOrder($order->getIncrementId());
        $this->assertSame(1, $freshOrder->getCreditmemosCollection()->getSize());
        $this->assertEquals(100, $freshOrder->getTotalRefunded());
        $this->assertEquals(100, $freshOrder->getBaseTotalRefunded());
        $this->assertEquals(100, $freshOrder->getPayment()->getAmountRefunded());
        $this->assertEquals(100, $freshOrder->getPayment()->getBaseAmountRefunded());
        $this->assertSame(Order::STATE_CLOSED, $freshOrder->getState());
    }

    /**
     * An invoiced order that is not shipped yet stays in processing. A full refund in the Mollie Dashboard must
     * still close it, so the remaining items are refunded as well and nothing is left to ship.
     *
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     */
    public function testClosesAnUnshippedOrderWhenAFullRefundIsProcessedInsideTheOrderLock(): void
    {
        $order = $this->loadPreparedOrder();
        $payment = (new PaymentWithRefundsFake())->withRefund('re_external_full', 100);

        $this->processRefundsInsideTheOrderLock($order, $payment);

        $freshOrder = $this->loadOrder($order->getIncrementId());
        $this->assertCreditmemoBaseGrandTotals($order, [100.0]);
        $this->assertEquals(100, $freshOrder->getTotalRefunded());
        $this->assertEquals(100, $freshOrder->getPayment()->getAmountRefunded());
        $this->assertSame(Order::STATE_CLOSED, $freshOrder->getState());
        foreach ($freshOrder->getAllVisibleItems() as $item) {
            $this->assertEquals($item->getQtyOrdered(), $item->getQtyRefunded());
        }
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     */
    public function testClosesTheOrderWhenALaterRefundCoversTheRemainingAmount(): void
    {
        $order = $this->loadPreparedOrder();
        $firstPayment = (new PaymentWithRefundsFake())->withRefund('re_external_first', 25);
        $secondPayment = (new PaymentWithRefundsFake())
            ->withRefund('re_external_first', 25)
            ->withRefund('re_external_rest', 75);

        $this->processRefundsInsideTheOrderLock($order, $firstPayment);
        $this->assertSame(Order::STATE_PROCESSING, $this->loadOrder($order->getIncrementId())->getState());

        $this->processRefundsInsideTheOrderLock($this->loadOrder($order->getIncrementId()), $secondPayment);

        $freshOrder = $this->loadOrder($order->getIncrementId());
        $this->assertCreditmemoBaseGrandTotals($order, [25.0, 75.0]);
        $this->assertEquals(100, $freshOrder->getTotalRefunded());
        $this->assertEquals(100, $freshOrder->getPayment()->getAmountRefunded());
        $this->assertSame(Order::STATE_CLOSED, $freshOrder->getState());
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     */
    public function testKeepsTheRefundTotalsWhenAPartialRefundIsProcessedInsideTheOrderLock(): void
    {
        $order = $this->loadPreparedOrder();
        $payment = (new PaymentWithRefundsFake())->withRefund('re_external_partial', 25);

        $this->processRefundsInsideTheOrderLock($order, $payment);

        $freshOrder = $this->loadOrder($order->getIncrementId());
        $this->assertSame(1, $freshOrder->getCreditmemosCollection()->getSize());
        $this->assertEquals(25, $freshOrder->getTotalRefunded());
        $this->assertEquals(25, $freshOrder->getPayment()->getAmountRefunded());
        $this->assertSame(Order::STATE_PROCESSING, $freshOrder->getState());
    }

    private function markAllItemsAsShipped(OrderInterface $order): void
    {
        foreach ($order->getAllItems() as $item) {
            $item->setQtyShipped($item->getQtyOrdered());
        }

        $this->objectManager->get(OrderRepositoryInterface::class)->save($order);
    }

    private function processRefundsInsideTheOrderLock(OrderInterface $order, PaymentWithRefundsFake $payment): void
    {
        $this->objectManager->create(OrderLockService::class)->execute(
            $order,
            function (OrderInterface $lockedOrder) use ($payment): void {
                $this->processRefunds($lockedOrder, $payment);

                // Mollie::processTransactionForOrder() changes the payment after processing the transaction.
                $lockedOrder->getPayment()->setAdditionalInformation('mollie_success', true);
            },
        );
    }

    private function loadPreparedOrder(): OrderInterface
    {
        $order = $this->loadOrder('100000001');
        $order->setBaseCurrencyCode('EUR');
        $order->setOrderCurrencyCode('EUR');
        $order->setBaseToOrderRate(1);
        $order->setMollieTransactionId('tr_external_refunds');

        // The core fixture only fills the order currency amounts of the item. Real orders have both.
        foreach ($order->getAllItems() as $item) {
            $item->setBasePrice($item->getPrice());
            $item->setBaseRowTotal($item->getRowTotal());
            $item->setBaseRowInvoiced($item->getRowInvoiced());
        }

        $this->objectManager->get(OrderRepositoryInterface::class)->save($order);

        return $order;
    }

    private function processRefunds(OrderInterface $order, PaymentWithRefundsFake $payment): void
    {
        $this->objectManager->create(HandleExternalRefunds::class)->process(
            $order,
            $payment,
            'webhook',
            $this->objectManager->create(ProcessTransactionResponse::class, [
                'success' => true,
                'status' => 'paid',
                'order_id' => $order->getIncrementId(),
                'type' => 'webhook',
            ]),
        );
    }

    /**
     * @param float[] $expected
     */
    private function assertCreditmemoBaseGrandTotals(OrderInterface $order, array $expected): void
    {
        $freshOrder = $this->loadOrder($order->getIncrementId());
        $grandTotals = array_map(
            'floatval',
            $freshOrder->getCreditmemosCollection()->getColumnValues('base_grand_total'),
        );
        sort($grandTotals);

        $this->assertSame($expected, $grandTotals);
    }

    /**
     * @return OrderStatusHistoryInterface[]
     */
    private function getCommentsMentioning(OrderInterface $order, string $refundId): array
    {
        return array_values(array_filter(
            $order->getStatusHistories() ?? [],
            fn (OrderStatusHistoryInterface $history): bool => str_contains((string) $history->getComment(), $refundId),
        ));
    }
}
