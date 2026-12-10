<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Test\Integration\Observer;

use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Message\MessageInterface;
use Mollie\Api\Fake\MockResponse;
use Mollie\Api\Http\Requests\GetEnabledMethodsRequest;
use Mollie\Api\MollieApiClient;
use Mollie\Payment\Observer\ConfigObserver;
use Mollie\Payment\Test\Integration\IntegrationTestCase;

class ConfigObserverTest extends IntegrationTestCase
{
    private const LIVE_MODE = 'live';

    /**
     * @magentoConfigFixture default_store payment/mollie_methods_vipps/active 1
     * @magentoConfigFixture default_store payment/mollie_methods_bancontact/active 1
     */
    public function testDoesNotReportVippsAsUnavailableWhenTheMethodsApiDoesNotReturnIt(): void
    {
        $this->givenTheMethodsApiReturnsIdealAndCreditcardOnly();
        $messageManager = $this->freshMessageManager();
        $instance = $this->objectManager->create(ConfigObserver::class, ['messageManager' => $messageManager]);

        $instance->validatePaymentMethods(1, self::LIVE_MODE);

        $result = $this->reportedUnavailableMethods($messageManager);
        $this->assertContains('Bancontact', $result);
        $this->assertNotContains('Vipps', $result);
    }

    private function givenTheMethodsApiReturnsIdealAndCreditcardOnly(): void
    {
        $this->loadFakeMollieApiClient()->setInstance(MollieApiClient::fake([
            GetEnabledMethodsRequest::class => MockResponse::ok('method-list'),
        ]));
    }

    private function freshMessageManager(): ManagerInterface
    {
        $messageManager = $this->objectManager->get(ManagerInterface::class);
        $messageManager->getMessages(true);

        return $messageManager;
    }

    /**
     * @return list<string>
     */
    private function reportedUnavailableMethods(ManagerInterface $messageManager): array
    {
        return array_values(array_merge([], ...array_map(
            fn(MessageInterface $message): array => array_map('strval', $message->getData()['methods'] ?? []),
            $messageManager->getMessages()->getItems(),
        )));
    }
}
