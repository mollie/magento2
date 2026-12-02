<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Service\OrderEvent;

use Magento\Framework\Phrase;

enum OrderEventType: string
{
    case TransactionStarted = 'transaction_started';
    case TransactionStartFailed = 'transaction_start_failed';
    case CustomerRedirected = 'customer_redirected';
    case CustomerReturned = 'customer_returned';
    case WebhookReceived = 'webhook_received';
    case QueuePublished = 'queue_published';
    case ProcessingStarted = 'processing_started';
    case ProcessingFinished = 'processing_finished';
    case ProcessingFailed = 'processing_failed';
    case InvoicePaid = 'invoice_paid';
    case OrderCanceled = 'order_canceled';
    case OrderLockFailed = 'order_lock_failed';
    case OrderSaveFailed = 'order_save_failed';

    public function isFailure(): bool
    {
        return in_array($this, [
            self::TransactionStartFailed,
            self::ProcessingFailed,
            self::OrderLockFailed,
            self::OrderSaveFailed,
        ], true);
    }

    public function label(): Phrase
    {
        return match ($this) {
            self::TransactionStarted => __('Payment created at Mollie'),
            self::TransactionStartFailed => __('Creating the payment at Mollie'),
            self::CustomerRedirected => __('Customer sent to the Mollie payment page'),
            self::CustomerReturned => __('Customer returned to the shop'),
            self::WebhookReceived => __('Webhook received from Mollie'),
            self::QueuePublished => __('Payment update queued for processing'),
            self::ProcessingStarted => __('Started processing the payment status'),
            self::ProcessingFinished => __('Finished processing the payment status'),
            self::ProcessingFailed => __('Processing the payment status'),
            self::InvoicePaid => __('Invoice paid'),
            self::OrderCanceled => __('Order canceled'),
            self::OrderLockFailed => __('Getting exclusive access to the order'),
            self::OrderSaveFailed => __('Saving the order after processing'),
        };
    }
}
