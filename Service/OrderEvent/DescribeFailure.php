<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Service\OrderEvent;

use Mollie\Api\Exceptions\ApiException;
use Throwable;

class DescribeFailure
{
    public function __construct(
        private readonly ScrubMessage $scrubMessage,
    ) {
    }

    /**
     * @return array<string, int|string>
     */
    public function execute(Throwable $throwable): array
    {
        return [
            'cause' => FailureCause::of($throwable)->value,
            'exception' => $throwable::class,
            'exception_message' => $this->message($throwable),
        ] + $this->mollieError($throwable);
    }

    public function message(Throwable $throwable): string
    {
        return $this->scrubMessage->execute(
            $throwable instanceof ApiException ? $throwable->getPlainMessage() : $throwable->getMessage(),
        );
    }

    /**
     * @return array<string, int|string>
     */
    private function mollieError(Throwable $throwable): array
    {
        if (!$throwable instanceof ApiException) {
            return [];
        }

        $body = $throwable->getResponse()->json();

        return array_filter([
            'mollie_error_status' => $throwable->getCode(),
            'mollie_error_title' => $this->scrubMessage->execute((string) ($body->title ?? '')),
            'mollie_error_detail' => $this->scrubMessage->execute((string) ($body->detail ?? '')),
        ]);
    }
}
