<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Test\Integration\Plugin\Quote\Api;

use Magento\Payment\Model\MethodInterface;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Api\PaymentMethodManagementInterface;
use Magento\Quote\Model\Quote;
use Mollie\Api\Fake\MockResponse;
use Mollie\Api\Http\Requests\GetEnabledMethodsRequest;
use Mollie\Api\MollieApiClient;
use Mollie\Payment\Model\Methods\Bancontact;
use Mollie\Payment\Model\Methods\GooglePay;
use Mollie\Payment\Model\Methods\Ideal;
use Mollie\Payment\Model\Methods\Vipps;
use Mollie\Payment\Model\MollieConfigProvider;
use Mollie\Payment\Plugin\Quote\Api\PaymentMethodManagementPlugin;
use Mollie\Payment\Test\Integration\IntegrationTestCase;

class PaymentMethodManagementPluginTest extends IntegrationTestCase
{
    private const QUOTE_RESERVED_ORDER_ID = 'test01';
    private const NORWEGIAN_KRONE = 'NOK';
    private const EURO = 'EUR';

    /**
     * @magentoDataFixture Magento/Sales/_files/quote.php
     * @magentoConfigFixture default_store payment/mollie_general/enable_methods_api 1
     */
    public function testKeepsVippsForANorwegianKroneCartWhenTheMethodsApiDoesNotReturnIt(): void
    {
        $this->givenTheMethodsApiReturnsIdealAndCreditcardOnly();
        $cart = $this->loadCartInCurrency(self::NORWEGIAN_KRONE);

        $result = $this->filteredMethodCodes($cart, [Ideal::class, Vipps::class]);

        $this->assertSame([Ideal::CODE, Vipps::CODE], $result);
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/quote.php
     * @magentoConfigFixture default_store payment/mollie_general/enable_methods_api 1
     */
    public function testRemovesVippsForACartInAnotherCurrency(): void
    {
        $this->givenTheMethodsApiReturnsIdealAndCreditcardOnly();
        $cart = $this->loadCartInCurrency(self::EURO);

        $result = $this->filteredMethodCodes($cart, [Ideal::class, Vipps::class]);

        $this->assertSame([Ideal::CODE], $result);
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/quote.php
     * @magentoConfigFixture default_store payment/mollie_general/enable_methods_api 1
     */
    public function testKeepsGooglePayWhenTheMethodsApiDoesNotReturnIt(): void
    {
        $this->givenTheMethodsApiReturnsIdealAndCreditcardOnly();
        $cart = $this->loadCartInCurrency(self::EURO);

        $result = $this->filteredMethodCodes($cart, [Ideal::class, GooglePay::class]);

        $this->assertSame([Ideal::CODE, GooglePay::CODE], $result);
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/quote.php
     * @magentoConfigFixture default_store payment/mollie_general/enable_methods_api 1
     */
    public function testRemovesMethodsTheMethodsApiDoesNotReturn(): void
    {
        $this->givenTheMethodsApiReturnsIdealAndCreditcardOnly();
        $cart = $this->loadCartInCurrency(self::EURO);

        $result = $this->filteredMethodCodes($cart, [Ideal::class, Bancontact::class]);

        $this->assertSame([Ideal::CODE], $result);
    }

    public function testVippsIsDisabledByDefault(): void
    {
        $instance = $this->objectManager->create(Vipps::class);

        $result = $instance->getConfigData('active');

        $this->assertSame('0', $result);
    }

    private function givenTheMethodsApiReturnsIdealAndCreditcardOnly(): void
    {
        $this->loadFakeMollieApiClient()->setInstance(MollieApiClient::fake([
            GetEnabledMethodsRequest::class => MockResponse::ok('method-list'),
        ]));
    }

    private function loadCartInCurrency(string $currencyCode): Quote
    {
        /** @var Quote $fixtureCart */
        $fixtureCart = $this->objectManager->create(Quote::class);
        $fixtureCart->load(self::QUOTE_RESERVED_ORDER_ID, 'reserved_order_id');

        /** @var Quote $cart */
        $cart = $this->objectManager->get(CartRepositoryInterface::class)->get((int) $fixtureCart->getId());
        $cart->setBaseCurrencyCode($currencyCode);
        $cart->setQuoteCurrencyCode($currencyCode);

        return $cart;
    }

    /**
     * @param list<class-string<MethodInterface>> $methodClasses
     * @return list<string>
     */
    private function filteredMethodCodes(Quote $cart, array $methodClasses): array
    {
        /** @var PaymentMethodManagementPlugin $instance */
        $instance = $this->objectManager->create(PaymentMethodManagementPlugin::class, [
            'mollieConfigProvider' => $this->objectManager->create(MollieConfigProvider::class),
        ]);

        $result = $instance->afterGetList(
            $this->objectManager->create(PaymentMethodManagementInterface::class),
            array_map(fn(string $class): MethodInterface => $this->objectManager->create($class), $methodClasses),
            $cart->getId(),
        );

        return array_values(array_map(fn(MethodInterface $method): string => $method->getCode(), $result));
    }
}
