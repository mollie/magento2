<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Test\Integration\Service\OrderEvent;

use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Model\Order;
use Mollie\Payment\Service\OrderEvent\DescribeInvoiceCoverage;
use Mollie\Payment\Service\OrderEvent\DescribePaymentVerdict;
use Mollie\Payment\Service\OrderEvent\MessageSeverity;
use Mollie\Payment\Test\Integration\IntegrationTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class DescribePaymentVerdictTest extends IntegrationTestCase
{
    public static function verdictWithoutInvoiceProvider(): array
    {
        return [
            'paid, not invoiced' => [
                'paid',
                Order::STATE_PENDING_PAYMENT,
                MessageSeverity::Warning,
                'Paid at Mollie, but Magento has not invoiced this order yet.',
            ],
            'paid under the old Orders API' => [
                'completed',
                Order::STATE_PROCESSING,
                MessageSeverity::Warning,
                'Paid at Mollie, but Magento has not invoiced this order yet.',
            ],
            'authorized' => ['authorized', Order::STATE_PROCESSING, MessageSeverity::Notice, 'Authorized at Mollie.'],
            'open' => [
                'open',
                Order::STATE_NEW,
                MessageSeverity::Notice,
                'Mollie has not reported this payment as paid yet (status: open).',
            ],
            'nothing known' => [
                null,
                Order::STATE_NEW,
                MessageSeverity::Notice,
                'Magento has not received a payment status from Mollie yet.',
            ],
            'canceled' => [
                'canceled',
                Order::STATE_CANCELED,
                MessageSeverity::Notice,
                'The payment was canceled at Mollie.',
            ],
            'expired, order still open' => [
                'expired',
                Order::STATE_PENDING_PAYMENT,
                MessageSeverity::Warning,
                'The payment expired at Mollie, but the order is still open in Magento.',
            ],
            'failed' => ['failed', Order::STATE_CANCELED, MessageSeverity::Notice, 'The payment failed at Mollie.'],
        ];
    }

    /**
     * @dataProvider verdictWithoutInvoiceProvider
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    #[DataProvider('verdictWithoutInvoiceProvider')]
    public function testSumsUpAnOrderWithoutPaidInvoice(
        ?string $mollieStatus,
        string $orderState,
        MessageSeverity $severity,
        string $expectedText,
    ): void {
        $order = $this->givenAnOrder('100000001', $mollieStatus, $orderState);

        $verdict = $this->objectManager->create(DescribePaymentVerdict::class)->execute($order);

        $this->assertSame($severity, $verdict->severity);
        $this->assertStringContainsString($expectedText, (string) $verdict->message);
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     */
    public function testConfirmsAPaidAndInvoicedOrder(): void
    {
        $order = $this->givenAnOrder('100000001', 'paid', Order::STATE_PROCESSING);
        $this->givenThePaidInvoiceCoversTheOrder($order);

        $verdict = $this->objectManager->create(DescribePaymentVerdict::class)->execute($order);

        $this->assertSame(MessageSeverity::Success, $verdict->severity);
        $this->assertSame('Paid at Mollie and invoiced in Magento.', (string) $verdict->message);
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/invoice.php
     */
    public function testDescribesInvoicesWithARealSingular(): void
    {
        $order = $this->givenAnOrder('100000001', 'paid', Order::STATE_PROCESSING);
        $this->givenThePaidInvoiceCoversTheOrder($order);

        $description = (string) $this->objectManager->create(DescribeInvoiceCoverage::class)->execute($order);

        $this->assertStringStartsWith('1 paid invoice of ', $description);
        $this->assertStringNotContainsString('invoice(s)', $description);
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testSaysWhenThereAreNoPaidInvoices(): void
    {
        $order = $this->givenAnOrder('100000001', 'open', Order::STATE_NEW);

        $this->assertSame(
            'No paid invoices yet.',
            (string) $this->objectManager->create(DescribeInvoiceCoverage::class)->execute($order),
        );
    }

    private function givenAnOrder(string $incrementId, ?string $mollieStatus, string $state): OrderInterface
    {
        $order = $this->loadOrder($incrementId);
        $order->setState($state);
        $order->getPayment()->setMethod('mollie_methods_ideal');
        $order->getPayment()->setAdditionalInformation(DescribePaymentVerdict::LAST_KNOWN_STATUS, $mollieStatus);

        return $order;
    }

    private function givenThePaidInvoiceCoversTheOrder(OrderInterface $order): void
    {
        /** @var Order\Invoice $invoice */
        $invoice = $order->getInvoiceCollection()->getFirstItem();
        $invoice->setState(Order\Invoice::STATE_PAID);
        $invoice->setGrandTotal($order->getGrandTotal());
    }
}
