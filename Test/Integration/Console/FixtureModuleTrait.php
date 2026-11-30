<?php declare(strict_types=1);

namespace Yireo\ExtensionValidationTools\Test\Integration\Console;

use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Filesystem\DirectoryList;
use Magento\Framework\Filesystem\Driver\File;
use Magento\TestFramework\Helper\Bootstrap;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

trait FixtureModuleTrait
{
    private string $fixtureModuleName = '';
    private string $fixtureModulePath = '';

    private function registerFixtureModule(): void
    {
        $this->fixtureModuleName = 'Yireo_EvtFixture' . uniqid();
        $this->fixtureModulePath = (string)realpath(sys_get_temp_dir()) . '/' . $this->fixtureModuleName;
        mkdir($this->fixtureModulePath, 0777, true);
        ComponentRegistrar::register(ComponentRegistrar::MODULE, $this->fixtureModuleName, $this->fixtureModulePath);
    }

    private function removeFixtureModule(): void
    {
        if ($this->fixtureModulePath !== '' && is_dir($this->fixtureModulePath)) {
            (new File())->deleteDirectory($this->fixtureModulePath);
        }
    }

    private function getFixtureNamespace(): string
    {
        return str_replace('_', '\\', $this->fixtureModuleName);
    }

    private function addFixtureClass(string $relativeClassName, string $body): string
    {
        $parts = explode('\\', $relativeClassName);
        $shortName = array_pop($parts);
        $namespace = implode('\\', array_merge([$this->getFixtureNamespace()], $parts));

        $file = $this->fixtureModulePath . '/' . implode('/', array_merge($parts, [$shortName . '.php']));
        $code = "<?php declare(strict_types=1);\n\nnamespace " . $namespace . ";\n\n" . $body . "\n";
        $this->addFixtureFile(substr($file, strlen($this->fixtureModulePath) + 1), $code);

        return $file;
    }

    private function addFixtureFile(string $relativePath, string $contents): void
    {
        $file = $this->fixtureModulePath . '/' . $relativePath;
        (new File())->createDirectory(dirname($file));
        file_put_contents($file, $contents);
    }

    private function addCleanFixtureClass(): void
    {
        $this->addFixtureClass(
            'Model\\Clean',
            "class Clean\n{\n    public function getValue(): int\n    {\n        return 42;\n    }\n}"
        );
    }

    private function assertBinaryExists(string $name): void
    {
        if (!is_file($this->getMagentoRoot() . '/vendor/bin/' . $name)) {
            $this->markTestSkipped('Binary "vendor/bin/' . $name . '" is not installed');
        }
    }

    private function getMagentoRoot(): string
    {
        return rtrim(Bootstrap::getObjectManager()->get(DirectoryList::class)->getRoot(), '/');
    }

    /**
     * @param class-string<Command> $commandClass
     * @param array<string, string> $input
     */
    private function runCommand(string $commandClass, array $input): CommandTester
    {
        $commandTester = new CommandTester(Bootstrap::getObjectManager()->create($commandClass));
        $commandTester->execute($input);

        return $commandTester;
    }
}
