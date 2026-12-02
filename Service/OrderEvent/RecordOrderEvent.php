<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Service\OrderEvent;

use Mollie\Payment\Config;
use Psr\Log\LoggerInterface;
use Throwable;

class RecordOrderEvent
{
    private bool $hasReportedFailure = false;

    public function __construct(
        private readonly Config $config,
        private readonly OrderEventStorage $storage,
        private readonly BuildOrderEventRow $buildOrderEventRow,
        private readonly CurrentRun $currentRun,
        private readonly DescribeFailure $describeFailure,
        private readonly BuildErrorDetails $buildErrorDetails,
        private readonly OrderEventErrorStorage $errorStorage,
        private readonly LoggerInterface $logger,
        private readonly OrderEventConnection $orderEventConnection,
    ) {
    }

    /**
     * @param array<string, mixed> $context
     */
    public function execute(int $orderId, OrderEventType $type, array $context = []): void
    {
        if ($orderId === 0 || !$this->config->isPaymentFlowRecorded()) {
            return;
        }

        try {
            $this->writeEvent($orderId, $type, $context);
        } catch (Throwable $throwable) {
            $this->reportFailure($throwable);
        }
    }

    /**
     * @param array<string, mixed> $context
     */
    public function failed(int $orderId, OrderEventType $type, Throwable $failure, array $context = []): void
    {
        if ($orderId === 0 || !$this->config->isPaymentFlowRecorded()) {
            return;
        }

        $this->currentRun->start();

        try {
            $this->writeEvent($orderId, $type, $context + $this->describeFailure->execute($failure));
            $this->writeErrorDetails($orderId, $failure);
        } catch (Throwable $throwable) {
            $this->reportFailure($throwable);
        } finally {
            $this->endRun();
        }
    }

    /**
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    public function duringRun(callable $callback): mixed
    {
        if (!$this->config->isPaymentFlowRecorded()) {
            return $callback();
        }

        $this->currentRun->start();

        try {
            return $callback();
        } finally {
            $this->endRun();
        }
    }

    private function endRun(): void
    {
        $this->currentRun->end();
        if ($this->currentRun->id() !== null) {
            return;
        }

        $this->orderEventConnection->release();
    }

    /**
     * @param array<string, mixed> $context
     */
    private function writeEvent(int $orderId, OrderEventType $type, array $context): void
    {
        $this->storage->record($this->buildOrderEventRow->execute($orderId, $type, $context));
    }

    private function writeErrorDetails(int $orderId, Throwable $failure): void
    {
        $this->errorStorage->store(
            $orderId,
            $this->currentRun->id(),
            $this->buildErrorDetails->execute($failure, $this->currentRun->logLines()),
        );
    }

    private function reportFailure(Throwable $throwable): void
    {
        if ($this->hasReportedFailure) {
            return;
        }

        $this->hasReportedFailure = true;

        try {
            $this->logger->error(
                sprintf('Mollie: unable to record the payment flow of an order: %s', $throwable->getMessage()),
                ['exception' => $throwable],
            );
        } catch (Throwable) {
            return;
        }
    }
}
