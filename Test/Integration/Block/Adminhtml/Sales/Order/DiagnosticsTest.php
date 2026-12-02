<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Test\Integration\Block\Adminhtml\Sales\Order;

use Magento\Framework\Acl\Builder;
use Magento\Framework\View\LayoutInterface;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Model\Order;
use Mollie\Payment\Block\Adminhtml\Sales\Order\Diagnostics;
use Mollie\Payment\Service\OrderEvent\OrderEventStorage;
use Mollie\Payment\Test\Integration\BackendControllerTestCase;
use Mollie\Payment\Test\Integration\Service\OrderEvent\ClearsRecordedOrderEvents;

/**
 * @magentoAppArea adminhtml
 */
class DiagnosticsTest extends BackendControllerTestCase
{
    use ClearsRecordedOrderEvents;

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoConfigFixture current_store payment/mollie_general/record_payment_flow 1
     */
    public function testExplainsWhyNothingWasRecordedWithoutSuggestingAFailure(): void
    {
        $html = $this->blockFor('mollie_methods_ideal')->toHtml();

        $this->assertStringContainsString('data-role="mollie-no-events"', $html);
        $this->assertStringContainsString('This does not mean something went wrong.', $html);
        $this->assertStringNotContainsString('data-role="mollie-recording-disabled"', $html);
        $this->assertStringNotContainsString('data-role="mollie-checklist"', $html);
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoConfigFixture current_store payment/mollie_general/record_payment_flow 0
     */
    public function testShowsOneMessageWithALinkToTheSettingWhenDebugModeIsOff(): void
    {
        $html = $this->blockFor('mollie_methods_ideal')->toHtml();

        $this->assertSame(1, substr_count($html, 'class="message message-notice" data-role="mollie-no-events"'));
        $this->assertStringNotContainsString('data-role="mollie-recording-disabled"', $html);
        $this->assertStringContainsString('Recording is off, so nothing was recorded for this order.', $html);
        $this->assertMatchesRegularExpression('#<a href="[^"]*section/mollie_developer_settings[^"]*">Record payment flow per order</a>#', $html);
        $this->assertStringContainsString('Developer Settings', $html);
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoConfigFixture current_store payment/mollie_general/record_payment_flow 0
     */
    public function testNamesTheSettingWithoutALinkWhenTheAdminMayNotChangeIt(): void
    {
        $this->_objectManager->get(Builder::class)->getAcl()
            ->deny($this->_auth->getUser()->getRoles(), 'Mollie_Payment::config');

        $html = $this->blockFor('mollie_methods_ideal')->toHtml();

        $this->assertStringContainsString('<strong>Record payment flow per order</strong>', $html);
        $this->assertStringNotContainsString('section/mollie_developer_settings', $html);
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testStartsWithAVerdictAndPutsTheLiveCheckBeforeTheTimeline(): void
    {
        $block = $this->blockFor('mollie_methods_ideal', 'paid');
        $this->givenAnEvent($block->getOrder(), 'webhook_received', 100, ['transaction_id' => 'tr_shown']);

        $html = $block->toHtml();

        $this->assertStringContainsString('class="message message-warning"', $html);
        $this->assertStringContainsString('Paid at Mollie, but Magento has not invoiced this order yet.', $html);
        $this->assertLessThan(strpos($html, 'mollie-order-diagnostics__summary'), strpos($html, 'mollie-verdict'));
        $this->assertLessThan(strpos($html, 'mollie-checklist'), strpos($html, 'mollie-check-status'));
        $this->assertStringContainsString('role="status" aria-live="polite"', $html);
        $this->assertStringContainsString('This only reads', $html);
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testShowsTheKeyStepsAndWarnsWhenRecordingStartedLater(): void
    {
        $block = $this->blockFor('mollie_methods_ideal');
        $this->givenAnEvent($block->getOrder(), 'webhook_received', 100, []);

        $html = $block->toHtml();

        $this->assertMatchesRegularExpression('#data-step="webhook_received"\s+data-recorded="1"#', $html);
        $this->assertMatchesRegularExpression('#data-step="transaction_started"\s+data-recorded="0"#', $html);
        $this->assertStringContainsString('Not recorded', $html);
        $this->assertStringContainsString('It does not have to mean that the step failed.', $html);
        $this->assertStringContainsString('data-role="mollie-recording-started-later"', $html);
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testShowsTheTimelineInPlainWordsAndKeepsTheRawDataInTheTechnicalDetails(): void
    {
        $block = $this->blockFor('mollie_methods_ideal');
        $this->givenAnEvent($block->getOrder(), 'processing_finished', 200, ['mollie_status' => 'paid']);
        $this->givenAnEvent($block->getOrder(), 'webhook_received', 100, ['transaction_id' => 'tr_shown']);

        $html = html_entity_decode($block->toHtml(), ENT_QUOTES | ENT_HTML5);
        $start = strpos($html, 'mollie-order-diagnostics__timeline');
        $timeline = substr($html, $start, strpos($html, 'data-role="mollie-technical-details"') - $start);
        $technical = substr($html, strpos($html, 'data-role="mollie-technical-details"'));

        $this->assertStringContainsString('#100000001', $html);
        $this->assertStringContainsString('Webhook received from Mollie', $timeline);
        $this->assertLessThan(
            strpos($timeline, 'Finished processing the payment status'),
            strpos($timeline, 'Webhook received from Mollie'),
        );
        $this->assertStringContainsString('<time datetime="2026-11-30T10:00:00.000100+00:00"', $timeline);
        $this->assertStringContainsString('Mollie webhook', $timeline);
        $this->assertStringContainsString('title="POST /mollie/checkout/webhook/"', $timeline);
        $this->assertStringNotContainsString('<code>POST /mollie/checkout/webhook/</code>', $timeline);
        $this->assertSame(0, substr_count($timeline, 'tr_shown'));
        $this->assertStringContainsString('<code>POST /mollie/checkout/webhook/</code>', $technical);
        $this->assertStringContainsString('<code>4321</code>', $technical);
        $this->assertStringContainsString('2026-11-30T10:00:00.000100+00:00', $technical);
        $this->assertStringContainsString('checkStatus', $html);
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testMakesAFailedStepStandOutWithTextAndNotOnlyColor(): void
    {
        $block = $this->blockFor('mollie_methods_ideal');
        $this->givenAnEvent($block->getOrder(), 'processing_failed', 100, ['exception' => 'RuntimeException']);

        $html = $block->toHtml();

        $this->assertStringContainsString('class="mollie-order-diagnostics__row--failed"', $html);
        $this->assertMatchesRegularExpression('#<strong>\s*Failed:\s*Processing the payment status\s*</strong>#', $html);
        $this->assertStringNotContainsString('grid-severity', $html);
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     * @magentoConfigFixture general/locale/timezone Europe/Amsterdam
     */
    public function testShowsTheTimeInTheTimezoneOfTheAdminWithSeconds(): void
    {
        $block = $this->blockFor('mollie_methods_ideal');
        $this->givenAnEvent($block->getOrder(), 'webhook_received', 100, []);

        $html = html_entity_decode($block->toHtml(), ENT_QUOTES | ENT_HTML5);

        $this->assertMatchesRegularExpression(
            '#<time datetime="2026-11-30T10:00:00\.000100\+00:00"[^>]*>\s*Nov 30, 2026, 11:00:00\sAM\s*</time>#u',
            $html,
        );
        $this->assertStringContainsString('<th scope="col">Time</th>', $html);
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testOnlyListsTheLatestStepsOfAnOrderWithVeryManySteps(): void
    {
        $block = $this->blockFor('mollie_methods_ideal');
        array_map(
            fn (int $number) => $this->givenAnEvent($block->getOrder(), 'processing_started', $number, []),
            range(1, 103),
        );

        $html = $block->toHtml();

        $this->assertStringContainsString('data-role="mollie-steps-hidden"', $html);
        $this->assertStringContainsString('3 older steps are hidden', $html);
        $this->assertSame(100, substr_count($html, 'data-event-type="processing_started"'));
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testShowsHowOftenARepeatedStepHappenedInsteadOfRepeatingIt(): void
    {
        $block = $this->blockFor('mollie_methods_ideal');
        $this->givenAnEvent($block->getOrder(), 'processing_finished', 100, ['mollie_status' => 'open'], [
            'repeat_key' => 'same-outcome',
            'repeat_count' => 37,
            'last_seen_at' => '2026-11-30 18:30:00',
        ]);

        $html = html_entity_decode($block->toHtml(), ENT_QUOTES | ENT_HTML5);

        $this->assertSame(1, substr_count($html, 'data-event-type="processing_finished"'));
        $this->assertMatchesRegularExpression('#data-role="mollie-repeat">\s*×37, last at Nov 30, 2026, #u', $html);
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testExplainsAFailedStepAndOffersItsTechnicalDetailsOnDemand(): void
    {
        $block = $this->blockFor('mollie_methods_ideal');
        $this->givenAnEvent($block->getOrder(), 'transaction_start_failed', 100, [
            'cause' => 'invalid_api_key',
            'exception' => 'Mollie\\Api\\Exceptions\\UnauthorizedException',
            'mollie_error_detail' => 'Missing authentication, or failed to authenticate',
        ], ['run_id' => 'ab12cd34']);

        $html = html_entity_decode($block->toHtml(), ENT_QUOTES | ENT_HTML5);
        $timeline = substr($html, 0, strpos($html, 'data-role="mollie-technical-details"'));

        $this->assertStringContainsString('Mollie rejected the API key for this store.', $timeline);
        $this->assertStringContainsString('Mollie said: "Missing authentication, or failed to authenticate"', $timeline);
        $this->assertStringContainsString('What to do: Check the API key under', $timeline);
        $this->assertStringNotContainsString('UnauthorizedException', $timeline);
        $this->assertMatchesRegularExpression(
            '#<details[^>]+data-role="mollie-error-details"\s+data-url="[^"]*errorDetails/order_id/\d+/run_id/ab12cd34/#',
            $timeline,
        );
        $this->assertStringContainsString('Show technical details for this step', $timeline);
        $this->assertStringContainsString('<code>ab12cd34</code>', $html);
        $this->assertStringContainsString('run:ab12cd34', $html);
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/order.php
     */
    public function testHidesTheTechnicalDetailsOfAFailedStepWithoutThePermission(): void
    {
        $this->_objectManager->get(Builder::class)->getAcl()
            ->deny($this->_auth->getUser()->getRoles(), 'Mollie_Payment::order_diagnostics_logs');
        $block = $this->blockFor('mollie_methods_ideal');
        $this->givenAnEvent($block->getOrder(), 'processing_failed', 100, ['cause' => 'unknown'], ['run_id' => 'ab12cd34']);

        $html = $block->toHtml();

        $this->assertStringContainsString('An unexpected error stopped this step.', $html);
        $this->assertStringNotContainsString('data-role="mollie-error-details"', $html);
    }

    private function blockFor(string $method, ?string $lastKnownMollieStatus = null): Diagnostics
    {
        $order = $this->_objectManager->create(Order::class)->loadByIncrementId('100000001');
        $order->setMollieTransactionId('tr_shown');
        $order->getPayment()->setMethod($method);
        $order->getPayment()->setAdditionalInformation('payment_status', $lastKnownMollieStatus);

        return $this->_objectManager->get(LayoutInterface::class)
            ->createBlock(Diagnostics::class, '', ['data' => ['order' => $order]]);
    }

    private function givenAnEvent(
        OrderInterface $order,
        string $type,
        int $microseconds,
        array $context,
        array $columns = [],
    ): void {
        $this->_objectManager->get(OrderEventStorage::class)->record($columns + [
            'order_id' => (int) $order->getEntityId(),
            'type' => $type,
            'origin' => 'POST /mollie/checkout/webhook/',
            'process_id' => 4321,
            'context' => json_encode($context),
            'created_at' => '2026-11-30 10:00:00',
            'microseconds' => $microseconds,
        ]);
    }
}
