<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Test\Fakes\Logger;

use Psr\Log\AbstractLogger;

class LoggerFake extends AbstractLogger
{
    /**
     * @var string[]
     */
    private array $messages = [];

    public function log($level, $message, array $context = []): void
    {
        $this->messages[] = $level . ': ' . $message;
    }

    /**
     * @return string[]
     */
    public function getMessages(): array
    {
        return $this->messages;
    }
}
