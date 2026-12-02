<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Test\Integration\Service\OrderEvent;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Request;
use Magento\Framework\DB\Adapter\DeadlockException;
use Magento\Framework\DB\Adapter\LockWaitException;
use Magento\Framework\Exception\LocalizedException;
use Mollie\Api\Exceptions\InvalidAuthenticationException;
use Mollie\Api\Exceptions\MollieException;
use Mollie\Api\Exceptions\ValidationException;
use Mollie\Api\Fake\MockResponse;
use Mollie\Api\Http\Adapter\GuzzleMollieHttpAdapter;
use Mollie\Api\Http\LinearRetryStrategy;
use Mollie\Api\Http\Requests\GetPaymentRequest;
use Mollie\Api\MollieApiClient;
use Mollie\Payment\Exceptions\OrderLockUnavailable;
use Mollie\Payment\Service\OrderEvent\BuildErrorDetails;
use Mollie\Payment\Service\OrderEvent\DescribeFailure;
use Mollie\Payment\Service\OrderEvent\FailureCause;
use Mollie\Payment\Test\Integration\IntegrationTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Throwable;

class FailureDescriptionTest extends IntegrationTestCase
{
    public static function mollieErrorProvider(): array
    {
        return [
            'invalid API key' => [401, FailureCause::InvalidApiKey],
            'payment unknown' => [404, FailureCause::PaymentNotFound],
            'payment gone' => [410, FailureCause::PaymentNotFound],
            'rejected' => [422, FailureCause::Rejected],
            'error at Mollie' => [503, FailureCause::Unreachable],
            'something else' => [429, FailureCause::Unknown],
        ];
    }

    /**
     * @dataProvider mollieErrorProvider
     */
    #[DataProvider('mollieErrorProvider')]
    public function testRecognizesTheCauseOfAnErrorFromMollie(int $status, FailureCause $expected): void
    {
        $this->assertSame($expected, FailureCause::of($this->mollieError($status, 'Title', 'Detail')));
    }

    public function testRecognizesThatMollieCouldNotBeReached(): void
    {
        $this->assertSame(FailureCause::Unreachable, FailureCause::of($this->timeout()));
    }

    public function testRecognizesAnApiKeyThatIsNotAKey(): void
    {
        $this->assertSame(
            FailureCause::InvalidApiKey,
            FailureCause::of(new InvalidAuthenticationException('not-a-key', 'Invalid API key.')),
        );
    }

    public function testRecognizesAnAuthorizationHeaderThatMollieRefuses(): void
    {
        $this->assertSame(
            FailureCause::InvalidApiKey,
            FailureCause::of($this->mollieError(400, 'Bad Request', 'Invalid Authorization header')),
        );
    }

    public function testRecognizesALockedOrder(): void
    {
        $this->assertSame(
            FailureCause::OrderLocked,
            FailureCause::of(new OrderLockUnavailable(__('Unable to get lock'))),
        );
    }

    public function testRecognizesADeadlockOrLockWaitWhileSavingTheOrderAsALockedOrder(): void
    {
        $this->assertSame(FailureCause::OrderLocked, FailureCause::of(new DeadlockException('[TEST] Deadlock')));
        $this->assertSame(FailureCause::OrderLocked, FailureCause::of(new LockWaitException('[TEST] Lock wait')));
    }

    public function testRecognizesAFailureWhileInvoicing(): void
    {
        $this->assertSame(FailureCause::InvoiceFailed, FailureCause::of($this->registerCaptureNotification()));
    }

    public function testCallsEverythingElseUnknownInsteadOfGuessing(): void
    {
        $this->assertSame(FailureCause::Unknown, FailureCause::of(new RuntimeException('[TEST] Something')));
        $this->assertSame(FailureCause::Unknown, FailureCause::of(new LocalizedException(__('Unable to get lock'))));
    }

    public function testExplainsEveryCauseAndGivesANextStep(): void
    {
        array_map(function (FailureCause $cause): void {
            $this->assertNotSame('', (string) $cause->explanation());
            $this->assertNotSame('', (string) $cause->nextStep());
        }, FailureCause::cases());

        $this->assertStringContainsString('API key', (string) FailureCause::InvalidApiKey->explanation());
        $this->assertStringContainsString('Mollie > General', (string) FailureCause::InvalidApiKey->nextStep());
        $this->assertStringContainsString('support', (string) FailureCause::Unknown->nextStep());
    }

    public function testDescribesAnErrorFromMollieWithItsOwnWordsButWithoutTheRequest(): void
    {
        $failure = $this->mollieError(422, 'Unprocessable Entity', 'The amount is higher than the maximum');

        $context = $this->objectManager->create(DescribeFailure::class)->execute($failure);

        $this->assertSame('rejected', $context['cause']);
        $this->assertSame(422, $context['mollie_error_status']);
        $this->assertSame('Unprocessable Entity', $context['mollie_error_title']);
        $this->assertSame('The amount is higher than the maximum', $context['mollie_error_detail']);
        $this->assertSame(ValidationException::class, $context['exception']);
        $this->assertStringNotContainsString('Request body', $context['exception_message']);
    }

    public function testRemovesPersonalDataFromAnErrorMessage(): void
    {
        $failure = new RuntimeException(
            'Mail to jane.doe@example.com failed. Request body: {"givenName":"Jane","familyName":"Doe"}',
        );

        $message = $this->objectManager->create(DescribeFailure::class)->message($failure);

        $this->assertStringNotContainsString('jane.doe@example.com', $message);
        $this->assertStringNotContainsString('Jane', $message);
        $this->assertStringStartsWith('Mail to [removed] failed.', $message);
    }

    public function testKeepsAtMostFifteenFramesWithoutArguments(): void
    {
        $details = json_decode(
            $this->objectManager->create(BuildErrorDetails::class)
                ->execute($this->deepFailure(30, 'secret-argument'), ['info: a log line']),
            true,
        );

        $this->assertSame(RuntimeException::class, $details['exception']);
        $this->assertCount(15, $details['frames']);
        $this->assertMatchesRegularExpression('/^[\\\\\w]+::deepFailure:\d+$/', $details['frames'][0]);
        $this->assertStringNotContainsString('secret-argument', json_encode($details));
        $this->assertSame(['info: a log line'], $details['log']);
        $this->assertFalse($details['is_truncated']);
    }

    public function testShortensTheDetailsToTheSizeLimitAndSaysSo(): void
    {
        $encoded = $this->objectManager->create(BuildErrorDetails::class)->execute(
            new RuntimeException(str_repeat('m', 10000)),
            array_map(fn (int $number): string => $number . str_repeat('x', 510), range(1, 30)),
        );

        $details = json_decode($encoded, true);
        $this->assertLessThanOrEqual(BuildErrorDetails::MAX_BYTES, strlen($encoded));
        $this->assertTrue($details['is_truncated']);
        $this->assertStringStartsWith('30x', end($details['log']));
        $this->assertLessThan(30, count($details['log']));
    }

    private function mollieError(int $status, string $title, string $detail): MollieException
    {
        try {
            MollieApiClient::fake([GetPaymentRequest::class => MockResponse::error($status, $title, $detail)])
                ->payments
                ->get('tr_failure');
        } catch (MollieException $exception) {
            return $exception;
        }

        $this->fail('Expected Mollie to answer with an error.');
    }

    private function timeout(): MollieException
    {
        $client = new MollieApiClient(new GuzzleMollieHttpAdapter(new Client([
            'handler' => HandlerStack::create(new MockHandler([
                new ConnectException('cURL error 28', new Request('GET', 'https://api.mollie.com/v2/payments')),
            ])),
        ])));
        $client->setApiKey('test_dHar4XY7LxsDOtmnkVtjNVWXLSlXsM');
        $client->setRetryStrategy(new LinearRetryStrategy(0, 0));

        try {
            $client->payments->get('tr_timeout');
        } catch (MollieException $exception) {
            return $exception;
        }

        $this->fail('Expected the request to time out.');
    }

    private function registerCaptureNotification(): Throwable
    {
        return new RuntimeException('[TEST] The invoice could not be saved');
    }

    private function deepFailure(int $depth, string $argument): Throwable
    {
        return $depth === 0
            ? new RuntimeException('[TEST] Deep failure')
            : $this->deepFailure($depth - 1, $argument);
    }
}
