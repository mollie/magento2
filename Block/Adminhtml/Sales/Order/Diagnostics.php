<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Block\Adminhtml\Sales\Order;

use DateTime;
use DateTimeZone;
use IntlDateFormatter;
use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\Phrase;
use Magento\Sales\Api\Data\OrderInterface;
use Mollie\Payment\Config;
use Mollie\Payment\Controller\Adminhtml\Order\ErrorDetails;
use Mollie\Payment\Service\OrderEvent\BuildPaymentChecklist;
use Mollie\Payment\Service\OrderEvent\BuildTimeline;
use Mollie\Payment\Service\OrderEvent\ChecklistStep;
use Mollie\Payment\Service\OrderEvent\DescribeInvoiceCoverage;
use Mollie\Payment\Service\OrderEvent\DescribePaymentVerdict;
use Mollie\Payment\Service\OrderEvent\MarkUndoneEvents;
use Mollie\Payment\Service\OrderEvent\OrderEvent;
use Mollie\Payment\Service\OrderEvent\OrderEventStorage;
use Mollie\Payment\Service\OrderEvent\PaymentVerdict;
use Mollie\Payment\Service\OrderEvent\TimelineRow;

class Diagnostics extends Template
{
    private const ORDER = 'order';

    private const CONFIG_RESOURCE = 'Mollie_Payment::config';

    private const CONFIG_ROUTE = 'adminhtml/system_config/edit';

    private const CONFIG_SECTION = 'mollie_developer_settings';

    private const TIMELINE_LIMIT = 100;

    /**
     * @var string
     */
    protected $_template = 'Mollie_Payment::order/view/tab/diagnostics.phtml';

    /**
     * @var OrderEvent[]|null
     */
    private ?array $events = null;

    public function __construct(
        Context $context,
        private readonly OrderEventStorage $orderEventStorage,
        private readonly DescribeInvoiceCoverage $describeInvoiceCoverage,
        private readonly DescribePaymentVerdict $describePaymentVerdict,
        private readonly BuildPaymentChecklist $buildPaymentChecklist,
        private readonly BuildTimeline $buildTimeline,
        private readonly MarkUndoneEvents $markUndoneEvents,
        private readonly Config $config,
        array $data = [],
    ) {
        parent::__construct($context, $data);
    }

    public function getOrder(): OrderInterface
    {
        return $this->getData(self::ORDER);
    }

    public function getVerdict(): PaymentVerdict
    {
        return $this->describePaymentVerdict->execute($this->getOrder());
    }

    public function getPaymentMethodTitle(): string
    {
        $information = (array) $this->getOrder()->getPayment()->getAdditionalInformation();

        return (string) ($information['method_title'] ?? $this->getOrder()->getPayment()->getMethod());
    }

    public function getGrandTotal(): string
    {
        return $this->getOrder()->formatPriceTxt($this->getOrder()->getGrandTotal());
    }

    public function getLastKnownMollieStatus(): string
    {
        return $this->describePaymentVerdict->lastKnownStatus($this->getOrder());
    }

    public function getInvoiceCoverage(): Phrase
    {
        return $this->describeInvoiceCoverage->execute($this->getOrder());
    }

    /**
     * @return OrderEvent[]
     */
    public function getEvents(): array
    {
        return $this->events ??= $this->markUndoneEvents->execute(
            $this->orderEventStorage->forOrder((int) $this->getOrder()->getEntityId()),
        );
    }

    /**
     * @return ChecklistStep[]
     */
    public function getChecklist(): array
    {
        return $this->buildPaymentChecklist->execute($this->getEvents());
    }

    public function isRecordedFromTheStart(): bool
    {
        return $this->buildPaymentChecklist->isRecordedFromTheStart($this->getEvents());
    }

    /**
     * @return TimelineRow[]
     */
    public function getTimeline(): array
    {
        return $this->buildTimeline->latest(
            $this->getEvents(),
            (string) $this->getOrder()->getMollieTransactionId(),
            self::TIMELINE_LIMIT,
        );
    }

    /**
     * @return OrderEvent[]
     */
    public function getLatestEvents(): array
    {
        return array_slice($this->getEvents(), -self::TIMELINE_LIMIT);
    }

    public function getHiddenStepCount(): int
    {
        return max(0, count($this->getEvents()) - self::TIMELINE_LIMIT);
    }

    public function formatEventTime(OrderEvent $event): string
    {
        return $this->formatUtcTime($event->createdAt);
    }

    public function formatLastSeen(OrderEvent $event): string
    {
        return $this->formatUtcTime((string) $event->lastSeenAt);
    }

    public function isRecordingEnabled(): bool
    {
        return $this->config->isPaymentFlowRecorded();
    }

    public function getDeveloperSettingsUrl(): ?string
    {
        if (!$this->_authorization->isAllowed(self::CONFIG_RESOURCE)) {
            return null;
        }

        return $this->getUrl(self::CONFIG_ROUTE, ['section' => self::CONFIG_SECTION]);
    }

    public function getDeveloperSettingsPath(): string
    {
        return implode(' > ', [
            __('Stores'),
            __('Configuration'),
            'Mollie',
            __('Developer Settings'),
            __('Advanced'),
        ]);
    }

    public function getErrorDetailsUrl(TimelineRow $row): ?string
    {
        if ($row->failure === null
            || $row->event->runId === null
            || !$this->_authorization->isAllowed(ErrorDetails::ADMIN_RESOURCE)
        ) {
            return null;
        }

        return $this->getUrl('mollie/order/errorDetails', [
            'order_id' => $this->getOrder()->getEntityId(),
            'run_id' => $row->event->runId,
        ]);
    }

    public function getCheckStatusUrl(): string
    {
        return $this->getUrl('mollie/order/checkStatus');
    }

    private function formatUtcTime(string $moment): string
    {
        return $this->formatDate(
            $this->_localeDate->date(new DateTime($moment, new DateTimeZone('UTC'))),
            IntlDateFormatter::MEDIUM,
            true,
        );
    }
}
