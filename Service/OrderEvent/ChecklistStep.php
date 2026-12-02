<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Service\OrderEvent;

use Magento\Framework\Phrase;

class ChecklistStep
{
    public function __construct(
        public readonly string $code,
        public readonly Phrase $label,
        public readonly bool $isRecorded,
        public readonly Phrase $explanation,
    ) {
    }
}
