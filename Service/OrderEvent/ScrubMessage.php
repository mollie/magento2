<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Service\OrderEvent;

class ScrubMessage
{
    private const REMOVED = '[removed]';

    private const SECRET_NAME = '[\\w-]*(?:token|secret|key)[\\w-]*';

    private const REPLACEMENTS = [
        '/Request body:.*$/s' => 'Request body: ' . self::REMOVED,
        '#(https?:(?:\\\\?/){2}[^\\s"\'?]+)\\?[^\\s"\']*#i' => '$1?' . self::REMOVED,
        '/"(' . self::SECRET_NAME . ')"\\s*:\\s*"[^"]*"/i' => '"$1":"' . self::REMOVED . '"',
        '/\\b(' . self::SECRET_NAME . ')=[^&\\s"\']+/i' => '$1=' . self::REMOVED,
        '#\\b(' . self::SECRET_NAME . ')((?:\\\\?/)+)[A-Za-z0-9_-]{8,}#i' => '$1$2' . self::REMOVED,
        '/[A-Z0-9._%+-]+@[A-Z0-9.-]+\\.[A-Z]{2,}/i' => self::REMOVED,
    ];

    public function execute(string $message): string
    {
        return (string) preg_replace(array_keys(self::REPLACEMENTS), array_values(self::REPLACEMENTS), $message);
    }
}
