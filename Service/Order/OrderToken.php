<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Service\Order;

use Magento\Framework\Encryption\Encryptor;
use Magento\Framework\Exception\NoSuchEntityException;

class OrderToken
{
    private const AUTHENTICATED_CIPHERTEXT_PATTERN =
        '/^\d+:' . Encryptor::CIPHER_AEAD_CHACHA20POLY1305 . ':[A-Za-z0-9+\/]+={0,2}$/D';

    private const ORDER_ID_PATTERN = '/^[1-9]\d*$/D';

    public function __construct(
        private Encryptor $encryptor,
    ) {}

    public function generate(int $orderId): string
    {
        return base64_encode($this->encryptor->encrypt((string) $orderId));
    }

    public function getOrderId(string $token): int
    {
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged
        $ciphertext = base64_decode(rawurldecode($token));
        if (preg_match(self::AUTHENTICATED_CIPHERTEXT_PATTERN, $ciphertext) !== 1) {
            throw $this->invalidTokenException();
        }

        $orderId = $this->encryptor->decrypt($ciphertext);
        if (preg_match(self::ORDER_ID_PATTERN, $orderId) !== 1) {
            throw $this->invalidTokenException();
        }

        return (int) $orderId;
    }

    private function invalidTokenException(): NoSuchEntityException
    {
        return new NoSuchEntityException(
            __("The entity that was requested doesn't exist. Verify the entity and try again."),
        );
    }
}
