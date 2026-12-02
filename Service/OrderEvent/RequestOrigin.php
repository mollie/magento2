<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Service\OrderEvent;

use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;

class RequestOrigin
{
    private const CLI_PREFIX = 'cli: ';

    private const UNKNOWN_COMMAND = 'unknown';

    private const CONSUMER_COMMAND = 'queue:consumers:start';

    private const COMMAND_PATTERN = '/^[a-z][a-z0-9:._-]*$/i';

    private const SECRET_KEY_SEGMENT = 'key';

    private const MAX_SEGMENT_LENGTH = 24;

    private const REDACTED = '*';

    private const MAX_LENGTH = 255;

    /**
     * @param string[]|null $arguments
     */
    public function __construct(
        private readonly RequestInterface $request,
        private readonly ?string $sapi = null,
        private readonly ?array $arguments = null,
    ) {
    }

    public function get(): string
    {
        return substr($this->isCli() ? $this->command() : $this->requestPath(), 0, self::MAX_LENGTH);
    }

    private function isCli(): bool
    {
        return ($this->sapi ?? PHP_SAPI) === 'cli';
    }

    private function command(): string
    {
        $arguments = $this->arguments ?? $this->serverArguments();
        $command = $this->commandPart($arguments[1] ?? null) ?? self::UNKNOWN_COMMAND;
        if ($command !== self::CONSUMER_COMMAND) {
            return self::CLI_PREFIX . $command;
        }

        return rtrim(self::CLI_PREFIX . $command . ' ' . $this->commandPart($arguments[2] ?? null));
    }

    /**
     * @return array<int, mixed>
     */
    private function serverArguments(): array
    {
        if (!$this->request instanceof Http) {
            return [];
        }

        return (array) $this->request->getServer('argv', []);
    }

    private function commandPart(mixed $argument): ?string
    {
        if (!is_string($argument) || preg_match(self::COMMAND_PATTERN, $argument) !== 1) {
            return null;
        }

        return $argument;
    }

    private function requestPath(): string
    {
        if (!$this->request instanceof Http) {
            return '';
        }

        return trim($this->request->getMethod() . ' ' . $this->redact((string) $this->request->getPathInfo()));
    }

    private function redact(string $path): string
    {
        $segments = explode('/', strtok($path, '?') ?: '');

        return implode('/', array_map(
            fn (string $segment, int $index): string => $this->isSensitive($segment, $segments[$index - 1] ?? '')
                ? self::REDACTED
                : $segment,
            $segments,
            array_keys($segments),
        ));
    }

    private function isSensitive(string $segment, string $previousSegment): bool
    {
        return $previousSegment === self::SECRET_KEY_SEGMENT || strlen($segment) > self::MAX_SEGMENT_LENGTH;
    }
}
