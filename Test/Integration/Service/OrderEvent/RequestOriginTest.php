<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Test\Integration\Service\OrderEvent;

use Magento\TestFramework\Request;
use Mollie\Payment\Service\OrderEvent\RequestOrigin;
use Mollie\Payment\Test\Integration\IntegrationTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class RequestOriginTest extends IntegrationTestCase
{
    public static function requestPathProvider(): array
    {
        return [
            'frontend path' => ['GET', '/mollie/checkout/process/', 'GET /mollie/checkout/process/'],
            'query string' => ['GET', '/mollie/checkout/process?payment_token=secret', 'GET /mollie/checkout/process'],
            'admin secret key' => [
                'POST',
                '/admin/sales/order/cancel/order_id/5/key/3f2a9c/',
                'POST /admin/sales/order/cancel/order_id/5/key/*/',
            ],
            'token in the path' => [
                'POST',
                '/rest/V1/guest-carts/kXq7Zb1PpTn0aMw4cJv9sLr2dYe6HgUi/payment-information',
                'POST /rest/V1/guest-carts/*/payment-information',
            ],
        ];
    }

    /**
     * @dataProvider requestPathProvider
     */
    #[DataProvider('requestPathProvider')]
    public function testDescribesAWebRequestWithoutSecrets(string $method, string $path, string $expected): void
    {
        $request = $this->objectManager->create(Request::class);
        $request->setMethod($method);
        $request->setPathInfo($path);

        $origin = $this->objectManager->create(RequestOrigin::class, ['request' => $request, 'sapi' => 'fpm-fcgi']);

        $this->assertSame($expected, $origin->get());
    }

    public static function commandProvider(): array
    {
        return [
            'consumer' => [
                ['bin/magento', 'queue:consumers:start', 'mollie.transaction.processor', '--max-messages=10'],
                'cli: queue:consumers:start mollie.transaction.processor',
            ],
            'cron' => [['bin/magento', 'cron:run', '--group=default'], 'cli: cron:run'],
            'arguments of other commands' => [
                ['bin/magento', 'admin:user:create', '--admin-email=someone@example.com'],
                'cli: admin:user:create',
            ],
            'no command' => [['vendor/bin/phpunit', '--filter=Something'], 'cli: unknown'],
        ];
    }

    /**
     * @dataProvider commandProvider
     */
    #[DataProvider('commandProvider')]
    public function testDescribesACommandWithoutItsArguments(array $arguments, string $expected): void
    {
        $origin = $this->objectManager->create(RequestOrigin::class, ['sapi' => 'cli', 'arguments' => $arguments]);

        $this->assertSame($expected, $origin->get());
    }
}
