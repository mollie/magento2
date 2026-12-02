<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Service\OrderEvent;

use Magento\Framework\Phrase;

class StatusComparison
{
    public function __construct(
        public readonly bool $isConsistent,
        public readonly MessageSeverity $severity,
        public readonly Phrase $message,
    ) {
    }
}
