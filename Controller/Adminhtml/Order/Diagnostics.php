<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Controller\Adminhtml\Order;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Escaper;
use Magento\Framework\Exception\InputException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\View\LayoutInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Mollie\Payment\Block\Adminhtml\Sales\Order\Diagnostics as DiagnosticsBlock;
use Mollie\Payment\Service\OrderEvent\IsPaidWithMollie;

class Diagnostics extends Action implements HttpGetActionInterface, HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Mollie_Payment::order_diagnostics';

    public function __construct(
        Context $context,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly IsPaidWithMollie $isPaidWithMollie,
        private readonly LayoutInterface $layout,
        private readonly Escaper $escaper,
    ) {
        parent::__construct($context);
    }

    public function execute(): Raw
    {
        /** @var Raw $result */
        $result = $this->resultFactory->create(ResultFactory::TYPE_RAW);

        try {
            $order = $this->orderRepository->get((int) $this->getRequest()->getParam('order_id'));
        } catch (NoSuchEntityException | InputException) {
            return $result->setContents($this->nothingToShow());
        }

        if (!$this->isPaidWithMollie->execute($order)) {
            return $result->setContents($this->nothingToShow());
        }

        return $result->setContents(
            $this->layout->createBlock(DiagnosticsBlock::class, '', ['data' => ['order' => $order]])->toHtml(),
        );
    }

    private function nothingToShow(): string
    {
        return '<div class="message message-notice" data-role="mollie-no-diagnostics">'
            . $this->escaper->escapeHtml(__('There is no Mollie payment to show for this order.'))
            . '</div>';
    }
}
