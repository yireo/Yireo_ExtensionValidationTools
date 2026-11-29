<?php

declare(strict_types=1);

namespace Yireo\ExtensionValidationTools\Test\Integration\Console\Command;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Yireo\ExtensionValidationTools\Console\Command\GenerateUnitTestCommand;
use Yireo\ExtensionValidationTools\Console\OutputSanitizer;
use Yireo\ExtensionValidationTools\Test\Integration\Console\FixtureModuleTrait;

final class GenerateUnitTestCommandTest extends TestCase
{
    use FixtureModuleTrait;

    protected function setUp(): void
    {
        $this->registerFixtureModule();
    }

    protected function tearDown(): void
    {
        $this->removeFixtureModule();
    }

    public function testGeneratesUnitTestForClassOfRegisteredModule(): void
    {
        require_once $this->addFixtureClass(
            'Model\\Calculator',
            "class Calculator\n{\n    public function add(int \$a, int \$b): int\n    {\n        return \$a + \$b;\n    }\n}"
        );

        $commandTester = $this->runCommand(GenerateUnitTestCommand::class, [
            '--module' => $this->fixtureModuleName,
            '--class' => $this->getFixtureNamespace() . '\\Model\\Calculator',
        ]);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode(), $commandTester->getDisplay());
        $testFile = $this->fixtureModulePath . '/Test/Unit/Model/CalculatorTest.php';
        $this->assertFileExists($testFile);

        $code = (string)file_get_contents($testFile);
        $this->assertStringContainsString('namespace ' . $this->getFixtureNamespace() . '\\Test\\Unit\\Model;', $code);
        $this->assertStringContainsString('class CalculatorTest extends TestCase', $code);
        $this->assertStringContainsString('public function testAdd(): void', $code);
        $this->assertNotEmpty(token_get_all($code, TOKEN_PARSE));
    }

    public function testDoesNotOverwriteExistingTestOfThisModule(): void
    {
        $existingTest = dirname(__DIR__, 3) . '/Unit/Console/OutputSanitizerTest.php';
        $this->assertFileExists($existingTest);
        $original = file_get_contents($existingTest);

        $commandTester = $this->runCommand(GenerateUnitTestCommand::class, [
            '--module' => 'Yireo_ExtensionValidationTools',
            '--class' => OutputSanitizer::class,
        ]);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertStringContainsString('Unit test already exists', $commandTester->getDisplay());
        $this->assertSame($original, file_get_contents($existingTest));
    }

    public function testRejectsClassOfOtherModule(): void
    {
        $commandTester = $this->runCommand(GenerateUnitTestCommand::class, [
            '--module' => $this->fixtureModuleName,
            '--class' => OutputSanitizer::class,
        ]);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('does not belong to namespace', $commandTester->getDisplay());
        $this->assertDirectoryDoesNotExist($this->fixtureModulePath . '/Test');
    }
}
