<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Service\Mollie;

use Mollie\Api\Types\MethodQuery;

class Wallets
{
    public const VIPPS = 'vipps';
    public const MOBILEPAY = 'mobilepay';

    public const SUPPORTED = [
        MethodQuery::WALLET_APPLEPAY,
        MethodQuery::WALLET_GOOGLEPAY,
        self::VIPPS,
        self::MOBILEPAY,
    ];
}
