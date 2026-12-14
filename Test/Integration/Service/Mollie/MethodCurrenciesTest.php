<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Test\Integration\Service\Mollie;

use Mollie\Payment\Service\Mollie\MethodCurrencies;
use Mollie\Payment\Test\Integration\IntegrationTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class MethodCurrenciesTest extends IntegrationTestCase
{
    public static function methodsAndCurrencies(): array
    {
        return [
            'vipps in norwegian krone' => ['vipps', 'NOK', true],
            'vipps in euro' => ['vipps', 'EUR', true],
            'vipps in swiss franc' => ['vipps', 'CHF', false],
            'mobilepay in danish krone' => ['mobilepay', 'DKK', true],
            'mobilepay in polish zloty' => ['mobilepay', 'PLN', false],
            'unrestricted method in swiss franc' => ['ideal', 'CHF', true],
            'vipps without a known currency' => ['vipps', null, true],
        ];
    }

    /**
     * @dataProvider methodsAndCurrencies
     */
    #[DataProvider('methodsAndCurrencies')]
    public function testReportsWhetherTheMethodSupportsTheCurrency(
        string $methodId,
        ?string $currency,
        bool $isExpected,
    ): void {
        $instance = $this->objectManager->create(MethodCurrencies::class);

        $result = $instance->isSupported($methodId, $currency);

        $this->assertSame($isExpected, $result);
    }
}
