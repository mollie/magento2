<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Service\OrderEvent;

class CurrentRun
{
    public const MAX_LOG_LINES = 30;

    public const MAX_LOG_LINE_BYTES = 512;

    private const ID_BYTES = 4;

    private int $depth = 0;

    private ?string $id = null;

    /**
     * @var string[]
     */
    private array $logLines = [];

    public function start(): void
    {
        $this->depth++;
        if ($this->depth > 1) {
            return;
        }

        $this->id = bin2hex(random_bytes(self::ID_BYTES));
        $this->logLines = [];
    }

    public function end(): void
    {
        $this->depth = max(0, $this->depth - 1);
        if ($this->depth > 0) {
            return;
        }

        $this->id = null;
        $this->logLines = [];
    }

    public function id(): ?string
    {
        return $this->id;
    }

    public function logPrefix(): string
    {
        return $this->id === null ? '' : '[run:' . $this->id . '] ';
    }

    public function addLogLine(string $line): void
    {
        if ($this->id === null) {
            return;
        }

        $this->logLines[] = substr($line, 0, self::MAX_LOG_LINE_BYTES);
        if (count($this->logLines) > self::MAX_LOG_LINES) {
            array_shift($this->logLines);
        }
    }

    /**
     * @return string[]
     */
    public function logLines(): array
    {
        return $this->logLines;
    }
}
