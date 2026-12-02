<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Service\Config\Debug;

use Mollie\Payment\Service\OrderEvent\OrderEvent;
use Mollie\Payment\Service\OrderEvent\OrderEventErrorStorage;
use Mollie\Payment\Service\OrderEvent\OrderEventStorage;

class OrderEventsCollector implements CollectorInterface
{
    public const FILENAME = 'order-events.jsonl';

    public const ERRORS_FILENAME = 'order-event-errors.jsonl';

    public const MAX_ROWS = 2000;

    public const MAX_ERROR_ROWS = 100;

    public function __construct(
        private readonly OrderEventStorage $storage,
        private readonly OrderEventErrorStorage $errorStorage,
    ) {
    }

    public function collect(): array
    {
        return [
            self::FILENAME => implode('', array_map(
                $this->toLine(...),
                $this->storage->newestFirst(self::MAX_ROWS),
            )),
            self::ERRORS_FILENAME => implode('', array_map(
                $this->toErrorLine(...),
                $this->errorStorage->newestFirst(self::MAX_ERROR_ROWS),
            )),
        ];
    }

    public function getReadmeDescription(): string
    {
        return "- " . self::FILENAME . "\n"
            . "  The " . self::MAX_ROWS . " most recent Mollie payment flow events of all orders together, newest\n"
            . "  first, one JSON object per line. Events are recorded while 'Record payment flow per order'\n"
            . "  (Developer Settings) is on. They hold the order ID, event type, UTC timestamp, request path\n"
            . "  or CLI command, process ID, run ID and Mollie identifiers. No customer data is included.\n"
            . "  Search mollie.log for 'run:<run_id>' to find the log lines of a step.\n"
            . "- " . self::ERRORS_FILENAME . "\n"
            . "  The " . self::MAX_ERROR_ROWS . " most recent technical details of failed steps: exception class,\n"
            . "  scrubbed message, up to 15 stack frames without arguments and the last Mollie log lines of\n"
            . "  that run.";
    }

    /**
     * @param array<string, mixed> $row
     */
    private function toLine(array $row): string
    {
        return json_encode(['order_id' => (int) $row['order_id']] + OrderEvent::fromRow($row)->toArray()) . "\n";
    }

    /**
     * @param array<string, mixed> $row
     */
    private function toErrorLine(array $row): string
    {
        return json_encode([
            'order_id' => (int) $row['order_id'],
            'run_id' => $row['run_id'],
            'created_at' => $row['created_at'],
            'details' => json_decode((string) $row['details'], true),
        ]) . "\n";
    }
}
