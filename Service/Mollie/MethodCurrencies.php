<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Service\Mollie;

class MethodCurrencies
{
    private const NORDIC_WALLET_CURRENCIES = ['EUR', 'GBP', 'DKK', 'NOK', 'SEK', 'USD'];

    private const SUPPORTED_CURRENCIES = [
        Wallets::VIPPS => self::NORDIC_WALLET_CURRENCIES,
        Wallets::MOBILEPAY => self::NORDIC_WALLET_CURRENCIES,
    ];

    public function isSupported(string $methodId, ?string $currency): bool
    {
        if ($currency === null || !array_key_exists($methodId, self::SUPPORTED_CURRENCIES)) {
            return true;
        }

        return in_array($currency, self::SUPPORTED_CURRENCIES[$methodId], true);
    }
}
