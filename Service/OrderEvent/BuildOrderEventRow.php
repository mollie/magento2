<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Service\OrderEvent;

use DateTimeImmutable;
use DateTimeZone;
use Magento\Framework\App\ResourceConnection;

class BuildOrderEventRow
{
    private const ALLOWED_CONTEXT_KEYS = [
        'transaction_id',
        'method',
        'mollie_status',
        'amount',
        'currency',
        'type',
        'is_successful',
        'is_order_locked',
        'cause',
        'exception',
        'exception_message',
        'mollie_error_status',
        'mollie_error_title',
        'mollie_error_detail',
    ];

    private const NOT_PART_OF_THE_REPEAT_KEY = ['exception_message', 'mollie_error_title', 'mollie_error_detail'];

    private const NEVER_REPEATED = [OrderEventType::TransactionStarted, OrderEventType::InvoicePaid];

    private const MAX_VALUE_LENGTH = 255;

    private const ORDER_CONNECTION = 'sales';

    public function __construct(
        private readonly RequestOrigin $requestOrigin,
        private readonly CurrentRun $currentRun,
        private readonly ResourceConnection $resourceConnection,
    ) {
    }

    /**
     * @param array<string, mixed> $context
     * @return array<string, int|string|null>
     */
    public function execute(int $orderId, OrderEventType $type, array $context): array
    {
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $origin = $this->requestOrigin->get();
        $context = $this->allowedContext($context);

        return [
            'order_id' => $orderId,
            'type' => $type->value,
            'repeat_key' => $this->repeatKey($type, $origin, $context),
            'run_id' => $this->currentRun->id(),
            'origin' => $origin,
            'process_id' => getmypid() ?: null,
            'context' => json_encode($context, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE),
            'transaction_level' => $this->resourceConnection
                ->getConnection(self::ORDER_CONNECTION)
                ->getTransactionLevel(),
            'created_at' => $now->format('Y-m-d H:i:s'),
            'microseconds' => (int) $now->format('u'),
        ];
    }

    /**
     * @param array<string, bool|float|int|string> $context
     */
    private function repeatKey(OrderEventType $type, string $origin, array $context): ?string
    {
        if (in_array($type, self::NEVER_REPEATED, true)) {
            return null;
        }

        return sha1($origin . json_encode(
            array_diff_key($context, array_flip(self::NOT_PART_OF_THE_REPEAT_KEY)),
            JSON_INVALID_UTF8_SUBSTITUTE,
        ));
    }

    /**
     * @param array<string, mixed> $context
     * @return array<string, bool|float|int|string>
     */
    private function allowedContext(array $context): array
    {
        $allowed = array_filter(
            array_intersect_key($context, array_flip(self::ALLOWED_CONTEXT_KEYS)),
            is_scalar(...),
        );

        return array_map(
            fn (bool|float|int|string $value) => is_string($value)
                ? substr($value, 0, self::MAX_VALUE_LENGTH)
                : $value,
            $allowed,
        );
    }
}
