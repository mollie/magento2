<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Test\Integration\Controller\Adminhtml\Order;

use Mollie\Payment\Service\OrderEvent\OrderEventErrorStorage;
use Mollie\Payment\Test\Integration\BackendControllerTestCase;
use Mollie\Payment\Test\Integration\Service\OrderEvent\ClearsRecordedOrderEvents;

class ErrorDetailsTest extends BackendControllerTestCase
{
    use ClearsRecordedOrderEvents;

    private const ENDPOINT = 'backend/mollie/order/errorDetails';
    private const ORDER_ID = 987658;

    /**
     * @var string
     */
    protected $resource = 'Mollie_Payment::order_diagnostics_logs';

    /**
     * @var string
     */
    protected $uri = self::ENDPOINT;

    /**
     * @var string
     */
    protected $httpMethod = 'POST';

    public function testReturnsTheStoredDetailsOfTheFailedStep(): void
    {
        $this->_objectManager->get(OrderEventErrorStorage::class)->store(
            self::ORDER_ID,
            'ab12cd34',
            '{"exception":"RuntimeException","message":"[TEST] Failed","frames":["A::b:1"],"log":["info: line"]}',
        );

        $json = $this->dispatchFor(self::ORDER_ID, 'ab12cd34');

        $this->assertTrue($json['is_stored']);
        $this->assertSame('ab12cd34', $json['run_id']);
        $this->assertSame('RuntimeException', $json['exception']);
        $this->assertSame(['A::b:1'], $json['frames']);
        $this->assertSame(['info: line'], $json['log']);
    }

    public function testDoesNotReturnTheDetailsOfAnotherOrder(): void
    {
        $this->_objectManager->get(OrderEventErrorStorage::class)->store(self::ORDER_ID, 'ab12cd34', '{}');

        $json = $this->dispatchFor(self::ORDER_ID + 1, 'ab12cd34');

        $this->assertFalse($json['is_stored']);
    }

    public function testExplainsWhyThereAreNoDetails(): void
    {
        $json = $this->dispatchFor(self::ORDER_ID, 'ffffffff');

        $this->assertFalse($json['is_stored']);
        $this->assertStringContainsString('No technical details are stored for this step.', $json['message']);
    }

    public function testIgnoresSomethingThatIsNotARunId(): void
    {
        $json = $this->dispatchFor(self::ORDER_ID, "ab12' OR 1=1");

        $this->assertFalse($json['is_stored']);
    }

    /**
     * @return array<string, mixed>
     */
    private function dispatchFor(int $orderId, string $runId): array
    {
        $this->getRequest()->setMethod('POST');
        $this->getRequest()->setParams(['order_id' => $orderId, 'run_id' => $runId]);
        $this->dispatch(self::ENDPOINT);

        return json_decode($this->getResponse()->getBody(), true);
    }
}
