<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Test\Integration\Service\OrderEvent;

use Mollie\Payment\Service\OrderEvent\OriginKind;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class OriginKindTest extends TestCase
{
    public static function originProvider(): array
    {
        return [
            ['POST /mollie/checkout/webhook/', OriginKind::MollieWebhook],
            ['POST /mollie/express/webhook/', OriginKind::MollieWebhook],
            ['POST /admin/mollie/action/fetchOrderStatus/key/*/', OriginKind::AdminFetchStatus],
            ['POST /backoffice/sales/order/cancel/order_id/5/key/*/', OriginKind::Admin],
            ['POST /admin/mollie/action/markAsPaid/key/*/', OriginKind::Admin],
            ['GET /mollie/checkout/redirect/paymentToken/*', OriginKind::Checkout],
            ['GET /mollie/checkout/process/', OriginKind::Checkout],
            ['POST /rest/V1/guest-carts/*/payment-information', OriginKind::ShopApi],
            ['POST /graphql', OriginKind::ShopApi],
            ['POST /rest/V1/mollie/transaction/start', OriginKind::ShopApi],
            ['cli: queue:consumers:start mollie.transaction.processor', OriginKind::Queue],
            ['cli: cron:run', OriginKind::Cron],
            ['cli: mollie:something', OriginKind::CommandLine],
            ['GET /some/other/page', OriginKind::WebRequest],
            ['', OriginKind::Unknown],
        ];
    }

    /**
     * @dataProvider originProvider
     */
    #[DataProvider('originProvider')]
    public function testRecognizesWhereAStepRan(string $origin, OriginKind $expected): void
    {
        $this->assertSame($expected, OriginKind::fromOrigin($origin));
    }

    public function testHasAPlainLabelForEveryKind(): void
    {
        $labels = array_map(fn (OriginKind $kind): string => (string) $kind->label(), OriginKind::cases());

        $this->assertCount(count(OriginKind::cases()), array_unique($labels));
        $this->assertContains('Admin: Fetch Status', $labels);
        $this->assertContains('Background queue', $labels);
    }
}
