<?php

declare(strict_types=1);

namespace Yireo\ExtensionValidationTools\Test\Integration\Console;

use Magento\Framework\Filesystem\DirectoryList;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Yireo\ExtensionValidationTools\Console\ToolRunner;

class ToolRunnerTest extends TestCase
{
    public function testUsesMagentoRoot(): void
    {
        $toolRunner = Bootstrap::getObjectManager()->get(ToolRunner::class);
        $root = Bootstrap::getObjectManager()->get(DirectoryList::class)->getRoot();

        $this->assertSame(rtrim($root, '/') . '/composer.json', $toolRunner->getRootPath('composer.json'));
        $this->assertSame(realpath($root), realpath(trim($toolRunner->run('pwd', []), " \f\n\r\t\v\x00")));
        $this->assertFileExists($toolRunner->getRootPath('app/etc/di.xml'));
    }

    public function testFindsPhpUnitBinary(): void
    {
        $toolRunner = Bootstrap::getObjectManager()->get(ToolRunner::class);

        $this->assertFileExists($toolRunner->getBinary('phpunit'));
    }
}
