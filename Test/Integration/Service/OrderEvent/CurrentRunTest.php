<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Test\Integration\Service\OrderEvent;

use Mollie\Payment\Service\OrderEvent\CurrentRun;
use PHPUnit\Framework\TestCase;

class CurrentRunTest extends TestCase
{
    public function testHasNoIdAndKeepsNoLinesOutsideARun(): void
    {
        $run = new CurrentRun();

        $run->addLogLine('outside a run');

        $this->assertNull($run->id());
        $this->assertSame('', $run->logPrefix());
        $this->assertSame([], $run->logLines());
    }

    public function testGivesARunAShortIdThatPrefixesItsLogLines(): void
    {
        $run = new CurrentRun();

        $run->start();

        $this->assertMatchesRegularExpression('/^[a-f0-9]{8}$/', (string) $run->id());
        $this->assertSame('[run:' . $run->id() . '] ', $run->logPrefix());
    }

    public function testKeepsOnlyTheLastLinesAndShortensLongOnes(): void
    {
        $run = new CurrentRun();
        $run->start();

        array_map(fn (int $number) => $run->addLogLine('line ' . $number), range(1, 45));
        $run->addLogLine(str_repeat('x', 5000));

        $lines = $run->logLines();
        $this->assertCount(CurrentRun::MAX_LOG_LINES, $lines);
        $this->assertSame('line 17', $lines[0]);
        $this->assertSame(CurrentRun::MAX_LOG_LINE_BYTES, strlen(end($lines)));
    }

    public function testForgetsEverythingWhenTheRunEndsSoTheNextOrderStartsClean(): void
    {
        $run = new CurrentRun();
        $run->start();
        $firstId = $run->id();
        $run->addLogLine('line of the first order');
        $run->end();

        $this->assertNull($run->id());
        $this->assertSame([], $run->logLines());

        $run->start();

        $this->assertNotSame($firstId, $run->id());
        $this->assertSame([], $run->logLines());
    }

    public function testKeepsTheSameRunForNestedSteps(): void
    {
        $run = new CurrentRun();
        $run->start();
        $outerId = $run->id();
        $run->addLogLine('outer');

        $run->start();
        $run->addLogLine('inner');
        $run->end();

        $this->assertSame($outerId, $run->id());
        $this->assertSame(['outer', 'inner'], $run->logLines());

        $run->end();

        $this->assertNull($run->id());
    }
}
