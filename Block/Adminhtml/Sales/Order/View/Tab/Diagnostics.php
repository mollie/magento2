<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Block\Adminhtml\Sales\Order\View\Tab;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Backend\Block\Widget\Tab\TabInterface;
use Magento\Framework\Registry;
use Magento\Sales\Api\Data\OrderInterface;
use Mollie\Payment\Controller\Adminhtml\Order\Diagnostics as DiagnosticsController;
use Mollie\Payment\Service\OrderEvent\IsPaidWithMollie;

class Diagnostics extends Template implements TabInterface
{
    private const CURRENT_ORDER = 'current_order';

    private const LOADED_WHEN_OPENED = 'ajax only';

    public function __construct(
        Context $context,
        private readonly Registry $registry,
        private readonly IsPaidWithMollie $isPaidWithMollie,
        array $data = [],
    ) {
        parent::__construct($context, $data);
    }

    public function getTabLabel(): string
    {
        return (string) __('Mollie Diagnostics');
    }

    public function getTabTitle(): string
    {
        return (string) __('Mollie Diagnostics');
    }

    public function getTabClass(): string
    {
        return self::LOADED_WHEN_OPENED;
    }

    public function getTabUrl(): string
    {
        return $this->getUrl('mollie/order/diagnostics', ['order_id' => $this->getOrder()?->getEntityId()]);
    }

    public function canShowTab(): bool
    {
        return $this->_authorization->isAllowed(DiagnosticsController::ADMIN_RESOURCE)
            && $this->getOrder() !== null
            && $this->isPaidWithMollie->execute($this->getOrder());
    }

    public function isHidden(): bool
    {
        return false;
    }

    private function getOrder(): ?OrderInterface
    {
        return $this->registry->registry(self::CURRENT_ORDER);
    }
}
