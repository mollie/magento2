<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Service\OrderEvent;

use Magento\Framework\Phrase;
use Magento\Sales\Api\Data\OrderInterface;

class DescribeInvoiceCoverage
{
    public function __construct(
        private readonly GetInvoiceCoverage $getInvoiceCoverage,
    ) {
    }

    public function execute(OrderInterface $order): Phrase
    {
        $coverage = $this->getInvoiceCoverage->execute($order);
        if ($coverage->paidInvoices === 0) {
            return __('No paid invoices yet.');
        }

        $total = $order->formatPriceTxt($coverage->total);
        if ($coverage->isCoveringTheOrder) {
            return $coverage->paidInvoices === 1
                ? __('1 paid invoice of %1. This covers the full order total.', $total)
                : __(
                    '%1 paid invoices totaling %2. This covers the full order total.',
                    $coverage->paidInvoices,
                    $total,
                );
        }

        $orderTotal = $order->formatPriceTxt($order->getGrandTotal());

        return $coverage->paidInvoices === 1
            ? __('1 paid invoice of %1. This does not cover the full order total of %2.', $total, $orderTotal)
            : __(
                '%1 paid invoices totaling %2. This does not cover the full order total of %3.',
                $coverage->paidInvoices,
                $total,
                $orderTotal,
            );
    }
}
