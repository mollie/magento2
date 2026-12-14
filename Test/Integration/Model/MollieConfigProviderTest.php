<?php
/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Test\Integration\Model;

use Magento\Quote\Api\Data\CartInterface;
use Magento\Quote\Model\Quote;
use Mollie\Api\Fake\FakeResponseLoader;
use Mollie\Api\Fake\MockResponse;
use Mollie\Api\Http\Data\Money;
use Mollie\Api\Http\PendingRequest;
use Mollie\Api\Http\Requests\GetEnabledMethodsRequest;
use Mollie\Api\MollieApiClient;
use Mollie\Payment\Config;
use Mollie\Payment\Helper\General;
use Mollie\Payment\Model\MollieConfigProvider;
use Mollie\Payment\Test\Fakes\Service\Mollie\FakeMollieApiClient;
use Mollie\Payment\Test\Integration\IntegrationTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class MollieConfigProviderTest extends IntegrationTestCase
{
    /**
     * @magentoConfigFixture default_store payment/mollie_general/enabled 1
     * @magentoConfigFixture default_store payment/mollie_general/apikey_test test_TEST_API_KEY_THAT_IS_LONG_ENOUGH
     * @magentoConfigFixture default_store payment/mollie_general/type test
     *
     * @magentoConfigFixture default_store payment/mollie_methods_ideal/active 1
     * @magentoConfigFixture default_store payment/mollie_methods_kbc/active 1
     * @magentoConfigFixture default_store payment/mollie_methods_giftcard/active 1
     */
    public function testGetConfig(): void
    {
        $mollieHelperMock = $this->createMock(General::class);
        $mollieHelperMock->method('getApiKey')->willReturn('test_TEST_API_KEY_THAT_IS_LONG_ENOUGH');

        /** @var MollieConfigProvider $instance */
        $instance = $this->objectManager->create(MollieConfigProvider::class, [
            'mollieHelper' => $mollieHelperMock,
        ]);

        $result = $instance->getConfig();

        //        $this->assertArrayHasKey('mollie_methods_kbc', $result['payment']['issuersListType']);
        //        $this->assertArrayHasKey('mollie_methods_giftcard', $result['payment']['issuersListType']);

        $this->assertArrayHasKey('mollie_methods_applepay', $result['payment']['image']);
        $this->assertArrayHasKey('mollie_methods_alma', $result['payment']['image']);
        $this->assertArrayHasKey('mollie_methods_bancomatpay', $result['payment']['image']);
        $this->assertArrayHasKey('mollie_methods_bancontact', $result['payment']['image']);
        $this->assertArrayHasKey('mollie_methods_banktransfer', $result['payment']['image']);
        $this->assertArrayHasKey('mollie_methods_belfius', $result['payment']['image']);
        $this->assertArrayHasKey('mollie_methods_billie', $result['payment']['image']);
        $this->assertArrayHasKey('mollie_methods_billink', $result['payment']['image']);
        $this->assertArrayHasKey('mollie_methods_bizum', $result['payment']['image']);
        $this->assertArrayHasKey('mollie_methods_blik', $result['payment']['image']);
        $this->assertArrayHasKey('mollie_methods_creditcard', $result['payment']['image']);
        $this->assertArrayHasKey('mollie_methods_directdebit', $result['payment']['image']);
        $this->assertArrayHasKey('mollie_methods_eps', $result['payment']['image']);
        $this->assertArrayHasKey('mollie_methods_giftcard', $result['payment']['image']);
        $this->assertArrayHasKey('mollie_methods_googlepay', $result['payment']['image']);
        $this->assertArrayHasKey('mollie_methods_ideal', $result['payment']['image']);
        $this->assertArrayHasKey('mollie_methods_in3', $result['payment']['image']);
        $this->assertArrayHasKey('mollie_methods_kbc', $result['payment']['image']);
        $this->assertArrayHasKey('mollie_methods_klarna', $result['payment']['image']);
        $this->assertArrayHasKey('mollie_methods_mbway', $result['payment']['image']);
        $this->assertArrayHasKey('mollie_methods_mobilepay', $result['payment']['image']);
        $this->assertArrayHasKey('mollie_methods_multibanco', $result['payment']['image']);
        $this->assertArrayHasKey('mollie_methods_mybank', $result['payment']['image']);
        $this->assertArrayHasKey('mollie_methods_paybybank', $result['payment']['image']);
        $this->assertArrayHasKey('mollie_methods_paypal', $result['payment']['image']);
        $this->assertArrayHasKey('mollie_methods_paysafecard', $result['payment']['image']);
        $this->assertArrayHasKey('mollie_methods_pointofsale', $result['payment']['image']);
        $this->assertArrayHasKey('mollie_methods_payconiq', $result['payment']['image']);
        $this->assertArrayHasKey('mollie_methods_przelewy24', $result['payment']['image']);
        $this->assertArrayHasKey('mollie_methods_riverty', $result['payment']['image']);
        $this->assertArrayHasKey('mollie_methods_satispay', $result['payment']['image']);
        $this->assertArrayHasKey('mollie_methods_sofort', $result['payment']['image']);
        $this->assertArrayHasKey('mollie_methods_swish', $result['payment']['image']);
        $this->assertArrayHasKey('mollie_methods_twint', $result['payment']['image']);
        $this->assertArrayHasKey('mollie_methods_vipps', $result['payment']['image']);
        $this->assertArrayHasKey('mollie_methods_voucher', $result['payment']['image']);
        $this->assertArrayHasKey('mollie_methods_wero', $result['payment']['image']);

        //        $this->assertEquals([], $result['payment']['issuers']['mollie_methods_kbc']);
        //        $this->assertEquals([], $result['payment']['issuers']['mollie_methods_giftcard']);
    }

    public function testConfigContainsTheUseComponentsValue(): void
    {
        $configMock = $this->createMock(Config::class);
        $useComponents = (bool) rand(0, 1);
        $configMock->method('isModuleEnabled')->willReturn(true);
        $configMock->method('creditcardUseComponents')->willReturn($useComponents);

        $api = new MollieApiClient();

        /** @var FakeMollieApiClient $fakeMollieApiClient */
        $fakeMollieApiClient = $this->objectManager->get(FakeMollieApiClient::class);
        $fakeMollieApiClient->setInstance($api);
        $this->objectManager->addSharedInstance($fakeMollieApiClient, \Mollie\Payment\Service\Mollie\MollieApiClient::class);

        /** @var MollieConfigProvider $instance */
        $instance = $this->objectManager->create(MollieConfigProvider::class, ['config' => $configMock]);
        $result = $instance->getConfig();

        $this->assertArrayHasKey('mollie', $result['payment']);
        $this->assertArrayHasKey('creditcard', $result['payment']['mollie']);
        $this->assertArrayHasKey('use_components', $result['payment']['mollie']['creditcard']);

        $this->assertSame($useComponents, $result['payment']['mollie']['creditcard']['use_components']);
    }

    public static function configContainsGeneralSettingsProvider(): array
    {
        return [
            ['testmode', 'isTestMode', (bool) rand(0, 1)],
            ['profile_id', 'getProfileId', 'ProfileId' . uniqid()],
        ];
    }

    /**
     * @dataProvider configContainsGeneralSettingsProvider
     */
    #[DataProvider('configContainsGeneralSettingsProvider')]
    public function testConfigContainsGeneralSettings(string $key, string $method, bool|string $expected): void
    {
        $configMock = $this->createMock(Config::class);
        $configMock->method('isModuleEnabled')->willReturn(true);
        $configMock->method($method)->willReturn($expected);

        /** @var MollieConfigProvider $instance */
        $instance = $this->objectManager->create(MollieConfigProvider::class, ['config' => $configMock]);
        $result = $instance->getConfig();

        $this->assertArrayHasKey('mollie', $result['payment']);
        $this->assertArrayHasKey($key, $result['payment']['mollie']);

        $this->assertSame($expected, $result['payment']['mollie'][$key]);
    }

    /**
     * @magentoConfigFixture default_store payment/mollie_general/enabled 1
     * @magentoConfigFixture default_store payment/mollie_general/locale nl_NL
     */
    public function testContainsTheLocale(): void
    {
        /** @var MollieConfigProvider $instance */
        $instance = $this->objectManager->create(MollieConfigProvider::class);
        $result = $instance->getConfig();

        $this->assertArrayHasKey('mollie', $result['payment']);
        $this->assertArrayHasKey('locale', $result['payment']['mollie']);

        $this->assertSame('nl_NL', $result['payment']['mollie']['locale']);
    }

    public function testForwardsTheQuoteAmountAndCurrencyToTheMethodsApi(): void
    {
        $client = MollieApiClient::fake([
            GetEnabledMethodsRequest::class => MockResponse::ok('method-list'),
        ]);

        /** @var FakeMollieApiClient $fakeMollieApiClient */
        $fakeMollieApiClient = $this->objectManager->get(FakeMollieApiClient::class);
        $fakeMollieApiClient->setInstance($client);
        $this->objectManager->addSharedInstance($fakeMollieApiClient, \Mollie\Payment\Service\Mollie\MollieApiClient::class);

        /** @var Quote $cart */
        $cart = $this->objectManager->create(CartInterface::class);
        $cart->setStoreId(1);
        $cart->setBaseCurrencyCode('PLN');
        $cart->setBaseGrandTotal(34.00);
        $cart->setQuoteCurrencyCode('PLN');
        $cart->setGrandTotal(34.00);
        $cart->getBillingAddress()->setCountryId('PL');

        /** @var MollieConfigProvider $instance */
        $instance = $this->objectManager->create(MollieConfigProvider::class);
        $instance->getActiveMethods($cart);

        $client->assertSent(function (PendingRequest $request): bool {
            $amount = $request->getRequest()->query()->all()['amount'] ?? null;

            return $amount instanceof Money
                && $amount->currency === 'PLN'
                && $amount->value === '34.00';
        });
    }

    public function testAsksTheMethodsApiForTheVippsAndMobilepayWallets(): void
    {
        $client = MollieApiClient::fake([
            GetEnabledMethodsRequest::class => MockResponse::ok('method-list'),
        ]);
        $this->useMollieApiClient($client);

        /** @var MollieConfigProvider $instance */
        $instance = $this->objectManager->create(MollieConfigProvider::class);
        $instance->getActiveMethods($this->cartInCurrency('NOK'));

        $client->assertSent(function (PendingRequest $request): bool {
            return $request->getRequest()->query()->all()['includeWallets'] === 'applepay,googlepay,vipps,mobilepay';
        });
    }

    public static function vippsCurrencies(): array
    {
        return [
            'norwegian krone is supported' => ['NOK', true],
            'euro is supported' => ['EUR', true],
            'swiss franc is not supported' => ['CHF', false],
            'polish zloty is not supported' => ['PLN', false],
        ];
    }

    /**
     * @dataProvider vippsCurrencies
     */
    #[DataProvider('vippsCurrencies')]
    public function testOnlyKeepsVippsForTheCurrenciesItSupports(string $currency, bool $isExpected): void
    {
        $this->useMollieApiClient(MollieApiClient::fake([
            GetEnabledMethodsRequest::class => MockResponse::ok(str_replace(
                '"creditcard"',
                '"vipps"',
                FakeResponseLoader::load('method-list'),
            )),
        ]));

        /** @var MollieConfigProvider $instance */
        $instance = $this->objectManager->create(MollieConfigProvider::class);
        $result = $instance->getActiveMethods($this->cartInCurrency($currency));

        $this->assertSame($isExpected, array_key_exists('mollie_methods_vipps', $result));
    }

    public function testWhenNoActiveMethodsAvailableTheResultIsAnEmptyArray(): void
    {
        $client = MollieApiClient::fake([
            GetEnabledMethodsRequest::class => MockResponse::ok('{}'),
        ]);

        /** @var FakeMollieApiClient $fakeMollieApiClient */
        $fakeMollieApiClient = $this->objectManager->get(FakeMollieApiClient::class);
        $fakeMollieApiClient->setInstance($client);
        $this->objectManager->addSharedInstance($fakeMollieApiClient, \Mollie\Payment\Service\Mollie\MollieApiClient::class);

        /** @var MollieConfigProvider $instance */
        $instance = $this->objectManager->create(MollieConfigProvider::class);
        $result = $instance->getActiveMethods();

        $this->assertTrue(is_array($result), 'We expect an array');
        $this->assertCount(0, $result);
    }

    private function useMollieApiClient(MollieApiClient $client): void
    {
        $this->loadFakeMollieApiClient()->setInstance($client);
    }

    private function cartInCurrency(string $currency): Quote
    {
        /** @var Quote $cart */
        $cart = $this->objectManager->create(CartInterface::class);
        $cart->setStoreId(1);
        $cart->setBaseCurrencyCode($currency);
        $cart->setBaseGrandTotal(34.00);
        $cart->setQuoteCurrencyCode($currency);
        $cart->setGrandTotal(34.00);
        $cart->getBillingAddress()->setCountryId('NO');

        return $cart;
    }
}
