<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Service\OrderEvent;

class InvoiceCoverage
{
    public function __construct(
        public readonly int $paidInvoices,
        public readonly float $total,
        public readonly bool $isCoveringTheOrder,
    ) {
    }
}
