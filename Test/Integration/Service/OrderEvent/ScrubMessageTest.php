<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Test\Integration\Service\OrderEvent;

use Mollie\Payment\Service\OrderEvent\ScrubMessage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ScrubMessageTest extends TestCase
{
    public static function secretProvider(): array
    {
        return [
            'payment token in a redirect URL' => [
                '{"redirectUrl":"https:\/\/shop.test\/mollie\/checkout\/process\/?order_id=8&payment_token=OLE9jjK0kjGm"}',
                'OLE9jjK0kjGm',
                '{"redirectUrl":"https:\/\/shop.test\/mollie\/checkout\/process\/?[removed]"}',
            ],
            'payment token in the metadata' => [
                '{"metadata":{"order_id":"8","payment_token":"OLE9jjK0kjGm"}}',
                'OLE9jjK0kjGm',
                '{"metadata":{"order_id":"8","payment_token":"[removed]"}}',
            ],
            'any token, secret or key value' => [
                '{"cardToken":"tkn_abc","client_secret":"shh","apiKey":"test_abc","method":"ideal"}',
                'tkn_abc',
                '{"cardToken":"[removed]","client_secret":"[removed]","apiKey":"[removed]","method":"ideal"}',
            ],
            'query string of a plain URL' => [
                'Calling https://shop.test/webhook?token=abc123&x=1 failed',
                'abc123',
                'Calling https://shop.test/webhook?[removed] failed',
            ],
            'token as a parameter' => ['retry with key=abc123456', 'abc123456', 'retry with key=[removed]'],
            'token in a path' => [
                'GET /mollie/checkout/redirect/paymentToken/abcdefgh12345',
                'abcdefgh12345',
                'GET /mollie/checkout/redirect/paymentToken/[removed]',
            ],
            'email address' => ['Mail to jane.doe@example.com failed', 'jane.doe@example.com', 'Mail to [removed] failed'],
            'request body' => [
                'Error. Request body: {"givenName":"Jane"}',
                'Jane',
                'Error. Request body: [removed]',
            ],
        ];
    }

    /**
     * @dataProvider secretProvider
     */
    #[DataProvider('secretProvider')]
    public function testRemovesSecretsAndPersonalData(string $message, string $secret, string $expected): void
    {
        $scrubbed = (new ScrubMessage())->execute($message);

        $this->assertStringNotContainsString($secret, $scrubbed);
        $this->assertSame($expected, $scrubbed);
    }

    public function testKeepsThePaymentTokenOutOfTheFirstBytesOfTheRealRequestLine(): void
    {
        $line = 'request: ' . json_encode([
            'amount' => ['currency' => 'EUR', 'value' => '43.00'],
            'description' => '000000008',
            'redirectUrl' => 'https://shop.test/default/mollie/checkout/process/?order_id=8&payment_token=OLE9jjK0kjGm',
            'webhookUrl' => 'https://shop.test/default/mollie/checkout/webhook/?isAjax=1',
            'method' => 'ideal',
            'metadata' => ['order_id' => '8', 'store_id' => 1, 'payment_token' => 'OLE9jjK0kjGm'],
        ]);

        $scrubbed = (new ScrubMessage())->execute($line);

        $this->assertStringNotContainsString('OLE9jjK0kjGm', $scrubbed);
        $this->assertStringContainsString('"method":"ideal"', $scrubbed);
        $this->assertStringContainsString('"order_id":"8"', $scrubbed);
    }

    public function testLeavesAnOrdinaryLogLineAlone(): void
    {
        $line = 'info: Key "mollie.order.8" unlocked';

        $this->assertSame($line, (new ScrubMessage())->execute($line));
    }
}
