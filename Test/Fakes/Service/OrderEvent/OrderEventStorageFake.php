<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Test\Fakes\Service\OrderEvent;

use Mollie\Payment\Service\OrderEvent\OrderEventStorage;
use RuntimeException;

class OrderEventStorageFake extends OrderEventStorage
{
    private bool $isRecordingBroken = false;

    private int $timesRecorded = 0;

    public function givenRecordingFails(): void
    {
        $this->isRecordingBroken = true;
    }

    public function getTimesRecorded(): int
    {
        return $this->timesRecorded;
    }

    public function record(array $row): void
    {
        if ($this->isRecordingBroken) {
            throw new RuntimeException('[TEST] The event table is not available');
        }

        $this->timesRecorded++;

        parent::record($row);
    }
}
