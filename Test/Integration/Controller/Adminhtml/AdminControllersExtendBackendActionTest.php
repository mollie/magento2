<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Test\Integration\Controller\Adminhtml;

use Magento\Backend\App\Action;
use Magento\Framework\Component\ComponentRegistrar;
use Mollie\Payment\Test\Integration\IntegrationTestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

class AdminControllersExtendBackendActionTest extends IntegrationTestCase
{
    private const MODULE_NAME = 'Mollie_Payment';
    private const CONTROLLER_DIRECTORY = 'Controller/Adminhtml';
    private const CONTROLLER_NAMESPACE = 'Mollie\\Payment\\Controller\\Adminhtml\\';

    public function testEveryAdminControllerExtendsTheBackendAction(): void
    {
        $controllers = $this->getAdminControllers();

        $withoutBackendAction = array_values(array_filter(
            $controllers,
            static fn (string $controller): bool => !is_subclass_of($controller, Action::class)
        ));

        $this->assertNotSame([], $controllers);
        $this->assertSame([], $withoutBackendAction);
    }

    /**
     * @return string[]
     */
    private function getAdminControllers(): array
    {
        $directory = $this->getControllerDirectory();
        $files = array_filter(
            iterator_to_array(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory)), false),
            static fn (SplFileInfo $file): bool => $file->isFile() && $file->getExtension() === 'php'
        );

        return array_values(array_map(
            static fn (SplFileInfo $file): string => self::CONTROLLER_NAMESPACE . str_replace(
                '/',
                '\\',
                substr($file->getPathname(), strlen($directory) + 1, -4)
            ),
            $files
        ));
    }

    private function getControllerDirectory(): string
    {
        return $this->objectManager->get(ComponentRegistrar::class)
            ->getPath(ComponentRegistrar::MODULE, self::MODULE_NAME) . '/' . self::CONTROLLER_DIRECTORY;
    }
}
