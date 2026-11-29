<?php

declare(strict_types=1);

namespace Yireo\ExtensionValidationTools\Test\Integration\Console\Command;

use Magento\Framework\Console\CommandListInterface;
use Magento\Framework\Filesystem\DirectoryList;
use Magento\Framework\ObjectManager\ConfigInterface as ObjectManagerConfig;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Yireo\ExtensionValidationTools\Console\Command\GenerateUnitTestCommand;
use Yireo\ExtensionValidationTools\Console\Command\RunCodingStandardCommand;
use Yireo\ExtensionValidationTools\Console\Command\RunPhpStanCommand;
use Yireo\ExtensionValidationTools\Console\Command\RunUnitTestCommand;
use Yireo\ExtensionValidationTools\Console\Command\VersionMatchCommand;
use Yireo\ExtensionValidationTools\Console\ToolRunner;

final class CommandListTest extends TestCase
{
    /**
     * @param class-string<Command> $className
     */
    #[DataProvider('commandProvider')]
    public function testCommandIsRegistered(string $itemName, string $className, string $commandName): void
    {
        $commands = Bootstrap::getObjectManager()->get(CommandListInterface::class)->getCommands();
        $command = $commands[$itemName] ?? null;

        $this->assertInstanceOf($className, $command);
        $this->assertSame($commandName, $command->getName());
    }

    /**
     * @return array<string, array{string, class-string<Command>, string}>
     */
    public static function commandProvider(): array
    {
        return [
            'version_match' => [
                'extension:validate_version_match',
                VersionMatchCommand::class,
                'yireo_extension_validate:version_match',
            ],
            'generate-unit-test' => [
                'extension:validate_generate_unit_test',
                GenerateUnitTestCommand::class,
                'yireo_extension_validate:generate-unit-test',
            ],
            'phpcs' => ['extension:validate_run_phpcs', RunCodingStandardCommand::class, 'yireo_extension_validate:phpcs'],
            'phpstan' => ['extension:validate_run_phpstan', RunPhpStanCommand::class, 'yireo_extension_validate:phpstan'],
            'unit' => ['extension:validate_run_unit_test', RunUnitTestCommand::class, 'yireo_extension_validate:unit'],
        ];
    }

    public function testDirectoryListIsInjectedAsProxy(): void
    {
        $arguments = Bootstrap::getObjectManager()->get(ObjectManagerConfig::class)->getArguments(ToolRunner::class);

        $this->assertSame(DirectoryList::class . '\\Proxy', ltrim((string)($arguments['directoryList']['instance'] ?? ''), '\\'));
    }
}
