<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Test\Integration\Service\OrderEvent;

use Magento\Sales\Model\Order;
use Mollie\Api\Types\PaymentStatus;
use Mollie\Payment\Service\OrderEvent\CompareMollieStatusWithOrder;
use Mollie\Payment\Service\OrderEvent\InvoiceCoverage;
use Mollie\Payment\Service\OrderEvent\MessageSeverity;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CompareMollieStatusWithOrderTest extends TestCase
{
    public static function comparisonProvider(): array
    {
        return [
            'paid and processing' => [PaymentStatus::PAID, Order::STATE_PROCESSING, true, 'That matches'],
            'paid and complete' => [PaymentStatus::PAID, Order::STATE_COMPLETE, true, 'That matches'],
            'paid and refunded' => [PaymentStatus::PAID, Order::STATE_CLOSED, true, 'That matches'],
            'paid and on hold' => [PaymentStatus::PAID, Order::STATE_HOLDED, true, 'on hold'],
            'paid but pending' => [PaymentStatus::PAID, Order::STATE_PENDING_PAYMENT, false, 'Use Fetch Status'],
            'paid but new' => [PaymentStatus::PAID, Order::STATE_NEW, false, 'never processed the webhook'],
            'paid but canceled' => [PaymentStatus::PAID, Order::STATE_CANCELED, false, 'paid for a canceled order'],
            'authorized and processing' => [PaymentStatus::AUTHORIZED, Order::STATE_PROCESSING, true, 'That matches'],
            'authorized but pending' => [PaymentStatus::AUTHORIZED, Order::STATE_NEW, false, 'Use Fetch Status'],
            'authorized but closed' => [PaymentStatus::AUTHORIZED, Order::STATE_CLOSED, false, 'released'],
            'open and new' => [PaymentStatus::OPEN, Order::STATE_NEW, true, 'Nothing to do'],
            'pending and pending' => [PaymentStatus::PENDING, Order::STATE_PENDING_PAYMENT, true, 'Nothing to do'],
            'open but processing' => [PaymentStatus::OPEN, Order::STATE_PROCESSING, false, 'before you ship'],
            'open but canceled' => [PaymentStatus::OPEN, Order::STATE_CANCELED, false, 'reopens the order'],
            'expired and canceled' => [PaymentStatus::EXPIRED, Order::STATE_CANCELED, true, 'That matches'],
            'canceled but pending' => [PaymentStatus::CANCELED, Order::STATE_PENDING_PAYMENT, false, 'Use Fetch Status'],
            'failed but processing' => [PaymentStatus::FAILED, Order::STATE_PROCESSING, false, 'second payment'],
            'unknown status' => ['something_new', Order::STATE_PROCESSING, false, 'does not know this status'],
        ];
    }

    /**
     * @dataProvider comparisonProvider
     */
    #[DataProvider('comparisonProvider')]
    public function testExplainsHowTheStatusAtMollieRelatesToTheOrder(
        string $mollieStatus,
        string $orderState,
        bool $isConsistent,
        string $expectedText,
    ): void {
        $comparison = (new CompareMollieStatusWithOrder())
            ->execute($mollieStatus, $orderState, 'Status label', $this->invoiced());

        $this->assertSame($isConsistent, $comparison->isConsistent);
        $this->assertStringContainsString($expectedText, (string) $comparison->message);
        $this->assertStringContainsString($mollieStatus, (string) $comparison->message);
    }

    public function testUsesTheSeverityThatFitsTheOutcome(): void
    {
        $compare = new CompareMollieStatusWithOrder();

        $this->assertSame(
            MessageSeverity::Success,
            $compare->execute(PaymentStatus::PAID, Order::STATE_PROCESSING, 'Processing', $this->invoiced())->severity,
        );
        $this->assertSame(
            MessageSeverity::Warning,
            $compare->execute(PaymentStatus::PAID, Order::STATE_PENDING_PAYMENT, 'Pending', $this->invoiced())->severity,
        );
        $this->assertSame(
            MessageSeverity::Notice,
            $compare->execute(PaymentStatus::OPEN, Order::STATE_CANCELED, 'Canceled', $this->invoiced())->severity,
        );
    }

    public function testShowsTheStatusLabelInsteadOfTheInternalState(): void
    {
        $comparison = (new CompareMollieStatusWithOrder())
            ->execute(PaymentStatus::PAID, Order::STATE_PENDING_PAYMENT, 'Pending Payment', $this->invoiced());

        $this->assertStringContainsString('"Pending Payment"', (string) $comparison->message);
        $this->assertStringNotContainsString('pending_payment', (string) $comparison->message);
    }

    public function testDoesNotCallAPaidOrderWithoutInvoiceAPlainMatch(): void
    {
        $comparison = (new CompareMollieStatusWithOrder())->execute(
            PaymentStatus::PAID,
            Order::STATE_PROCESSING,
            'Processing',
            new InvoiceCoverage(0, 0.0, false),
        );

        $this->assertSame(MessageSeverity::Notice, $comparison->severity);
        $this->assertStringContainsString('no paid invoice for the full amount yet', (string) $comparison->message);
    }

    private function invoiced(): InvoiceCoverage
    {
        return new InvoiceCoverage(1, 100.0, true);
    }
}
