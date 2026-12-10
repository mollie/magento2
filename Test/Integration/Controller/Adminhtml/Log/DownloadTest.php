<?php

/*
 * Copyright Magmodules.eu. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Mollie\Payment\Test\Integration\Controller\Adminhtml\Log;

use Magento\Framework\Acl\Builder as AclBuilder;
use Mollie\Payment\Service\Config\Debug\DebugBundleGenerator;
use Mollie\Payment\Test\Fakes\Service\Config\Debug\DebugBundleGeneratorFake;
use Mollie\Payment\Test\Integration\BackendControllerTestCase;

class DownloadTest extends BackendControllerTestCase
{
    private const ADMIN_RESOURCE = 'Mollie_Payment::config';
    private const DOWNLOAD_URI = 'backend/mollie/log/download';
    private const LOGIN_ACTION = 'adminhtml_auth_login';

    private ?DebugBundleGeneratorFake $generator = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->generator = $this->_objectManager->create(DebugBundleGeneratorFake::class);
        $this->_objectManager->addSharedInstance($this->generator, DebugBundleGenerator::class);
    }

    public function testForwardsToTheLoginActionWhenNotLoggedIn(): void
    {
        $this->_auth->logout();

        $this->getRequest()->setMethod('GET');
        $this->dispatch(self::DOWNLOAD_URI);

        $this->assertSame(self::LOGIN_ACTION, $this->getRequest()->getFullActionName());
        $this->assertFalse($this->generator->hasGeneratedBundle());
    }

    public function testDoesNotGenerateABundleWhenTheAdminLacksThePermission(): void
    {
        $this->_objectManager->get(AclBuilder::class)
            ->getAcl()
            ->deny($this->_auth->getUser()->getRoles(), self::ADMIN_RESOURCE);

        $this->getRequest()->setMethod('GET');
        $this->dispatch(self::DOWNLOAD_URI);

        $this->assertSame(403, $this->getResponse()->getHttpResponseCode());
        $this->assertFalse($this->generator->hasGeneratedBundle());
    }

    public function testGeneratesTheBundleForAnAllowedAdmin(): void
    {
        $this->getRequest()->setMethod('GET');
        $this->dispatch(self::DOWNLOAD_URI);

        $this->assertTrue($this->generator->hasGeneratedBundle());
    }
}
