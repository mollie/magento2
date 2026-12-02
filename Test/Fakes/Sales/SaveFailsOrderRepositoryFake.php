<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Test\Fakes\Sales;

use Magento\Framework\Api\SearchCriteriaInterface;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\Data\OrderSearchResultInterface;
use Magento\Sales\Api\OrderRepositoryInterface;

class SaveFailsOrderRepositoryFake implements OrderRepositoryInterface
{
    public function __construct(
        private readonly OrderRepositoryInterface $repository,
    ) {
    }

    public function getList(SearchCriteriaInterface $searchCriteria): OrderSearchResultInterface
    {
        return $this->repository->getList($searchCriteria);
    }

    public function get($id): OrderInterface
    {
        return $this->repository->get($id);
    }

    public function delete(OrderInterface $entity): bool
    {
        return $this->repository->delete($entity);
    }

    public function save(OrderInterface $entity): OrderInterface
    {
        throw new CouldNotSaveException(__('[TEST] Saving the order failed'));
    }
}
