<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Test\Fakes\Service\Config\Debug;

use Mollie\Payment\Service\Config\Debug\DebugBundleGenerator;

class DebugBundleGeneratorFake extends DebugBundleGenerator
{
    private int $generatedBundles = 0;

    public function generate(): string
    {
        $this->generatedBundles++;

        return parent::generate();
    }

    public function hasGeneratedBundle(): bool
    {
        return $this->generatedBundles > 0;
    }
}
