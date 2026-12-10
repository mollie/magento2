<?php
/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Test\Fakes\Service\Mollie;

use Mollie\Payment\Service\Mollie\GetIssuers;

class GetIssuersFake extends GetIssuers
{
    /**
     * @var array<string, list<array<string, mixed>>>
     */
    private array $issuers = [];

    /**
     * @var list<string>
     */
    private array $requestedMethods = [];

    /**
     * @param list<array<string, mixed>> $issuers
     */
    public function withIssuers(string $method, array $issuers): void
    {
        $this->issuers[$method] = $issuers;
    }

    public function execute(string $method, string $type): ?array
    {
        $this->requestedMethods[] = $method;

        return $this->issuers[$method] ?? null;
    }

    /**
     * @return list<string>
     */
    public function getRequestedMethods(): array
    {
        return $this->requestedMethods;
    }
}
