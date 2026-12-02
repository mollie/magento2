<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Service\OrderEvent;

enum MessageSeverity: string
{
    case Success = 'success';
    case Warning = 'warning';
    case Notice = 'notice';
    case Error = 'error';
}
