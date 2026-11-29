<?php

declare(strict_types=1);

namespace Yireo\ExtensionValidationTools\Test\Integration\Console\Command;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Yireo\ExtensionValidationTools\Console\Command\RunCodingStandardCommand;
use Yireo\ExtensionValidationTools\Test\Integration\Console\FixtureModuleTrait;

final class RunCodingStandardCommandTest extends TestCase
{
    use FixtureModuleTrait;

    private const CODESNIFFER_CONFIG = BP . '/vendor/squizlabs/php_codesniffer/CodeSniffer.conf';

    protected function setUp(): void
    {
        $this->assertBinaryExists('phpcs');
        if (!is_dir(BP . '/vendor/magento/magento-coding-standard')) {
            $this->markTestSkipped('Package "magento/magento-coding-standard" is not installed');
        }

        $this->registerFixtureModule();
        $this->addCleanFixtureClass();
    }

    protected function tearDown(): void
    {
        $this->removeFixtureModule();
    }

    public function testSucceedsForCleanModule(): void
    {
        $config = $this->getCodeSnifferConfig();

        $commandTester = $this->runCommand(RunCodingStandardCommand::class, [
            'module' => $this->fixtureModuleName,
            'severity' => '10',
        ]);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode(), $commandTester->getDisplay());
        $this->assertSame($config, $this->getCodeSnifferConfig());
    }

    public function testFailsForModuleWithViolations(): void
    {
        $this->addFixtureClass(
            'Model\\Broken',
            "class Broken\n{\n    public function stop(): void\n    {\n        exit(1);\n    }\n}"
        );

        $commandTester = $this->runCommand(RunCodingStandardCommand::class, [
            'module' => $this->fixtureModuleName,
            'severity' => '10',
        ]);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode(), $commandTester->getDisplay());
        $this->assertStringContainsString('Broken.php', $commandTester->getDisplay());
    }

    private function getCodeSnifferConfig(): ?string
    {
        return is_file(self::CODESNIFFER_CONFIG) ? (string)file_get_contents(self::CODESNIFFER_CONFIG) : null;
    }
}
