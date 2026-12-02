<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Service\OrderEvent;

use Magento\Framework\Phrase;

class TimelineRow
{
    /**
     * @param Phrase[] $details
     */
    public function __construct(
        public readonly OrderEvent $event,
        public readonly Phrase $title,
        public readonly ?Phrase $failure,
        public readonly array $details,
        public readonly Phrase $source,
    ) {
    }
}
