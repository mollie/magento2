<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Service\OrderEvent;

use Magento\Framework\Phrase;

enum OriginKind
{
    case MollieWebhook;
    case AdminFetchStatus;
    case Admin;
    case Checkout;
    case ShopApi;
    case Queue;
    case Cron;
    case CommandLine;
    case WebRequest;
    case Unknown;

    private const PATTERNS = [
        '#/mollie/(checkout|express)/webhook#' => self::MollieWebhook,
        '#/mollie/action/fetchOrderStatus#i' => self::AdminFetchStatus,
        '#/(mollie/(action|order|reminder|log)|sales/|order_|adminhtml/)#' => self::Admin,
        '#/(rest|graphql)(/|$)#' => self::ShopApi,
        '#/(mollie|checkout)/#' => self::Checkout,
        '#^cli: queue:consumers:start#' => self::Queue,
        '#^cli: cron:run#' => self::Cron,
        '#^cli: #' => self::CommandLine,
        '#^[A-Z]+ /#' => self::WebRequest,
    ];

    public static function fromOrigin(string $origin): self
    {
        foreach (self::PATTERNS as $pattern => $kind) {
            if (preg_match($pattern, $origin) === 1) {
                return $kind;
            }
        }

        return self::Unknown;
    }

    public function label(): Phrase
    {
        return match ($this) {
            self::MollieWebhook => __('Mollie webhook'),
            self::AdminFetchStatus => __('Admin: Fetch Status'),
            self::Admin => __('Magento admin'),
            self::Checkout => __('Customer\'s browser (checkout)'),
            self::ShopApi => __('Shop API (checkout)'),
            self::Queue => __('Background queue'),
            self::Cron => __('Scheduled task (cron)'),
            self::CommandLine => __('Command line'),
            self::WebRequest => __('Web request'),
            self::Unknown => __('Unknown'),
        };
    }
}
