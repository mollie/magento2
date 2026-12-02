<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Service\OrderEvent;

use Magento\Framework\Phrase;
use Magento\Sales\Model\Order;
use Mollie\Api\Types\PaymentStatus;

class CompareMollieStatusWithOrder
{
    private const PAID_STATUSES = [PaymentStatus::PAID, PaymentStatus::AUTHORIZED];

    private const OPEN_STATUSES = [PaymentStatus::OPEN, PaymentStatus::PENDING];

    private const NOT_PAID_STATUSES = [PaymentStatus::CANCELED, PaymentStatus::EXPIRED, PaymentStatus::FAILED];

    private const AWAITING_PAYMENT_STATES = [
        Order::STATE_NEW,
        Order::STATE_PENDING_PAYMENT,
        Order::STATE_PAYMENT_REVIEW,
    ];

    private const PAID_STATES = [Order::STATE_PROCESSING, Order::STATE_COMPLETE];

    private const ENDED_STATES = [Order::STATE_CANCELED, Order::STATE_CLOSED];

    public function execute(
        string $mollieStatus,
        string $orderState,
        string $orderStatusLabel,
        InvoiceCoverage $invoices,
    ): StatusComparison {
        if ($this->isPaidWithoutInvoice($mollieStatus, $orderState, $invoices)) {
            return new StatusComparison(true, MessageSeverity::Notice, __(
                'Mollie reports this payment as %1 and the order is "%2" in Magento, but there is no paid '
                . 'invoice for the full amount yet. This is normal when you create invoices yourself or on '
                . 'shipment. If you expected an invoice, create it from this order.',
                $mollieStatus,
                $orderStatusLabel,
            ));
        }

        if (in_array($mollieStatus, self::PAID_STATUSES, true)) {
            return $this->paidAtMollie($mollieStatus, $orderState, $orderStatusLabel);
        }

        if (in_array($mollieStatus, self::OPEN_STATUSES, true)) {
            return $this->openAtMollie($mollieStatus, $orderState, $orderStatusLabel);
        }

        if (in_array($mollieStatus, self::NOT_PAID_STATUSES, true)) {
            return $this->notPaidAtMollie($mollieStatus, $orderState, $orderStatusLabel);
        }

        return $this->attention(__(
            'Mollie reports this payment as "%1". Magento does not know this status, so it cannot tell '
            . 'whether the order is correct. Check the payment in the Mollie Dashboard.',
            $mollieStatus,
        ));
    }

    private function isPaidWithoutInvoice(string $mollieStatus, string $orderState, InvoiceCoverage $invoices): bool
    {
        return $mollieStatus === PaymentStatus::PAID
            && in_array($orderState, self::PAID_STATES, true)
            && !$invoices->isCoveringTheOrder;
    }

    private function paidAtMollie(string $mollieStatus, string $orderState, string $orderStatusLabel): StatusComparison
    {
        if (in_array($orderState, self::AWAITING_PAYMENT_STATES, true)) {
            return $this->attention(__(
                'Mollie reports this payment as %1, but Magento still has the order as "%2". Magento probably '
                . 'never processed the webhook. Use Fetch Status in the payment information on the Information '
                . 'tab of this order to process it now.',
                $mollieStatus,
                $orderStatusLabel,
            ));
        }

        if ($orderState === Order::STATE_CANCELED) {
            return $this->attention(__(
                'Mollie reports this payment as %1, but the order is canceled in Magento. The customer paid '
                . 'for a canceled order. Use Fetch Status in the payment information on the Information tab to '
                . 'let Magento reopen the order, or refund the payment in the Mollie Dashboard.',
                $mollieStatus,
            ));
        }

        if ($orderState === Order::STATE_HOLDED) {
            return $this->matching(__(
                'Mollie reports this payment as %1. The order is on hold in Magento, so nothing is wrong with '
                . 'the payment.',
                $mollieStatus,
            ));
        }

        if ($mollieStatus === PaymentStatus::AUTHORIZED && $orderState === Order::STATE_CLOSED) {
            return $this->attention(__(
                'Mollie reports this payment as %1, but the order is closed in Magento. Check in the Mollie '
                . 'Dashboard whether the authorization still has to be released.',
                $mollieStatus,
            ));
        }

        return $this->matching(__(
            'Mollie reports this payment as %1. That matches the order in Magento ("%2").',
            $mollieStatus,
            $orderStatusLabel,
        ));
    }

    private function openAtMollie(string $mollieStatus, string $orderState, string $orderStatusLabel): StatusComparison
    {
        if (in_array($orderState, self::PAID_STATES, true)) {
            return $this->attention(__(
                'Mollie has not received this payment yet (status: %1), but Magento already treats the order as '
                . 'paid ("%2"). Check in the Mollie Dashboard whether the customer paid with another payment '
                . 'before you ship the order.',
                $mollieStatus,
                $orderStatusLabel,
            ));
        }

        if (in_array($orderState, self::ENDED_STATES, true)) {
            return new StatusComparison(false, MessageSeverity::Notice, __(
                'The payment is still open at Mollie (status: %1), but the order is "%2" in Magento. If the '
                . 'customer still pays, Magento reopens the order when Mollie reports the payment.',
                $mollieStatus,
                $orderStatusLabel,
            ));
        }

        return $this->matching(__(
            'Mollie has not received this payment yet (status: %1). That matches the order in Magento ("%2"). '
            . 'Nothing to do until the customer pays.',
            $mollieStatus,
            $orderStatusLabel,
        ));
    }

    private function notPaidAtMollie(
        string $mollieStatus,
        string $orderState,
        string $orderStatusLabel,
    ): StatusComparison {
        if (in_array($orderState, self::AWAITING_PAYMENT_STATES, true)) {
            return $this->attention(__(
                'Mollie reports this payment as %1, but Magento is still waiting for the payment ("%2"). Use '
                . 'Fetch Status in the payment information on the Information tab of this order to update it.',
                $mollieStatus,
                $orderStatusLabel,
            ));
        }

        if (in_array($orderState, self::PAID_STATES, true)) {
            return $this->attention(__(
                'Mollie reports this payment as %1, but Magento treats the order as paid ("%2"). The customer '
                . 'may have paid with a second payment. Check the payments of this order in the Mollie '
                . 'Dashboard before you ship.',
                $mollieStatus,
                $orderStatusLabel,
            ));
        }

        return $this->matching(__(
            'Mollie reports this payment as %1. That matches the order in Magento ("%2").',
            $mollieStatus,
            $orderStatusLabel,
        ));
    }

    private function matching(Phrase $message): StatusComparison
    {
        return new StatusComparison(true, MessageSeverity::Success, $message);
    }

    private function attention(Phrase $message): StatusComparison
    {
        return new StatusComparison(false, MessageSeverity::Warning, $message);
    }
}
