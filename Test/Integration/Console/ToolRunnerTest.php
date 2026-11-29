<?php

declare(strict_types=1);

namespace Yireo\ExtensionValidationTools\Test\Integration\Console;

use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Yireo\ExtensionValidationTools\Console\ToolRunner;

final class ToolRunnerTest extends TestCase
{
    public function testUsesMagentoRoot(): void
    {
        $toolRunner = Bootstrap::getObjectManager()->get(ToolRunner::class);

        $this->assertSame(rtrim(BP, '/') . '/composer.json', $toolRunner->getRootPath('composer.json'));
        $this->assertSame(realpath(BP), realpath(trim($toolRunner->run('pwd', []))));
    }

    public function testFindsPhpUnitBinary(): void
    {
        $toolRunner = Bootstrap::getObjectManager()->get(ToolRunner::class);

        $this->assertFileExists($toolRunner->getBinary('phpunit'));
    }
}
