<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Service\OrderEvent;

use IntlDateFormatter;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Sales\Api\Data\OrderInterface;
use Mollie\Api\Resources\Payment;
use Mollie\Payment\Exceptions\OrderHasNoMollieTransaction;
use Mollie\Payment\Service\Mollie\MollieApiClient;
use Mollie\Payment\Service\Mollie\Order\ResolvePaymentId;

class CheckMollieStatus
{
    private const PRECISION = 2;

    public function __construct(
        private readonly IsPaidWithMollie $isPaidWithMollie,
        private readonly MollieApiClient $mollieApiClient,
        private readonly ResolvePaymentId $resolvePaymentId,
        private readonly CompareMollieStatusWithOrder $compareMollieStatusWithOrder,
        private readonly DescribeInvoiceCoverage $describeInvoiceCoverage,
        private readonly GetInvoiceCoverage $getInvoiceCoverage,
        private readonly PriceCurrencyInterface $priceCurrency,
        private readonly TimezoneInterface $timezone,
    ) {
    }

    public function execute(OrderInterface $order): MollieStatusCheck
    {
        $payment = $this->fetchPayment($order);
        $statusLabel = (string) $order->getStatusLabel();

        return new MollieStatusCheck(
            (string) $payment->status,
            $this->amount($payment),
            $statusLabel,
            $this->compareMollieStatusWithOrder->execute(
                (string) $payment->status,
                (string) $order->getState(),
                $statusLabel,
                $this->getInvoiceCoverage->execute($order),
            ),
            $this->describeInvoiceCoverage->execute($order),
            $this->timezone->formatDateTime(
                $this->timezone->date(),
                IntlDateFormatter::NONE,
                IntlDateFormatter::MEDIUM,
            ),
        );
    }

    private function fetchPayment(OrderInterface $order): Payment
    {
        $transactionId = (string) $order->getMollieTransactionId();
        if (!$this->isPaidWithMollie->execute($order) || $transactionId === '') {
            throw new OrderHasNoMollieTransaction(__('This order has no Mollie payment to check.'));
        }

        $mollieApi = $this->mollieApiClient->loadByStore((int) $order->getStoreId());

        return $mollieApi->payments->get($this->resolvePaymentId->execute($mollieApi, $transactionId));
    }

    private function amount(Payment $payment): string
    {
        if (!isset($payment->amount->value)) {
            return '';
        }

        return (string) $this->priceCurrency->format(
            (float) $payment->amount->value,
            false,
            self::PRECISION,
            null,
            $payment->amount->currency ?? null,
        );
    }
}
