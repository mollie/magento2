<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Controller\Checkout;

use Exception;
use Magento\Checkout\Model\Session;
use Magento\Framework\App\Action\Action;
use Magento\Framework\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Phrase;
use Magento\Payment\Helper\Data;
use Magento\Payment\Model\MethodInterface;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\OrderManagementInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Mollie\Payment\Api\PaymentTokenRepositoryInterface;
use Mollie\Payment\Config;
use Mollie\Payment\Model\Mollie;
use Mollie\Payment\Service\Checkout\PaymentMethodMessages;
use Mollie\Payment\Service\Mollie\FormatExceptionMessages;
use Mollie\Payment\Service\Mollie\Order\RedirectUrl;
use Mollie\Payment\Service\Order\OrderAwaitingPaymentFromSession;
use Mollie\Payment\Service\Order\RedirectOnError;
use Mollie\Payment\Service\OrderEvent\OrderEventType;
use Mollie\Payment\Service\OrderEvent\RecordOrderEvent;
use Mollie\Payment\Service\OrderLockService;

class Redirect extends Action implements HttpGetActionInterface
{
    public function __construct(
        Context $context,
        protected Session $checkoutSession,
        protected Data $paymentHelper,
        private readonly OrderManagementInterface $orderManagement,
        private readonly Config $config,
        private readonly PaymentTokenRepositoryInterface $paymentTokenRepository,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly RedirectUrl $redirectUrl,
        private readonly FormatExceptionMessages $formatExceptionMessages,
        private readonly OrderLockService $orderLockService,
        private readonly OrderAwaitingPaymentFromSession $orderAwaitingPaymentFromSession,
        private readonly RedirectOnError $redirectOnError,
        private readonly PaymentMethodMessages $paymentMethodMessages,
        private readonly RecordOrderEvent $recordOrderEvent,
    ) {
        parent::__construct($context);
    }

    /**
     * Execute Redirect to Mollie after placing order
     */
    public function execute(): ResponseInterface
    {
        try {
            $order = $this->getOrder();
        } catch (LocalizedException $exception) {
            $this->config->addTolog('error', $exception->getMessage());

            return $this->_redirect('checkout/cart');
        }

        try {
            if ($order->getPayment() === null) {
                return $this->_redirect('checkout/cart');
            }

            $method = $order->getPayment()->getMethod();
            $methodInstance = $this->getMethodInstance($method);
            if (!$methodInstance instanceof Mollie) {
                $msg = __('Payment Method not found');
                $this->paymentMethodMessages->addError($msg);
                $this->config->addTolog('error', (string) $msg);
                $this->checkoutSession->restoreQuote();

                return $this->getResponse()->setRedirect($this->redirectOnError->getUrl());
            }

            return $this->getResponse()->setRedirect(
                $this->recordOrderEvent->duringRun(fn () => $this->redirectUrlFor($methodInstance, $order)),
            );
        } catch (Exception $exception) {
            $errorMessage = $this->formatExceptionMessages->execute($exception, $methodInstance ?? null);
            $this->paymentMethodMessages->addError(new Phrase($errorMessage));
            $this->config->addTolog('error', $exception->getMessage());
            $this->checkoutSession->restoreQuote();
            $this->cancelUnprocessedOrder($order, $exception->getMessage());

            return $this->getResponse()->setRedirect($this->redirectOnError->getUrl());
        }
    }

    private function redirectUrlFor(Mollie $methodInstance, OrderInterface $order): string
    {
        $redirectUrl = $this->redirectUrl->execute($methodInstance, $order);
        $this->recordOrderEvent->execute((int) $order->getEntityId(), OrderEventType::CustomerRedirected, [
            'transaction_id' => $order->getMollieTransactionId(),
        ]);

        return $redirectUrl;
    }

    private function cancelUnprocessedOrder(OrderInterface $order, string $message): void
    {
        if (!$this->config->cancelFailedOrders()) {
            return;
        }

        try {
            $this->orderLockService->execute($order, function (OrderInterface $order) use ($message) {
                $historyMessage = __('Canceled because an error occurred while redirecting the customer to Mollie');
                if ($message) {
                    $historyMessage .= ':<br>' . PHP_EOL . $message;
                }

                $order->setState(Order::STATE_PENDING_PAYMENT);
                $this->orderManagement->cancel((int) $order->getEntityId());
                $order->addCommentToStatusHistory($order->getEntityId(), $historyMessage);

                $this->config->addToLog('info', sprintf('Canceled order %s', $order->getIncrementId()));
            });
        } catch (Exception $e) {
            $message = sprintf('Cannot cancel order %s: %s', $order->getIncrementId(), $e->getMessage());
            $this->config->addToLog('error', $message);
        }
    }

    private function getOrder(): OrderInterface
    {
        $token = $this->getRequest()->getParam('paymentToken');
        if (!is_string($token) || $token === '') {
            return $this->orderAwaitingPaymentFromSession->execute();
        }

        $model = $this->paymentTokenRepository->getByToken($token);
        if (!$model) {
            $this->config->addToLog('error', (string) __('The payment token %1 does not exists', $token));

            return $this->orderAwaitingPaymentFromSession->execute();
        }

        return $this->orderRepository->get((int) $model->getOrderId());
    }

    private function getMethodInstance(string $method): MethodInterface
    {
        return $this->paymentHelper->getMethodInstance($method);
    }
}
