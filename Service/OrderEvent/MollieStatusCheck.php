<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Service\OrderEvent;

use Magento\Framework\Phrase;

class MollieStatusCheck
{
    public function __construct(
        public readonly string $mollieStatus,
        public readonly string $mollieAmount,
        public readonly string $orderStatusLabel,
        public readonly StatusComparison $comparison,
        public readonly Phrase $invoiceCoverage,
        public readonly string $checkedAt,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'mollie_status' => $this->mollieStatus,
            'is_consistent' => $this->comparison->isConsistent,
            'severity' => $this->comparison->severity->value,
            'message' => (string) $this->comparison->message,
            'details' => [
                ['label' => (string) __('Status at Mollie'), 'value' => $this->mollieStatus],
                ['label' => (string) __('Amount at Mollie'), 'value' => $this->mollieAmount],
                ['label' => (string) __('Order status in Magento'), 'value' => $this->orderStatusLabel],
                ['label' => (string) __('Invoices'), 'value' => (string) $this->invoiceCoverage],
            ],
            'checked_at' => (string) __('Checked at %1', $this->checkedAt),
        ];
    }
}
