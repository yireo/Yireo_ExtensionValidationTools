<?php declare(strict_types=1);

namespace Yireo\ExtensionValidationTools\Test\Unit\Console\Command;

use Magento\Framework\Filesystem\Driver\File;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Yireo\ExtensionChecker\Composer\ComposerFile;
use Yireo\ExtensionChecker\Composer\ComposerFileFactory;
use Yireo\ExtensionChecker\Composer\ComposerProvider;
use Yireo\ExtensionChecker\Exception\ComposerException;
use Yireo\ExtensionValidationTools\Console\Command\VersionMatchCommand;

class VersionMatchCommandTest extends TestCase
{
    private string $folder = '';

    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/yireo-evt-composer-' . uniqid();
        mkdir($this->folder);
        file_put_contents($this->folder . '/composer.json', '{}');
        file_put_contents($this->folder . '/env.php', '<?php return [];');
    }

    protected function tearDown(): void
    {
        (new File())->deleteDirectory($this->folder);
    }

    public function testRejectsFileThatIsNotComposerJson(): void
    {
        $composerFileFactory = $this->createMock(ComposerFileFactory::class);
        $composerFileFactory->expects($this->never())->method('create');
        $command = new VersionMatchCommand($composerFileFactory, $this->createStub(ComposerProvider::class));

        $commandTester = new CommandTester($command);
        $this->assertSame(Command::FAILURE, $commandTester->execute(['composer_file' => $this->folder . '/env.php']));
        $this->assertSame(Command::FAILURE, $commandTester->execute(['composer_file' => $this->folder . '/missing/composer.json']));
    }

    public function testSucceedsWhenAllRequirementsMatch(): void
    {
        $commandTester = $this->getCommandTester(['php' => '^8.1', 'ext-json' => '*', 'foo/bar' => '^1.0']);
        $this->assertSame(Command::SUCCESS, $commandTester->execute(['composer_file' => $this->folder . '/composer.json']));
        $this->assertSame('', $commandTester->getDisplay());
    }

    public function testFailsWhenRequirementDoesNotMatch(): void
    {
        $commandTester = $this->getCommandTester(['foo/bar' => '^2.0', 'foo/missing' => '*']);
        $this->assertSame(Command::FAILURE, $commandTester->execute(['composer_file' => $this->folder . '/composer.json']));
        $this->assertStringContainsString('"foo/bar:1.2.3" does not match required version "^2.0"', $commandTester->getDisplay());
        $this->assertStringContainsString('"foo/missing" is not found in project', $commandTester->getDisplay());
    }

    public function testHandlesInvalidConstraint(): void
    {
        $commandTester = $this->getCommandTester(['foo/bar' => 'not a version!!']);
        $this->assertSame(Command::FAILURE, $commandTester->execute(['composer_file' => $this->folder . '/composer.json']));
        $this->assertStringContainsString('Invalid version constraint for "foo/bar"', $commandTester->getDisplay());
    }

    public function testEscapesConsoleMarkup(): void
    {
        $commandTester = $this->getCommandTester(["<error>evil\e[2J" => '*']);
        $this->assertSame(Command::FAILURE, $commandTester->execute(['composer_file' => $this->folder . '/composer.json']));
        $this->assertStringContainsString('"<error>evil[2J" is not found in project', $commandTester->getDisplay());
    }

    public function testSkipsPlatformPackages(): void
    {
        $commandTester = $this->getCommandTester([
            'php-64bit' => '*',
            'lib-icu' => '^70.0',
            'composer' => '^2.0',
            'composer-plugin-api' => '^2.0',
            'composer-runtime-api' => '^2.2',
        ]);
        $this->assertSame(Command::SUCCESS, $commandTester->execute(['composer_file' => $this->folder . '/composer.json']));
        $this->assertSame('', $commandTester->getDisplay());
    }

    public function testMatchesIdenticalVersionString(): void
    {
        $composerProvider = $this->createStub(ComposerProvider::class);
        $composerProvider->method('getComposerPackages')->willReturn([['name' => 'foo/bar', 'version' => 'dev-main']]);

        $commandTester = $this->getCommandTester(['foo/bar' => 'dev-main'], $composerProvider);
        $this->assertSame(Command::SUCCESS, $commandTester->execute(['composer_file' => $this->folder . '/composer.json']));
    }

    public function testIgnoresCommitReferenceOfDevVersions(): void
    {
        $composerProvider = $this->createStub(ComposerProvider::class);
        $composerProvider->method('getComposerPackages')->willReturn([
            ['name' => 'foo/bar', 'version' => 'dev-main e6f8ac7'],
            ['name' => 'foo/baz', 'version' => '4.21.x-dev b94d879'],
        ]);

        $commandTester = $this->getCommandTester(['foo/bar' => '*', 'foo/baz' => '^5.0'], $composerProvider);
        $this->assertSame(Command::FAILURE, $commandTester->execute(['composer_file' => $this->folder . '/composer.json']));
        $this->assertSame(
            'ERROR: "foo/baz:4.21.x-dev" does not match required version "^5.0"',
            trim($commandTester->getDisplay(), " \f\n\r\t\v\x00")
        );
    }

    public function testSucceedsWithEmptyRequirements(): void
    {
        $commandTester = $this->getCommandTester([]);
        $this->assertSame(Command::SUCCESS, $commandTester->execute(['composer_file' => $this->folder . '/composer.json']));
    }

    public function testFailsWhenRequireIsNotAList(): void
    {
        $commandTester = $this->getCommandTester('foo/bar');
        $this->assertSame(Command::FAILURE, $commandTester->execute(['composer_file' => $this->folder . '/composer.json']));
        $this->assertStringContainsString('The "require" section is not a list of packages', $commandTester->getDisplay());
    }

    public function testRejectsNonStringVersion(): void
    {
        $commandTester = $this->getCommandTester(['foo/bar' => ['^1.0']]);
        $this->assertSame(Command::FAILURE, $commandTester->execute(['composer_file' => $this->folder . '/composer.json']));
        $this->assertStringContainsString('Invalid requirement "foo/bar"', $commandTester->getDisplay());
    }

    public function testFailsWhenComposerFileCannotBeRead(): void
    {
        $composerFileFactory = $this->createStub(ComposerFileFactory::class);
        $composerFileFactory->method('create')->willThrowException(new RuntimeException("Broken <error>JSON\e[2J"));
        $command = new VersionMatchCommand($composerFileFactory, $this->createStub(ComposerProvider::class));

        $commandTester = new CommandTester($command);
        $this->assertSame(Command::FAILURE, $commandTester->execute(['composer_file' => $this->folder . '/composer.json']));
        $this->assertStringContainsString('ERROR: Broken <error>JSON[2J', $commandTester->getDisplay());
    }

    public function testFailsWhenInstalledPackagesCannotBeRead(): void
    {
        $composerProvider = $this->createStub(ComposerProvider::class);
        $composerProvider->method('getComposerPackages')->willThrowException(
            new ComposerException('No installed packages found')
        );

        $commandTester = $this->getCommandTester(['foo/bar' => '^1.0'], $composerProvider);
        $this->assertSame(Command::FAILURE, $commandTester->execute(['composer_file' => $this->folder . '/composer.json']));
        $this->assertStringContainsString('ERROR: No installed packages found', $commandTester->getDisplay());
    }

    private function getCommandTester(mixed $requirements, ?ComposerProvider $composerProvider = null): CommandTester
    {
        $composerFile = $this->createMock(ComposerFile::class);
        $composerFile->expects($this->once())->method('get')->with('require')->willReturn($requirements);

        $composerFileFactory = $this->createMock(ComposerFileFactory::class);
        $composerFileFactory->expects($this->once())->method('create')->with(realpath($this->folder . '/composer.json'))->willReturn($composerFile);

        if ($composerProvider === null) {
            $composerProvider = $this->createStub(ComposerProvider::class);
            $composerProvider->method('getComposerPackages')->willReturn([['name' => 'foo/bar', 'version' => '1.2.3']]);
        }

        return new CommandTester(new VersionMatchCommand($composerFileFactory, $composerProvider));
    }
}
