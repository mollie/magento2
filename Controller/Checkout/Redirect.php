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
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Mollie\Payment\Api\PaymentTokenRepositoryInterface;
use Mollie\Payment\Config;
use Mollie\Payment\Exceptions\PaymentAborted;
use Mollie\Payment\Model\Mollie;
use Mollie\Payment\Service\Checkout\PaymentMethodMessages;
use Mollie\Payment\Service\Mollie\FormatExceptionMessages;
use Mollie\Payment\Service\Mollie\Order\RedirectUrl;
use Mollie\Payment\Service\Order\OrderAwaitingPaymentFromSession;
use Mollie\Payment\Service\Order\RedirectOnError;
use Mollie\Payment\Service\OrderLockService;

class Redirect extends Action implements HttpGetActionInterface
{
    public function __construct(
        Context $context,
        protected Session $checkoutSession,
        protected Data $paymentHelper,
        private readonly Config $config,
        private readonly PaymentTokenRepositoryInterface $paymentTokenRepository,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly RedirectUrl $redirectUrl,
        private readonly FormatExceptionMessages $formatExceptionMessages,
        private readonly OrderLockService $orderLockService,
        private readonly OrderAwaitingPaymentFromSession $orderAwaitingPaymentFromSession,
        private readonly RedirectOnError $redirectOnError,
        private readonly PaymentMethodMessages $paymentMethodMessages,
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
                $this->redirectUrl->execute($methodInstance, $order),
            );
        } catch (PaymentAborted $exception) {
            $this->config->addTolog('info', sprintf(
                'Order %s is already paid, not starting a new payment',
                $order->getIncrementId(),
            ));

            return $this->_redirect('checkout/onepage/success');
        } catch (Exception $exception) {
            $errorMessage = $this->formatExceptionMessages->execute($exception, $methodInstance ?? null);
            $this->paymentMethodMessages->addError(new Phrase($errorMessage));
            $this->config->addTolog('error', $exception->getMessage());
            $this->checkoutSession->restoreQuote();
            $this->cancelUnprocessedOrder($order, $exception->getMessage());

            return $this->getResponse()->setRedirect($this->redirectOnError->getUrl());
        }
    }

    private function cancelUnprocessedOrder(OrderInterface $order, string $message): void
    {
        if (!$this->config->cancelFailedOrders()) {
            return;
        }

        try {
            $this->orderLockService->execute($order, function (OrderInterface $order) use ($message): void {
                if (!$order instanceof Order || !$this->isAwaitingPayment($order)) {
                    $this->config->addToLog('info', sprintf('Order %s can not be canceled', $order->getIncrementId()));

                    return;
                }

                $order->cancel();
                $order->addCommentToStatusHistory($this->getCancelComment($message));

                $this->config->addToLog('info', sprintf('Canceled order %s', $order->getIncrementId()));
            });
        } catch (Exception $e) {
            $message = sprintf('Cannot cancel order %s: %s', $order->getIncrementId(), $e->getMessage());
            $this->config->addToLog('error', $message);
        }
    }

    private function isAwaitingPayment(Order $order): bool
    {
        return $order->getState() !== Order::STATE_PROCESSING && $order->canCancel();
    }

    private function getCancelComment(string $message): string
    {
        $comment = (string) __('Canceled because an error occurred while redirecting the customer to Mollie');
        if ($message === '') {
            return $comment;
        }

        return $comment . ':<br>' . PHP_EOL . $message;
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
