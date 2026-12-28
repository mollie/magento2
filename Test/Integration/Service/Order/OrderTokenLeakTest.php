<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Test\Integration\Service\Order;

use Exception;
use GraphQL\Language\AST\OperationDefinitionNode;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Mollie\Payment\Controller\Checkout\Pointofsale;
use Mollie\Payment\GraphQL\Resolver\Checkout\MollieCustomerOrder;
use Mollie\Payment\Service\Magento\PaymentLinkRedirect;
use Mollie\Payment\Test\Integration\IntegrationTestCase;
use Mollie\Payment\Webapi\GetCustomerOrder;
use Mollie\Payment\Webapi\ResetCart;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use Throwable;

class OrderTokenLeakTest extends IntegrationTestCase
{
    private const UNAUTHENTICATED_BLOWFISH_CIPHERTEXT = '0:0:QUFBQUFBQUE=';

    private ?string $originalIgnoreArguments = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalIgnoreArguments = (string) ini_set('zend.exception_ignore_args', '0');
    }

    protected function tearDownWithoutVoid()
    {
        ini_set('zend.exception_ignore_args', (string) $this->originalIgnoreArguments);
    }

    /**
     * @dataProvider endpointProvider
     */
    #[DataProvider('endpointProvider')]
    public function testDoesNotExposeTheDecryptedValueOfAForgedToken(string $endpoint): void
    {
        $decrypted = $this->objectManager->get(EncryptorInterface::class)
            ->decrypt(self::UNAUTHENTICATED_BLOWFISH_CIPHERTEXT);
        $this->assertNotSame('', $decrypted);

        $exception = $this->callEndpoint($endpoint, base64_encode(self::UNAUTHENTICATED_BLOWFISH_CIPHERTEXT));

        $this->assertSame([], $this->getCallsThatReceived($decrypted, $exception));
    }

    /**
     * @dataProvider endpointProvider
     */
    #[DataProvider('endpointProvider')]
    public function testDoesNotExposeTheDecryptedValueOfAnotherSecret(string $endpoint): void
    {
        $token = base64_encode($this->objectManager->get(EncryptorInterface::class)->encrypt('another secret'));

        $exception = $this->callEndpoint($endpoint, $token);

        $this->assertSame([], $this->getCallsThatReceived('another secret', $exception));
    }

    public static function endpointProvider(): array
    {
        return [
            'REST get order' => ['getCustomerOrder'],
            'REST reset cart' => ['resetCart'],
            'GraphQL customer order' => ['graphQlCustomerOrder'],
            'point of sale page' => ['pointOfSale'],
            'payment link' => ['paymentLink'],
        ];
    }

    private function callEndpoint(string $endpoint, string $token): Exception
    {
        try {
            match ($endpoint) {
                'getCustomerOrder' => $this->objectManager->create(GetCustomerOrder::class)->byHash($token),
                'resetCart' => $this->objectManager->create(ResetCart::class)->byHash($token),
                'graphQlCustomerOrder' => $this->resolveCustomerOrder($token),
                'pointOfSale' => $this->openPointOfSalePage($token),
                'paymentLink' => $this->objectManager->create(PaymentLinkRedirect::class)->execute($token),
            };
        } catch (Exception $exception) {
            return $exception;
        }

        $this->fail('The endpoint accepted an invalid token');
    }

    private function resolveCustomerOrder(string $token): void
    {
        $resolveInfo = (new ReflectionClass(ResolveInfo::class))->newInstanceWithoutConstructor();
        $resolveInfo->operation = new OperationDefinitionNode(['operation' => 'query']);

        $this->objectManager->create(MollieCustomerOrder::class)->resolve(
            (new ReflectionClass(Field::class))->newInstanceWithoutConstructor(),
            null,
            $resolveInfo,
            null,
            ['hash' => $token],
        );
    }

    private function openPointOfSalePage(string $token): void
    {
        $request = $this->objectManager->create(RequestInterface::class);
        $request->setParams(['token' => $token]);

        $this->objectManager->create(Pointofsale::class, ['request' => $request])->execute();
    }

    /**
     * @return string[]
     */
    private function getCallsThatReceived(string $value, ?Throwable $exception): array
    {
        if ($exception === null) {
            return [];
        }

        $calls = array_filter(
            $exception->getTrace(),
            fn (array $frame): bool => in_array($value, $frame['args'] ?? [], true),
        );

        return array_merge(
            array_values(array_map(
                fn (array $frame): string => ($frame['class'] ?? '') . '::' . $frame['function'],
                $calls,
            )),
            $this->getCallsThatReceived($value, $exception->getPrevious()),
        );
    }
}
