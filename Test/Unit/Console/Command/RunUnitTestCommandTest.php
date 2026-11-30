<?php declare(strict_types=1);

namespace Yireo\ExtensionValidationTools\Test\Unit\Console\Command;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Phrase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Yireo\ExtensionValidationTools\Console\Command\RunUnitTestCommand;

class RunUnitTestCommandTest extends AbstractToolCommandTestCase
{
    public function testSucceedsWithoutUnitTests(): void
    {
        $this->shell->expects($this->never())->method('execute');

        $commandTester = $this->getCommandTester();
        $this->assertSame(Command::SUCCESS, $commandTester->execute(['module' => 'Yireo_Example']));
        $this->assertStringContainsString('No unit tests found', $commandTester->getDisplay());
    }

    public function testRunsPhpUnitWithEscapedArguments(): void
    {
        mkdir($this->modulePath . '/Test/Unit', 0777, true);
        $this->recordShellCalls();

        $this->assertSame(Command::SUCCESS, $this->getCommandTester()->execute(['module' => 'Yireo_Example']));

        [$command, $arguments] = $this->shellCalls[0];
        $this->assertSame('cd %s && %s %s --colors=always %s', $command);
        $this->assertSame(
            [$this->root, PHP_BINARY, $this->root . '/vendor/bin/phpunit', realpath($this->modulePath) . '/Test/Unit/'],
            $arguments
        );
    }

    #[DataProvider('getConfigurationFiles')]
    public function testUsesMagentoUnitTestConfiguration(array $files, string $expectedFile): void
    {
        mkdir($this->modulePath . '/Test/Unit', 0777, true);
        mkdir($this->root . '/dev/tests/unit', 0777, true);
        foreach ($files as $file) {
            touch($this->root . '/dev/tests/unit/' . $file);
        }
        $this->recordShellCalls();

        $this->assertSame(Command::SUCCESS, $this->getCommandTester()->execute(['module' => 'Yireo_Example']));

        [$command, $arguments] = $this->shellCalls[0];
        $this->assertSame('cd %s && %s %s -c %s --no-extensions --colors=always %s', $command);
        $this->assertSame(
            [
                $this->root,
                PHP_BINARY,
                $this->root . '/vendor/bin/phpunit',
                $this->root . '/dev/tests/unit/' . $expectedFile,
                realpath($this->modulePath) . '/Test/Unit/',
            ],
            $arguments
        );
    }

    public static function getConfigurationFiles(): array
    {
        return [
            'dist only' => [['phpunit.xml.dist'], 'phpunit.xml.dist'],
            'local overrides dist' => [['phpunit.xml', 'phpunit.xml.dist'], 'phpunit.xml'],
        ];
    }

    public function testReturnsFailureWhenPhpUnitFails(): void
    {
        mkdir($this->modulePath . '/Test/Unit', 0777, true);
        $this->shell->expects($this->once())->method('execute')->willThrowException(
            new LocalizedException(new Phrase('Command returned non-zero exit code'), new \Exception('FAILURES! Tests: 1', 1))
        );

        $commandTester = $this->getCommandTester();
        $this->assertSame(Command::FAILURE, $commandTester->execute(['module' => 'Yireo_Example']));
        $this->assertStringContainsString('FAILURES! Tests: 1', $commandTester->getDisplay());
    }

    public function testFailsWhenPhpUnitIsMissing(): void
    {
        unlink($this->root . '/vendor/bin/phpunit');
        $this->shell->expects($this->never())->method('execute');

        $commandTester = $this->getCommandTester();
        $this->assertSame(Command::FAILURE, $commandTester->execute(['module' => 'Yireo_Example']));
        $this->assertStringContainsString('Binary "vendor/bin/phpunit" not found', $commandTester->getDisplay());
    }

    public function testRejectsInvalidModuleName(): void
    {
        $this->shell->expects($this->never())->method('execute');

        $this->assertSame(Command::FAILURE, $this->getCommandTester()->execute(['module' => 'Yireo_Example;id']));
    }

    private function getCommandTester(): CommandTester
    {
        return new CommandTester(new RunUnitTestCommand($this->getModuleResolver(), $this->getToolRunner()));
    }
}
