<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Service\OrderEvent;

use Magento\Framework\DB\Adapter\DeadlockException;
use Magento\Framework\DB\Adapter\LockWaitException;
use Magento\Framework\Phrase;
use Mollie\Api\Exceptions\ApiException;
use Mollie\Api\Exceptions\InvalidAuthenticationException;
use Mollie\Api\Exceptions\MissingAuthenticationException;
use Mollie\Api\Exceptions\NetworkRequestException;
use Mollie\Api\Exceptions\ServerException;
use Mollie\Payment\Exceptions\OrderLockUnavailable;
use Throwable;

enum FailureCause: string
{
    case InvalidApiKey = 'invalid_api_key';
    case PaymentNotFound = 'payment_not_found';
    case Rejected = 'rejected';
    case Unreachable = 'unreachable';
    case OrderLocked = 'order_locked';
    case InvoiceFailed = 'invoice_failed';
    case Unknown = 'unknown';

    private const HTTP_UNAUTHORIZED = 401;

    private const HTTP_NOT_FOUND = 404;

    private const HTTP_GONE = 410;

    private const HTTP_UNPROCESSABLE = 422;

    private const HTTP_SERVER_ERROR = 500;

    private const INVOICE_CLASS = 'Magento\\Sales\\Model\\Order\\Invoice';

    private const INVOICE_SERVICE_CLASS = 'Magento\\Sales\\Model\\Service\\InvoiceService';

    private const CAPTURE_METHOD = 'registerCaptureNotification';

    private const INVALID_AUTHORIZATION = 'Invalid Authorization header';

    public static function of(Throwable $throwable): self
    {
        if ($throwable instanceof OrderLockUnavailable
            || $throwable instanceof DeadlockException
            || $throwable instanceof LockWaitException
        ) {
            return self::OrderLocked;
        }

        if ($throwable instanceof InvalidAuthenticationException
            || $throwable instanceof MissingAuthenticationException
        ) {
            return self::InvalidApiKey;
        }

        if ($throwable instanceof ApiException) {
            return str_contains($throwable->getPlainMessage(), self::INVALID_AUTHORIZATION)
                ? self::InvalidApiKey
                : self::ofStatus($throwable->getCode());
        }

        if ($throwable instanceof NetworkRequestException || $throwable instanceof ServerException) {
            return self::Unreachable;
        }

        return self::happenedWhileInvoicing($throwable) ? self::InvoiceFailed : self::Unknown;
    }

    public function explanation(): Phrase
    {
        return match ($this) {
            self::InvalidApiKey => __('Mollie rejected the API key for this store.'),
            self::PaymentNotFound => __('Mollie does not know this payment.'),
            self::Rejected => __(
                'Mollie rejected the payment details, for example the amount or the payment method.',
            ),
            self::Unreachable => __('Mollie could not be reached or did not answer in time.'),
            self::OrderLocked => __('Another process was updating this order at the same moment.'),
            self::InvoiceFailed => __('Magento could not create or pay the invoice for this order.'),
            self::Unknown => __('An unexpected error stopped this step.'),
        };
    }

    public function nextStep(): Phrase
    {
        return match ($this) {
            self::InvalidApiKey => __('Check the API key under Stores > Configuration > Mollie > General.'),
            self::PaymentNotFound => __(
                'Check that the API key and the mode (test or live) of this store are the ones the order was '
                . 'placed with.',
            ),
            self::Rejected => __(
                'Read the message from Mollie above. The customer can try again or pick another method.',
            ),
            self::Unreachable => __(
                'This usually solves itself. Use Fetch Status on the Information tab of this order to try again.',
            ),
            self::OrderLocked => __(
                'This usually solves itself: Mollie sends the webhook again. If the order stays unchanged, use '
                . 'Fetch Status on the Information tab of this order.',
            ),
            self::InvoiceFailed => __(
                'Use Fetch Status on the Information tab of this order to try again. If it keeps failing, send '
                . 'the debug information (Developer Settings) to support.',
            ),
            self::Unknown => __(
                'Send the debug information (Stores > Configuration > Mollie > Developer Settings) to support.',
            ),
        };
    }

    private static function ofStatus(int $status): self
    {
        return match (true) {
            $status === self::HTTP_UNAUTHORIZED => self::InvalidApiKey,
            $status === self::HTTP_NOT_FOUND, $status === self::HTTP_GONE => self::PaymentNotFound,
            $status === self::HTTP_UNPROCESSABLE => self::Rejected,
            $status >= self::HTTP_SERVER_ERROR => self::Unreachable,
            default => self::Unknown,
        };
    }

    private static function happenedWhileInvoicing(Throwable $throwable): bool
    {
        return array_filter(
            $throwable->getTrace(),
            fn (array $frame): bool => str_starts_with((string) ($frame['class'] ?? ''), self::INVOICE_CLASS)
                || ($frame['class'] ?? '') === self::INVOICE_SERVICE_CLASS
                || $frame['function'] === self::CAPTURE_METHOD,
        ) !== [];
    }
}
