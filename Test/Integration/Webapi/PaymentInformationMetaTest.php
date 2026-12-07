<?php
/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Test\Integration\Webapi;

use Mollie\Payment\Api\Data\MethodMetaInterface;
use Mollie\Payment\Service\Mollie\PaymentMethods;
use Mollie\Payment\Test\Fakes\Service\Mollie\AvailableTerminalsFake;
use Mollie\Payment\Test\Fakes\Service\Mollie\GetIssuersFake;
use Mollie\Payment\Test\Integration\IntegrationTestCase;
use Mollie\Payment\Webapi\PaymentInformationMeta;

class PaymentInformationMetaTest extends IntegrationTestCase
{
    private const KBC_ISSUER = [
        'id' => 'kbc',
        'name' => 'KBC',
        'image' => [
            'size1x' => 'kbc.png',
            'size2x' => 'kbc@2x.png',
            'svg' => 'kbc.svg',
        ],
    ];

    /**
     * @magentoConfigFixture default_store payment/mollie_methods_pointofsale/active 1
     */
    public function testDoesNotRequestIssuersForPointOfSale(): void
    {
        $getIssuers = $this->objectManager->create(GetIssuersFake::class);
        $instance = $this->createInstance($getIssuers);

        $instance->getPaymentMethodsMeta();

        $this->assertNotContains('mollie_methods_pointofsale', $getIssuers->getRequestedMethods());
    }

    /**
     * @magentoConfigFixture default_store payment/mollie_methods_kbc/active 1
     * @magentoConfigFixture default_store payment/mollie_methods_giftcard/active 1
     * @magentoConfigFixture default_store payment/mollie_methods_voucher/active 1
     */
    public function testOnlyRequestsIssuersForTheMethodsThatHaveIssuers(): void
    {
        $getIssuers = $this->objectManager->create(GetIssuersFake::class);
        $instance = $this->createInstance($getIssuers);

        $instance->getPaymentMethodsMeta();

        $this->assertSame(
            ['mollie_methods_giftcard', 'mollie_methods_kbc', 'mollie_methods_voucher'],
            $getIssuers->getRequestedMethods(),
        );
    }

    /**
     * @magentoConfigFixture default_store payment/mollie_methods_kbc/active 0
     * @magentoConfigFixture default_store payment/mollie_methods_giftcard/active 1
     * @magentoConfigFixture default_store payment/mollie_methods_voucher/active 0
     */
    public function testDoesNotRequestIssuersForInactiveMethods(): void
    {
        $getIssuers = $this->objectManager->create(GetIssuersFake::class);
        $instance = $this->createInstance($getIssuers);

        $instance->getPaymentMethodsMeta();

        $this->assertSame(['mollie_methods_giftcard'], $getIssuers->getRequestedMethods());
    }

    /**
     * @magentoConfigFixture default_store payment/mollie_methods_kbc/active 1
     */
    public function testReturnsTheIssuersForMethodsThatHaveIssuers(): void
    {
        $getIssuers = $this->objectManager->create(GetIssuersFake::class);
        $getIssuers->withIssuers('mollie_methods_kbc', [self::KBC_ISSUER]);
        $instance = $this->createInstance($getIssuers);

        $meta = $this->findByCode($instance->getPaymentMethodsMeta(), 'mollie_methods_kbc');

        $this->assertCount(1, $meta->getIssuers());
        $this->assertSame('kbc', $meta->getIssuers()[0]->getId());
    }

    public function testReturnsEveryPaymentMethodWithoutIssuersWhenNoneAreAvailable(): void
    {
        $instance = $this->createInstance($this->objectManager->create(GetIssuersFake::class));

        $result = $instance->getPaymentMethodsMeta();

        $this->assertSame(PaymentMethods::METHODS, array_keys($result));
        $this->assertSame([], $this->findByCode($result, 'mollie_methods_pointofsale')->getIssuers());
    }

    private function createInstance(GetIssuersFake $getIssuers): PaymentInformationMeta
    {
        return $this->objectManager->create(PaymentInformationMeta::class, [
            'getIssuers' => $getIssuers,
            'availableTerminals' => $this->objectManager->create(AvailableTerminalsFake::class),
        ]);
    }

    /**
     * @param array<string, MethodMetaInterface> $meta
     */
    private function findByCode(array $meta, string $code): MethodMetaInterface
    {
        return $meta[$code];
    }
}
