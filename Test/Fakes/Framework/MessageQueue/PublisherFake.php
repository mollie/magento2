<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Test\Fakes\Framework\MessageQueue;

use Magento\Framework\MessageQueue\PublisherInterface;

class PublisherFake implements PublisherInterface
{
    /**
     * @var string[]
     */
    private array $publishedTopics = [];

    public function publish($topicName, $data)
    {
        $this->publishedTopics[] = $topicName;

        return null;
    }

    /**
     * @return string[]
     */
    public function getPublishedTopics(): array
    {
        return $this->publishedTopics;
    }
}
