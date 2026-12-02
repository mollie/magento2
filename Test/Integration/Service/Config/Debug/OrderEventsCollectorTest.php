<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Test\Integration\Service\Config\Debug;

use Mollie\Payment\Service\Config\Debug\OrderEventsCollector;
use Mollie\Payment\Service\OrderEvent\OrderEventErrorStorage;
use Mollie\Payment\Service\OrderEvent\OrderEventStorage;
use Mollie\Payment\Test\Integration\IntegrationTestCase;
use Mollie\Payment\Test\Integration\Service\OrderEvent\ClearsRecordedOrderEvents;

class OrderEventsCollectorTest extends IntegrationTestCase
{
    use ClearsRecordedOrderEvents;

    private const ORDER_ID = 987655;

    public function testExportsTheEventsAsJsonLinesWithTheNewestFirst(): void
    {
        $this->givenAnEvent('webhook_received', '2026-11-30 10:00:00', 100);
        $this->givenAnEvent('processing_finished', '2026-11-30 10:00:00', 200);

        $files = $this->objectManager->create(OrderEventsCollector::class)->collect();

        $lines = array_values(array_filter(
            array_map(
                fn (string $line): array => json_decode($line, true),
                explode("\n", trim($files[OrderEventsCollector::FILENAME])),
            ),
            fn (array $line): bool => $line['order_id'] === self::ORDER_ID,
        ));
        $this->assertSame(['processing_finished', 'webhook_received'], array_column($lines, 'type'));
        $this->assertSame('2026-11-30T10:00:00.000200+00:00', $lines[0]['timestamp']);
        $this->assertSame(['transaction_id' => 'tr_exported'], $lines[0]['context']);
    }

    public function testExportsTheTechnicalDetailsOfFailedSteps(): void
    {
        $this->objectManager->get(OrderEventErrorStorage::class)
            ->store(self::ORDER_ID, 'ab12cd34', '{"exception":"RuntimeException","frames":["A::b:1"]}');

        $files = $this->objectManager->create(OrderEventsCollector::class)->collect();

        $line = json_decode(explode("\n", $files[OrderEventsCollector::ERRORS_FILENAME])[0], true);
        $this->assertSame(self::ORDER_ID, $line['order_id']);
        $this->assertSame('ab12cd34', $line['run_id']);
        $this->assertSame(['A::b:1'], $line['details']['frames']);
    }

    private function givenAnEvent(string $type, string $createdAt, int $microseconds): void
    {
        $this->objectManager->get(OrderEventStorage::class)->record([
            'order_id' => self::ORDER_ID,
            'type' => $type,
            'context' => json_encode(['transaction_id' => 'tr_exported']),
            'created_at' => $createdAt,
            'microseconds' => $microseconds,
        ]);
    }
}
