<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Test\Integration\Logger;

use Mollie\Payment\Logger\MollieLogger;
use Mollie\Payment\Service\OrderEvent\CurrentRun;
use Mollie\Payment\Test\Integration\IntegrationTestCase;
use Monolog\Handler\StreamHandler;
use Monolog\Logger;

class MollieLoggerRunTest extends IntegrationTestCase
{
    public function testPrefixesLinesWrittenDuringARunWithItsId(): void
    {
        $stream = fopen('php://memory', 'w+');
        $run = $this->objectManager->create(CurrentRun::class);
        $logger = $this->logger($stream, $run);

        $logger->addInfoLog('info', 'before the run');
        $run->start();
        $runId = $run->id();
        $logger->addInfoLog('info', 'during the run');
        $logger->addErrorLog('error', ['message' => 'failed']);
        $run->end();
        $logger->addInfoLog('info', 'after the run');

        $lines = $this->writtenLines($stream);
        $this->assertCount(4, $lines);
        $this->assertStringContainsString(': info: before the run', $lines[0]);
        $this->assertStringNotContainsString('[run:', $lines[0]);
        $this->assertStringContainsString(': [run:' . $runId . '] info: during the run', $lines[1]);
        $this->assertStringContainsString(': [run:' . $runId . '] error: {"message":"failed"}', $lines[2]);
        $this->assertStringNotContainsString('[run:', $lines[3]);
    }

    public function testKeepsTheLinesOfTheRunWithoutPersonalData(): void
    {
        $stream = fopen('php://memory', 'w+');
        $run = $this->objectManager->create(CurrentRun::class);
        $logger = $this->logger($stream, $run);
        $run->start();

        $logger->addInfoLog('request', ['givenName' => 'Jane', 'method' => 'ideal']);
        $logger->addErrorLog('error', 'Could not mail jane@example.com. Request body: {"familyName":"Doe"}');
        $logger->addInfoLog('request', ['redirectUrl' => 'https://shop.test/process/?order_id=8&payment_token=OLE9jjK0kjGm']);

        $lines = implode("\n", $run->logLines());
        $this->assertStringContainsString('"method":"ideal"', $lines);
        $this->assertStringNotContainsString('Jane', $lines);
        $this->assertStringNotContainsString('jane@example.com', $lines);
        $this->assertStringNotContainsString('Doe', $lines);
        $this->assertStringNotContainsString('OLE9jjK0kjGm', $lines);
        $this->assertStringContainsString('shop.test/process/?[removed]', str_replace('\\/', '/', $lines));
        $this->assertStringNotContainsString('[run:', $lines);
    }

    /**
     * @param resource $stream
     */
    private function logger($stream, CurrentRun $run): MollieLogger
    {
        return $this->objectManager->create(MollieLogger::class, [
            'logger' => new Logger('mollie-test'),
            'handler' => new StreamHandler($stream),
            'currentRun' => $run,
        ]);
    }

    /**
     * @param resource $stream
     * @return string[]
     */
    private function writtenLines($stream): array
    {
        rewind($stream);

        return array_values(array_filter(explode("\n", (string) stream_get_contents($stream))));
    }
}
