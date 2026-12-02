<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Controller\Adminhtml\Order;

use Exception;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Phrase;
use Magento\Sales\Api\OrderRepositoryInterface;
use Mollie\Api\Exceptions\ApiException;
use Mollie\Api\Exceptions\MollieException;
use Mollie\Payment\Exceptions\OrderHasNoMollieTransaction;
use Mollie\Payment\Service\OrderEvent\CheckMollieStatus;
use Psr\Log\LoggerInterface;

class CheckStatus extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = Diagnostics::ADMIN_RESOURCE;

    private const HTTP_NOT_FOUND = 404;

    private const HTTP_UNPROCESSABLE = 422;

    private const HTTP_INTERNAL_ERROR = 500;

    private const HTTP_BAD_GATEWAY = 502;

    public function __construct(
        Context $context,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly CheckMollieStatus $checkMollieStatus,
        private readonly LoggerInterface $logger,
    ) {
        parent::__construct($context);
    }

    public function execute(): Json
    {
        try {
            $order = $this->orderRepository->get((int) $this->getRequest()->getParam('order_id'));

            return $this->json()->setData($this->checkMollieStatus->execute($order)->toArray());
        } catch (NoSuchEntityException) {
            return $this->error(self::HTTP_NOT_FOUND, __('This order could not be found.'));
        } catch (OrderHasNoMollieTransaction $exception) {
            return $this->error(self::HTTP_UNPROCESSABLE, $exception->getMessage());
        } catch (ApiException $exception) {
            $this->log($exception);

            return $this->error(self::HTTP_BAD_GATEWAY, __(
                'The status could not be fetched from Mollie: %1. Check that the API key for this store is '
                . 'valid, then try again.',
                rtrim($exception->getPlainMessage(), '. '),
            ));
        } catch (MollieException $exception) {
            $this->log($exception);

            return $this->error(self::HTTP_BAD_GATEWAY, __('Mollie could not be reached. Try again in a moment.'));
        } catch (Exception $exception) {
            $this->log($exception);

            return $this->error(self::HTTP_INTERNAL_ERROR, __(
                'The status could not be checked because of an unexpected error. The details are in the '
                . 'Magento log files (var/log).',
            ));
        }
    }

    private function json(): Json
    {
        /** @var Json $result */
        $result = $this->resultFactory->create(ResultFactory::TYPE_JSON);

        return $result;
    }

    private function error(int $httpStatus, Phrase|string $message): Json
    {
        return $this->json()
            ->setHttpResponseCode($httpStatus)
            ->setData(['error' => true, 'message' => (string) $message]);
    }

    private function log(Exception $exception): void
    {
        $this->logger->error(
            sprintf('Mollie: checking the status at Mollie failed: %s', $exception->getMessage()),
            ['exception' => $exception],
        );
    }
}
