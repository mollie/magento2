<?php
/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Test\Fakes\Service\Mollie;

use Mollie\Payment\Service\Mollie\AvailableTerminals;

class AvailableTerminalsFake extends AvailableTerminals
{
    /**
     * @var list<array<string, string|null>>
     */
    private array $terminals = [];

    /**
     * @param list<array<string, string|null>> $terminals
     */
    public function withTerminals(array $terminals): void
    {
        $this->terminals = $terminals;
    }

    public function execute(?int $storeId = null): array
    {
        return $this->terminals;
    }
}
