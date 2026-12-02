<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Service\OrderEvent;

use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Model\Order\Invoice;

class GetInvoiceCoverage
{
    private const ROUNDING_TOLERANCE = 0.01;

    public function execute(OrderInterface $order): InvoiceCoverage
    {
        $paidInvoices = array_filter(
            $order->getInvoiceCollection()->getItems(),
            fn (Invoice $invoice): bool => (int) $invoice->getState() === Invoice::STATE_PAID,
        );

        $total = (float) array_sum(array_map(
            fn (Invoice $invoice): float => (float) $invoice->getGrandTotal(),
            $paidInvoices,
        ));

        return new InvoiceCoverage(
            count($paidInvoices),
            $total,
            $paidInvoices !== [] && $total + self::ROUNDING_TOLERANCE >= (float) $order->getGrandTotal(),
        );
    }
}
