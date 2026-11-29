<?php

declare(strict_types=1);

namespace Yireo\ExtensionValidationTools\Test\Integration\Console\Command;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Yireo\ExtensionValidationTools\Console\Command\RunUnitTestCommand;
use Yireo\ExtensionValidationTools\Test\Integration\Console\FixtureModuleTrait;

final class RunUnitTestCommandTest extends TestCase
{
    use FixtureModuleTrait;

    protected function setUp(): void
    {
        $this->assertBinaryExists('phpunit');
        $this->registerFixtureModule();
    }

    protected function tearDown(): void
    {
        $this->removeFixtureModule();
    }

    public function testSucceedsWhenUnitTestsPass(): void
    {
        $this->addUnitTest('PassingTest', '$this->assertTrue(true);');

        $commandTester = $this->runCommand(RunUnitTestCommand::class, ['module' => $this->fixtureModuleName]);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode(), $commandTester->getDisplay());
        $this->assertStringContainsString('OK (1 test', $commandTester->getDisplay());
    }

    public function testFailsWhenUnitTestFails(): void
    {
        $this->addUnitTest('PassingTest', '$this->assertTrue(true);');
        $this->addUnitTest('FailingTest', '$this->assertSame(1, 2, "EVT fixture failure");');

        $commandTester = $this->runCommand(RunUnitTestCommand::class, ['module' => $this->fixtureModuleName]);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode(), $commandTester->getDisplay());
        $this->assertStringContainsString('EVT fixture failure', $commandTester->getDisplay());
    }

    public function testSucceedsWithoutUnitTests(): void
    {
        $commandTester = $this->runCommand(RunUnitTestCommand::class, ['module' => $this->fixtureModuleName]);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertStringContainsString('No unit tests found', $commandTester->getDisplay());
    }

    private function addUnitTest(string $className, string $body): void
    {
        $this->addFixtureClass(
            'Test\\Unit\\' . $className,
            "use PHPUnit\\Framework\\TestCase;\n\n"
            . "class " . $className . " extends TestCase\n{\n"
            . "    public function testFixture(): void\n    {\n        " . $body . "\n    }\n}"
        );
    }
}
