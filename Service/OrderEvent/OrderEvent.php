<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Service\OrderEvent;

use DateTimeImmutable;
use DateTimeZone;
use Magento\Framework\Phrase;

class OrderEvent
{
    /**
     * @param array<string, bool|float|int|string> $context
     */
    public function __construct(
        public readonly string $type,
        public readonly string $createdAt,
        public readonly int $microseconds,
        public readonly string $origin,
        public readonly ?int $processId,
        public readonly array $context,
        public readonly bool $isRolledBack,
        public readonly int $repeatCount = 1,
        public readonly ?string $lastSeenAt = null,
        public readonly ?string $runId = null,
        public readonly int $transactionLevel = 0,
    ) {
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        $context = json_decode((string) ($row['context'] ?? ''), true);

        return new self(
            (string) $row['type'],
            (string) $row['created_at'],
            (int) $row['microseconds'],
            (string) ($row['origin'] ?? ''),
            isset($row['process_id']) ? (int) $row['process_id'] : null,
            is_array($context) ? $context : [],
            false,
            (int) ($row['repeat_count'] ?? 1),
            isset($row['last_seen_at']) ? (string) $row['last_seen_at'] : null,
            isset($row['run_id']) ? (string) $row['run_id'] : null,
            (int) ($row['transaction_level'] ?? 0),
        );
    }

    public function asRolledBack(): self
    {
        return new self(
            $this->type,
            $this->createdAt,
            $this->microseconds,
            $this->origin,
            $this->processId,
            $this->context,
            true,
            $this->repeatCount,
            $this->lastSeenAt,
            $this->runId,
            $this->transactionLevel,
        );
    }

    public function label(): Phrase
    {
        return OrderEventType::tryFrom($this->type)?->label() ?? __($this->type);
    }

    public function timestamp(): string
    {
        return (new DateTimeImmutable($this->createdAt, new DateTimeZone('UTC')))
            ->format('Y-m-d\TH:i:s') . sprintf('.%06d+00:00', $this->microseconds);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'timestamp' => $this->timestamp(),
            'type' => $this->type,
            'origin' => $this->origin,
            'process_id' => $this->processId,
            'context' => $this->context,
            'transaction_level' => $this->transactionLevel,
            'repeat_count' => $this->repeatCount,
            'last_seen_at' => $this->lastSeenAt,
            'run_id' => $this->runId,
        ];
    }
}
