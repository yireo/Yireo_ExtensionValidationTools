<?php

declare(strict_types=1);

namespace Yireo\ExtensionValidationTools\Test\Integration\Console;

use InvalidArgumentException;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Yireo\ExtensionValidationTools\Console\ModuleResolver;

final class ModuleResolverTest extends TestCase
{
    public function testResolvesPathOfThisModule(): void
    {
        $moduleResolver = Bootstrap::getObjectManager()->get(ModuleResolver::class);

        $this->assertSame(realpath(dirname(__DIR__, 3)), $moduleResolver->getPath('Yireo_ExtensionValidationTools'));
    }

    public function testResolvesPathOfCoreModule(): void
    {
        $moduleResolver = Bootstrap::getObjectManager()->get(ModuleResolver::class);

        $this->assertFileExists($moduleResolver->getPath('Magento_Store') . '/etc/module.xml');
    }

    public function testRejectsUnknownModule(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Module "Yireo_DoesNotExist" is not found');

        Bootstrap::getObjectManager()->get(ModuleResolver::class)->getPath('Yireo_DoesNotExist');
    }
}
