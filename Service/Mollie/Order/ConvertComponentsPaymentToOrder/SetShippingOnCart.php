<?php
/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Service\Mollie\Order\ConvertComponentsPaymentToOrder;

use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Api\Data\CartInterface;
use Magento\Quote\Model\Quote\Address\Rate;
use Magento\Quote\Model\Quote\Address\RateFactory;
use Magento\Tax\Model\Calculation as TaxCalculation;
use Magento\Tax\Model\Config as TaxConfig;
use Mollie\Api\Resources\Payment;
use stdClass;

class SetShippingOnCart
{
    private const AMOUNT_PRECISION = 0.005;

    public function __construct(
        private readonly RateFactory $rateFactory,
        private readonly TaxConfig $taxConfig,
        private readonly TaxCalculation $taxCalculation,
    ) {}

    public function execute(CartInterface $baseCart, CartInterface $cart, Payment $payment): void
    {
        $this->copyProductsFromBaseCart($baseCart, $cart);

        $hasShipping = false;
        foreach ($payment->lines ?? [] as $line) {
            /** @var stdClass $line */
            if ($line->type == 'shipping_fee') {
                $hasShipping = true;
                $this->addShippingToQuote($baseCart, $cart, $line);
            }
        }

        // The captured amount never included shipping when there is no shipping line,
        // so the order must not charge for it either.
        if (!$hasShipping) {
            $this->setShippingToZero($cart);
        }
    }

    private function copyProductsFromBaseCart(CartInterface $baseCart, CartInterface $cart): void
    {
        foreach ($baseCart->getAllVisibleItems() as $item) {
            $result = $cart->addProduct($item->getProduct(), $item->getBuyRequest());
            if (is_string($result)) {
                throw new LocalizedException(__($result));
            }
        }
    }

    private function addShippingToQuote(CartInterface $baseCart, CartInterface $cart, stdClass $line): void
    {
        if ($this->useSelectedShippingMethod($cart, $line)) {
            return;
        }

        $this->addExpressShippingRate($baseCart, $cart, $line);
    }

    /**
     * The reference is the shipping method the customer picked from the options the shipping options callback
     * returned. Keep the price Mollie charged, as the rate may have changed since.
     */
    private function useSelectedShippingMethod(CartInterface $cart, stdClass $line): bool
    {
        $reference = $line->reference ?? null;
        if (!is_string($reference) || $reference === '') {
            return false;
        }

        $address = $cart->getShippingAddress();
        $address->setCollectShippingRates(true)->collectShippingRates();

        $rate = $address->getShippingRateByCode($reference);
        if ($rate === false) {
            return false;
        }

        $rate->setPrice($this->getRatePriceForPaidAmount($cart, (float)$line->totalAmount->value));
        $address->setShippingMethod($reference);

        return true;
    }

    /**
     * Mollie charged the tax inclusive price of the shipping option, while a rate price follows the shipping tax
     * configuration. With prices excluding tax the shipping VAT is taken out of the paid amount again, or the
     * totals would add tax on top of what the customer already paid and the order would no longer match the
     * payment, which leaves it in pending payment forever.
     */
    private function getRatePriceForPaidAmount(CartInterface $cart, float $paidInclTax): float
    {
        $storeId = storeId($cart->getStoreId());
        if ($this->taxConfig->shippingPriceIncludesTax($storeId)) {
            return $paidInclTax;
        }

        $request = $this->taxCalculation->getRateRequest(
            $cart->getShippingAddress(),
            $cart->getBillingAddress(),
            $cart->getCustomerTaxClassId(),
            $storeId,
        );
        $request->setData('product_class_id', $this->taxConfig->getShippingTaxClass($storeId));

        return $paidInclTax / (1 + ((float)$this->taxCalculation->getRate($request) / 100));
    }

    private function addExpressShippingRate(CartInterface $baseCart, CartInterface $cart, stdClass $line): void
    {
        $shippingMethod = 'flatrate_flatrate';

        $address = $cart->getShippingAddress();

        /** @var Rate $shippingRate */
        $shippingRate = $this->rateFactory->create();
        $shippingRate->setCode($shippingMethod);
        $shippingRate->setPrice($this->getShippingPrice($baseCart, $cart, $line));
        $shippingRate->setCarrierTitle('Express');
        $shippingRate->setMethodTitle($line->description ?? '');

        $address->setCollectShippingRates(true)
            ->collectShippingRates()
            ->setShippingMethod($shippingMethod);

        $address->getShippingRatesCollection()->removeAllItems();
        $address->addShippingRate($shippingRate);
    }

    private function getShippingPrice(CartInterface $baseCart, CartInterface $cart, stdClass $line): float
    {
        $paidShipping = (float)$line->totalAmount->value;
        if ($this->taxConfig->shippingPriceIncludesTax($cart->getStoreId())) {
            return $paidShipping;
        }

        if (!$this->isShippingOfBaseCart($baseCart, $paidShipping)) {
            return $paidShipping;
        }

        return (float)$baseCart->getShippingAddress()->getShippingAmount();
    }

    private function isShippingOfBaseCart(CartInterface $baseCart, float $paidShipping): bool
    {
        $baseCartShipping = (float)$baseCart->getShippingAddress()->getShippingInclTax();

        return abs($baseCartShipping - $paidShipping) < self::AMOUNT_PRECISION;
    }

    private function setShippingToZero(CartInterface $cart): void
    {
        $address = $cart->getShippingAddress();

        $address->setCollectShippingRates(true)
            ->collectShippingRates();

        if (!$address->getShippingMethod()) {
            $shippingMethod = 'flatrate_flatrate';
            $address->setShippingMethod($shippingMethod);
        }

        foreach ($address->getShippingRatesCollection() as $rate) {
            $rate->setPrice(0);
        }
    }
}
