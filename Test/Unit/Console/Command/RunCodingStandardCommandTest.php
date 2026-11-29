<?php declare(strict_types=1);

namespace Yireo\ExtensionValidationTools\Test\Unit\Console\Command;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Phrase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Yireo\ExtensionValidationTools\Console\Command\RunCodingStandardCommand;

class RunCodingStandardCommandTest extends AbstractToolCommandTestCase
{
    public function testRunsPhpcsWithEscapedArguments(): void
    {
        $this->recordShellCalls(['The installed coding standards are PSR12 and Magento2']);

        $commandTester = $this->getCommandTester();
        $this->assertSame(Command::SUCCESS, $commandTester->execute(['module' => 'Yireo_Example', 'severity' => '9']));

        $this->assertCount(2, $this->shellCalls);
        [$command, $arguments] = $this->shellCalls[1];
        $this->assertSame('cd %s && %s --standard=Magento2 --colors --severity=%s %s', $command);
        $this->assertSame([$this->root, $this->root . '/vendor/bin/phpcs', '9', realpath($this->modulePath)], $arguments);
        $this->assertArgumentsAreNotConcatenated($command);
    }

    public function testUsesRuntimeSetWhenStandardIsMissing(): void
    {
        $this->recordShellCalls(['The installed coding standards are PSR12']);

        $this->assertSame(Command::SUCCESS, $this->getCommandTester()->execute(['module' => 'Yireo_Example']));

        $this->assertCount(2, $this->shellCalls);
        [$command, $arguments] = $this->shellCalls[1];
        $this->assertStringContainsString('--runtime-set installed_paths %s', $command);
        $this->assertStringNotContainsString('--config-set', $command);
        $this->assertContains($this->root . '/vendor/magento/magento-coding-standard', $arguments);
        $this->assertContains('7', $arguments);
    }

    public function testRejectsInjectedSeverity(): void
    {
        $this->shell->expects($this->never())->method('execute');

        $commandTester = $this->getCommandTester();
        $this->assertSame(Command::FAILURE, $commandTester->execute(['module' => 'Yireo_Example', 'severity' => '7; id']));
        $this->assertStringContainsString('Severity should be an integer', $commandTester->getDisplay());
    }

    #[DataProvider('getValidSeverities')]
    public function testAcceptsSeverityBoundaries(string $severity): void
    {
        $this->recordShellCalls(['Magento2']);

        $this->assertSame(Command::SUCCESS, $this->getCommandTester()->execute(['module' => 'Yireo_Example', 'severity' => $severity]));
        $this->assertSame($severity, $this->shellCalls[1][1][2]);
    }

    public static function getValidSeverities(): array
    {
        return [['0'], ['10']];
    }

    #[DataProvider('getInvalidSeverities')]
    public function testRejectsInvalidSeverity(string $severity): void
    {
        $this->shell->expects($this->never())->method('execute');

        $this->assertSame(Command::FAILURE, $this->getCommandTester()->execute(['module' => 'Yireo_Example', 'severity' => $severity]));
    }

    public static function getInvalidSeverities(): array
    {
        return [['11'], ['abc'], ['-1']];
    }

    public function testFailsWhenPhpcsIsMissing(): void
    {
        unlink($this->root . '/vendor/bin/phpcs');
        $this->shell->expects($this->never())->method('execute');

        $commandTester = $this->getCommandTester();
        $this->assertSame(Command::FAILURE, $commandTester->execute(['module' => 'Yireo_Example']));
        $this->assertStringContainsString('Binary "vendor/bin/phpcs" not found', $commandTester->getDisplay());
    }

    public function testFailsWhenInstalledStandardsCannotBeDetected(): void
    {
        $this->shell->expects($this->once())->method('execute')->willThrowException(
            new LocalizedException(new Phrase('phpcs <error>crashed</error>'))
        );

        $commandTester = $this->getCommandTester();
        $this->assertSame(Command::FAILURE, $commandTester->execute(['module' => 'Yireo_Example']));
        $this->assertStringContainsString('phpcs <error>crashed</error>', $commandTester->getDisplay());
    }

    public function testReturnsFailureWhenPhpcsFindsViolations(): void
    {
        $calls = 0;
        $this->shell->expects($this->exactly(2))->method('execute')->willReturnCallback(
            function () use (&$calls) {
                if (++$calls === 1) {
                    return 'Magento2';
                }

                throw new LocalizedException(new Phrase('Command returned non-zero exit code'), new \Exception('FOUND 2 ERRORS', 2));
            }
        );

        $commandTester = $this->getCommandTester();
        $this->assertSame(Command::FAILURE, $commandTester->execute(['module' => 'Yireo_Example']));
        $this->assertStringContainsString('FOUND 2 ERRORS', $commandTester->getDisplay());
    }

    public function testRejectsUnknownModule(): void
    {
        $this->shell->expects($this->never())->method('execute');

        $commandTester = $this->getCommandTester();
        $this->assertSame(Command::FAILURE, $commandTester->execute(['module' => 'Yireo_Unknown']));
        $this->assertStringContainsString('is not found', $commandTester->getDisplay());
    }

    private function getCommandTester(): CommandTester
    {
        return new CommandTester(new RunCodingStandardCommand($this->getModuleResolver(), $this->getToolRunner()));
    }
}
