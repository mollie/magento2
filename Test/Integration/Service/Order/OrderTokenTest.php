<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Test\Integration\Service\Order;

use Magento\Framework\Encryption\Encryptor;
use Magento\Framework\Exception\NoSuchEntityException;
use Mollie\Payment\Service\Order\OrderToken;
use Mollie\Payment\Test\Fakes\FakeEncryptor;
use Mollie\Payment\Test\Integration\IntegrationTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class OrderTokenTest extends IntegrationTestCase
{
    public function testReturnsTheOrderIdOfAGeneratedToken(): void
    {
        $instance = $this->objectManager->create(OrderToken::class);

        $this->assertSame(123, $instance->getOrderId($instance->generate(123)));
    }

    public function testAcceptsTokensThatWereIssuedBeforeThisClassExisted(): void
    {
        $token = base64_encode($this->objectManager->get(Encryptor::class)->encrypt('123'));

        $this->assertSame(123, $this->objectManager->create(OrderToken::class)->getOrderId($token));
    }

    public function testAcceptsTokensThatAreStillUrlEncoded(): void
    {
        $instance = $this->objectManager->create(OrderToken::class);
        $token = rawurlencode($instance->generate(1234567));

        $this->assertStringEndsWith('%3D%3D', $token);
        $this->assertSame(1234567, $instance->getOrderId($token));
    }

    /**
     * @dataProvider unauthenticatedCiphertextProvider
     */
    #[DataProvider('unauthenticatedCiphertextProvider')]
    public function testRejectsUnauthenticatedCiphertextEvenWhenItDecryptsToAnOrderId(string $ciphertext): void
    {
        $encryptor = $this->objectManager->create(FakeEncryptor::class);
        $encryptor->addReturnValue($ciphertext, '123');
        $instance = $this->objectManager->create(OrderToken::class, ['encryptor' => $encryptor]);

        $this->expectException(NoSuchEntityException::class);

        $instance->getOrderId(base64_encode($ciphertext));
    }

    public static function unauthenticatedCiphertextProvider(): array
    {
        $data = base64_encode(str_repeat('A', 32));

        return [
            'no versions' => [$data],
            'cipher only' => ['3:' . $data],
            'blowfish' => ['0:0:' . $data],
            'rijndael 128' => ['0:1:' . $data],
            'rijndael 256' => ['0:2:' . $data],
            'rijndael 256 with a chosen iv' => ['0:2:' . str_repeat('A', 32) . ':' . $data],
            'chosen iv labelled as authenticated' => ['0:3:' . str_repeat('A', 32) . ':' . $data],
            'cipher with a leading zero' => ['0:03:' . $data],
            'trailing newline' => ['0:3:' . $data . "\n"],
        ];
    }

    /**
     * @dataProvider invalidOrderIdProvider
     */
    #[DataProvider('invalidOrderIdProvider')]
    public function testRejectsAuthenticatedValuesThatAreNotAnOrderId(string $value): void
    {
        $token = base64_encode($this->objectManager->get(Encryptor::class)->encrypt($value));

        $this->expectException(NoSuchEntityException::class);

        $this->objectManager->create(OrderToken::class)->getOrderId($token);
    }

    public static function invalidOrderIdProvider(): array
    {
        return [
            'text' => ['random string'],
            'starts with digits' => ['123abc'],
            'zero' => ['0'],
            'negative' => ['-1'],
            'json' => ['{"customer_id":1}'],
        ];
    }

    public function testRejectsATamperedToken(): void
    {
        $instance = $this->objectManager->create(OrderToken::class);
        [$keyVersion, $cipher, $data] = explode(':', base64_decode($instance->generate(123)));
        $bytes = base64_decode($data);
        $bytes[-1] = $bytes[-1] ^ "\x01";

        $this->expectException(NoSuchEntityException::class);

        $instance->getOrderId(base64_encode($keyVersion . ':' . $cipher . ':' . base64_encode($bytes)));
    }

    public function testRejectsAnEmptyToken(): void
    {
        $this->expectException(NoSuchEntityException::class);

        $this->objectManager->create(OrderToken::class)->getOrderId('');
    }
}
