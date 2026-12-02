<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Service\OrderEvent;

use Magento\Sales\Api\Data\OrderInterface;

class IsPaidWithMollie
{
    private const METHOD_PREFIX = 'mollie_methods_';

    public function execute(OrderInterface $order): bool
    {
        return str_starts_with((string) $order->getPayment()?->getMethod(), self::METHOD_PREFIX);
    }
}
