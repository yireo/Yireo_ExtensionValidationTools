<?php

declare(strict_types=1);

namespace Yireo\ExtensionValidationTools\Test\Integration\Console\Command;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Yireo\ExtensionValidationTools\Console\Command\RunPhpStanCommand;
use Yireo\ExtensionValidationTools\Test\Integration\Console\FixtureModuleTrait;

class RunPhpStanCommandTest extends TestCase
{
    use FixtureModuleTrait;

    protected function setUp(): void
    {
        $this->assertBinaryExists('phpstan');
        $this->registerFixtureModule();
        $this->addCleanFixtureClass();
    }

    protected function tearDown(): void
    {
        $this->removeFixtureModule();
    }

    public function testSucceedsForCleanModule(): void
    {
        $hadConfiguration = is_file($this->getMagentoRoot() . '/phpstan.neon');

        $commandTester = $this->runCommand(RunPhpStanCommand::class, ['module' => $this->fixtureModuleName]);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode(), $commandTester->getDisplay());
        $this->assertSame($hadConfiguration, is_file($this->getMagentoRoot() . '/phpstan.neon'));
    }

    public function testFailsForModuleWithErrors(): void
    {
        $this->addFixtureClass(
            'Model\\Broken',
            "class Broken\n{\n    public function getValue(): int\n    {\n        return \$this->doesNotExist();\n    }\n}"
        );

        $commandTester = $this->runCommand(RunPhpStanCommand::class, ['module' => $this->fixtureModuleName]);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode(), $commandTester->getDisplay());
        $this->assertStringContainsString('Broken.php', $commandTester->getDisplay());
        $this->assertStringContainsString('doesNotExist', $commandTester->getDisplay());
    }
}
