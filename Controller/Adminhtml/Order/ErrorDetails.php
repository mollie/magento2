<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Controller\Adminhtml\Order;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\ResultFactory;
use Mollie\Payment\Service\OrderEvent\OrderEventErrorStorage;

class ErrorDetails extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Mollie_Payment::order_diagnostics_logs';

    private const RUN_ID_PATTERN = '/^[a-f0-9]{8,12}$/';

    public function __construct(
        Context $context,
        private readonly OrderEventErrorStorage $errorStorage,
    ) {
        parent::__construct($context);
    }

    public function execute(): Json
    {
        /** @var Json $result */
        $result = $this->resultFactory->create(ResultFactory::TYPE_JSON);
        $runId = (string) $this->getRequest()->getParam('run_id');
        if (preg_match(self::RUN_ID_PATTERN, $runId) !== 1) {
            return $result->setData($this->notStored());
        }

        $details = $this->errorStorage->find((int) $this->getRequest()->getParam('order_id'), $runId);
        if ($details === null) {
            return $result->setData($this->notStored());
        }

        return $result->setData(['is_stored' => true, 'run_id' => $runId] + (array) json_decode($details, true));
    }

    /**
     * @return array<string, bool|string>
     */
    private function notStored(): array
    {
        return [
            'is_stored' => false,
            'message' => (string) __(
                'No technical details are stored for this step. They are kept for 7 days, for the latest 3 '
                . 'failed steps of an order, and up to a shop-wide maximum.',
            ),
        ];
    }
}
