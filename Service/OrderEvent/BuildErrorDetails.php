<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Service\OrderEvent;

use Throwable;

class BuildErrorDetails
{
    public const MAX_BYTES = 16384;

    private const MAX_FRAMES = 15;

    private const MAX_MESSAGE_BYTES = 2000;

    public function __construct(
        private readonly DescribeFailure $describeFailure,
    ) {
    }

    /**
     * @param string[] $logLines
     */
    public function execute(Throwable $throwable, array $logLines): string
    {
        return $this->encodeWithinLimit([
            'exception' => $throwable::class,
            'message' => substr($this->describeFailure->message($throwable), 0, self::MAX_MESSAGE_BYTES),
            'frames' => $this->frames($throwable),
            'log' => array_values($logLines),
            'is_truncated' => false,
        ]);
    }

    /**
     * @param array<string, mixed> $details
     */
    private function encodeWithinLimit(array $details): string
    {
        $encoded = $this->encode($details);
        if (strlen($encoded) <= self::MAX_BYTES) {
            return $encoded;
        }

        if ($details['log'] === []) {
            return $this->encode(['frames' => [], 'is_truncated' => true] + $details);
        }

        return $this->encodeWithinLimit(
            ['log' => array_slice($details['log'], 1), 'is_truncated' => true] + $details,
        );
    }

    /**
     * @param array<string, mixed> $details
     */
    private function encode(array $details): string
    {
        return (string) json_encode($details, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * @return string[]
     */
    private function frames(Throwable $throwable): array
    {
        return array_map(
            fn (array $frame): string => sprintf(
                '%s%s%s:%s',
                $frame['class'] ?? '',
                isset($frame['class']) ? '::' : '',
                $frame['function'],
                $frame['line'] ?? '?',
            ),
            array_slice($throwable->getTrace(), 0, self::MAX_FRAMES),
        );
    }
}
