<?php

declare(strict_types=1);

namespace Yireo\ExtensionValidationTools\Test\Integration\Console\Command;

use Magento\Framework\Filesystem\Driver\File;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Yireo\ExtensionChecker\Composer\ComposerProvider;
use Yireo\ExtensionValidationTools\Console\Command\VersionMatchCommand;
use Yireo\ExtensionValidationTools\Test\Integration\Console\FixtureModuleTrait;

class VersionMatchCommandTest extends TestCase
{
    use FixtureModuleTrait;

    private string $folder = '';

    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/yireo-evt-composer-' . uniqid();
        mkdir($this->folder);
    }

    protected function tearDown(): void
    {
        (new File())->deleteDirectory($this->folder);
    }

    public function testSucceedsWhenInstalledPackageMatches(): void
    {
        $commandTester = $this->runVersionMatch([
            'php' => '>=8.1',
            'ext-json' => '*',
            'composer-runtime-api' => '^2.0',
            'composer/semver' => '*',
            'yireo/magento2-extensionchecker' => $this->getInstalledConstraint('yireo/magento2-extensionchecker'),
        ]);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode(), $commandTester->getDisplay());
        $this->assertSame('', $commandTester->getDisplay());
    }

    public function testFailsWhenInstalledPackageDoesNotMatch(): void
    {
        $commandTester = $this->runVersionMatch(['composer/semver' => '^1.0', 'yireo/does-not-exist' => '^1.0']);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertMatchesRegularExpression(
            '/"composer\/semver:[^"]+" does not match required version "\^1\.0"/',
            $commandTester->getDisplay()
        );
        $this->assertStringContainsString('"yireo/does-not-exist" is not found in project', $commandTester->getDisplay());
    }

    private function getInstalledConstraint(string $packageName): string
    {
        $composerProvider = Bootstrap::getObjectManager()->get(ComposerProvider::class);
        $installedVersion = $composerProvider->getVersionByComposerName($packageName);
        $version = (string)preg_replace('/\s+[0-9a-f]{7,40}$/', '', $installedVersion);
        $this->assertNotSame('', $version, 'Package "' . $packageName . '" is not installed');

        if (preg_match('/^v?(\d+)\.\d+/', $version, $match) && substr($version, -4) !== '-dev') {
            return '^' . $match[1] . '.0';
        }

        return $version;
    }

    private function runVersionMatch(array $requirements): CommandTester
    {
        $composerFile = $this->folder . '/composer.json';
        file_put_contents($composerFile, json_encode(['name' => 'yireo/evt-fixture', 'require' => $requirements]));

        return $this->runCommand(VersionMatchCommand::class, ['composer_file' => $composerFile]);
    }
}
