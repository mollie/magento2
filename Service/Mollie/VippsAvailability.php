<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Service\Mollie;

use Magento\Quote\Api\Data\CartInterface;
use Mollie\Payment\Helper\General;

class VippsAvailability
{
    private const SUPPORTED_CURRENCY = 'NOK';

    public function __construct(
        private General $mollieHelper
    ) {}

    public function isAvailable(CartInterface $cart): bool
    {
        return $this->mollieHelper->getOrderAmountByQuote($cart)['currency'] === self::SUPPORTED_CURRENCY;
    }
}
