<?php
/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Test\Integration\Controller\Adminhtml\Log;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\WriteInterface;
use Magento\TestFramework\TestCase\AbstractBackendController;

class DebugTest extends AbstractBackendController
{
    private const LOG_FILE = 'log/mollie.log';

    private ?string $originalLog = null;

    protected function setUp(): void
    {
        parent::setUp();

        $directory = $this->getVarDirectory();
        if ($directory->isExist(self::LOG_FILE)) {
            $this->originalLog = $directory->readFile(self::LOG_FILE);
        }
    }

    protected function tearDown(): void
    {
        $directory = $this->getVarDirectory();
        $directory->delete(self::LOG_FILE);
        if ($this->originalLog !== null) {
            $directory->writeFile(self::LOG_FILE, $this->originalLog);
        }

        parent::tearDown();
    }

    public function testReturnsTheLastHundredLinesOfTheLog(): void
    {
        $lines = array_map(
            fn (int $number): string => sprintf(
                '[2026-12-07T12:00:00.000000+00:00] mollie-logger.INFO: info: line %d [] []' . PHP_EOL,
                $number,
            ),
            range(1, 150),
        );
        $this->getVarDirectory()->writeFile(self::LOG_FILE, implode('', $lines));

        $this->getRequest()->setMethod('POST');
        $this->dispatch('backend/mollie/log/debug');

        $result = json_decode($this->getResponse()->getContent(), true)['result'];

        $this->assertCount(100, $result);
        $this->assertSame('info: line 51 [] []', trim($result[0]['msg']));
        $this->assertSame('info: line 150 [] []', trim($result[99]['msg']));
        $this->assertSame('2026-12-07T12:00:00.000000+00:00', $result[0]['date']);
    }

    public function testReturnsAllLinesWhenTheLogIsShort(): void
    {
        $this->getVarDirectory()->writeFile(
            self::LOG_FILE,
            '[2026-12-07T12:00:00.000000+00:00] mollie-logger.ERROR: error: only line [] []' . PHP_EOL,
        );

        $this->getRequest()->setMethod('POST');
        $this->dispatch('backend/mollie/log/debug');

        $result = json_decode($this->getResponse()->getContent(), true)['result'];

        $this->assertCount(1, $result);
        $this->assertSame('error: only line [] []', trim($result[0]['msg']));
    }

    private function getVarDirectory(): WriteInterface
    {
        return $this->_objectManager->get(Filesystem::class)->getDirectoryWrite(DirectoryList::VAR_DIR);
    }
}
