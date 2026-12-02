<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Service\OrderEvent;

use Magento\Framework\Phrase;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Model\Order;
use Mollie\Api\Types\PaymentStatus;

class DescribePaymentVerdict
{
    public const LAST_KNOWN_STATUS = 'payment_status';

    private const CLOSED_STATES = [Order::STATE_CANCELED, Order::STATE_CLOSED];

    private const LEGACY_COMPLETED = 'completed';

    private const LEGACY_SHIPPING = 'shipping';

    public function __construct(
        private readonly GetInvoiceCoverage $getInvoiceCoverage,
    ) {
    }

    public function execute(OrderInterface $order): PaymentVerdict
    {
        $status = $this->lastKnownStatus($order);

        return match ($status) {
            '' => $this->notice(__('Magento has not received a payment status from Mollie yet.')),
            PaymentStatus::PAID, self::LEGACY_COMPLETED, self::LEGACY_SHIPPING => $this->paid($order),
            PaymentStatus::AUTHORIZED => $this->authorized($order),
            PaymentStatus::CANCELED => $this->notPaid(
                $order,
                __('The payment was canceled at Mollie.'),
                __('The payment was canceled at Mollie, but the order is still open in Magento.'),
            ),
            PaymentStatus::EXPIRED => $this->notPaid(
                $order,
                __('The payment expired at Mollie.'),
                __('The payment expired at Mollie, but the order is still open in Magento.'),
            ),
            PaymentStatus::FAILED => $this->notPaid(
                $order,
                __('The payment failed at Mollie.'),
                __('The payment failed at Mollie, but the order is still open in Magento.'),
            ),
            default => $this->notice(__('Mollie has not reported this payment as paid yet (status: %1).', $status)),
        };
    }

    public function lastKnownStatus(OrderInterface $order): string
    {
        $information = (array) $order->getPayment()?->getAdditionalInformation();

        return (string) ($information[self::LAST_KNOWN_STATUS] ?? '');
    }

    private function paid(OrderInterface $order): PaymentVerdict
    {
        if ($this->getInvoiceCoverage->execute($order)->isCoveringTheOrder) {
            return new PaymentVerdict(MessageSeverity::Success, __('Paid at Mollie and invoiced in Magento.'));
        }

        return new PaymentVerdict(
            MessageSeverity::Warning,
            __('Paid at Mollie, but Magento has not invoiced this order yet.'),
        );
    }

    private function authorized(OrderInterface $order): PaymentVerdict
    {
        if ($this->getInvoiceCoverage->execute($order)->isCoveringTheOrder) {
            return new PaymentVerdict(MessageSeverity::Success, __('Paid at Mollie and invoiced in Magento.'));
        }

        return $this->notice(
            __(
                'Authorized at Mollie. The amount is reserved and still has to be captured, so there is no '
                . 'invoice yet.',
            ),
        );
    }

    private function notPaid(OrderInterface $order, Phrase $closed, Phrase $stillOpen): PaymentVerdict
    {
        if (in_array($order->getState(), self::CLOSED_STATES, true)) {
            return $this->notice($closed);
        }

        return new PaymentVerdict(MessageSeverity::Warning, $stillOpen);
    }

    private function notice(Phrase $message): PaymentVerdict
    {
        return new PaymentVerdict(MessageSeverity::Notice, $message);
    }
}
