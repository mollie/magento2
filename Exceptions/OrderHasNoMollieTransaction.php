<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Exceptions;

use Magento\Framework\Exception\LocalizedException;

class OrderHasNoMollieTransaction extends LocalizedException
{
}
