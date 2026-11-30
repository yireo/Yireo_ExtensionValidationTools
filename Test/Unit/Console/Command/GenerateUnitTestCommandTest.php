<?php declare(strict_types=1);

namespace Yireo\ExtensionValidationTools\Test\Unit\Console\Command;

use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\Filesystem\DriverPool;
use Magento\Framework\Filesystem\File\WriteFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Yireo\ExtensionValidationTools\Console\Command\GenerateUnitTestCommand;
use Yireo\ExtensionValidationTools\Console\ModuleResolver;

class GenerateUnitTestCommandTest extends TestCase
{
    private const FIXTURE_CLASS = 'Yireo\\EvtFixture\\Model\\Foo';

    private const FIXTURE_FILES = [
        'Model/Foo.php' => "class Foo {\n"
            . "public function __construct() {}\npublic function bar() {}\nprivate function secret() {}\n}\n",
        'Model/AbstractFoo.php' => "abstract class AbstractFoo {\npublic function inherited() {}\n}\n",
        'Model/FooInterface.php' => "interface FooInterface {}\n",
        'Model/FooTrait.php' => "trait FooTrait {}\n",
        'Model/FooEnum.php' => "enum FooEnum {\ncase Bar;\n}\n",
        'Model/Sub/Baz.php' => "class Baz extends \\Yireo\\EvtFixture\\Model\\AbstractFoo {\n"
            . "public function qux() {}\nprotected function hidden() {}\n}\n",
        'Blocked/Qux.php' => "class Qux {\npublic function quux() {}\n}\n",
    ];

    private static string $modulePath = '';

    public static function setUpBeforeClass(): void
    {
        self::$modulePath = (string)realpath(sys_get_temp_dir()) . '/yireo-evt-fixture-' . uniqid();
        foreach (self::FIXTURE_FILES as $file => $code) {
            $namespace = 'Yireo\\EvtFixture\\' . str_replace('/', '\\', dirname($file));
            (new File())->createDirectory(self::$modulePath . '/' . dirname($file));
            file_put_contents(self::$modulePath . '/' . $file, "<?php\nnamespace " . $namespace . ";\n" . $code);
        }

        foreach (array_keys(self::FIXTURE_FILES) as $file) {
            require_once self::$modulePath . '/' . $file;
        }
    }

    public static function tearDownAfterClass(): void
    {
        (new File())->deleteDirectory(self::$modulePath);
    }

    public function testGeneratesUnitTestOnlyOnce(): void
    {
        $testFile = self::$modulePath . '/Test/Unit/Model/FooTest.php';

        $commandTester = $this->getCommandTester(self::$modulePath);
        $this->assertSame(Command::SUCCESS, $commandTester->execute(['--module' => 'Yireo_EvtFixture', '--class' => self::FIXTURE_CLASS]));
        $this->assertStringContainsString('Unit test generated', $commandTester->getDisplay());

        $code = (string)file_get_contents($testFile);
        $this->assertStringContainsString('namespace Yireo\\EvtFixture\\Test\\Unit\\Model;', $code);
        $this->assertStringContainsString('function testBar(): void', $code);
        $this->assertStringContainsString('$this->markTestIncomplete(', $code);
        $this->assertStringNotContainsString('testSecret', $code);
        $this->assertStringNotContainsString('test__construct', $code);
        $this->assertIsValidPhp($code);

        $this->assertSame(Command::SUCCESS, $commandTester->execute(['--module' => 'Yireo_EvtFixture', '--class' => self::FIXTURE_CLASS]));
        $this->assertStringContainsString('Unit test already exists', $commandTester->getDisplay());
        $this->assertSame($code, file_get_contents($testFile));
    }

    public function testGeneratesNestedTestWithoutInheritedOrProtectedMethods(): void
    {
        $commandTester = $this->getCommandTester(self::$modulePath);
        $this->assertSame(
            Command::SUCCESS,
            $commandTester->execute(['--module' => 'Yireo_EvtFixture', '--class' => '\\Yireo\\EvtFixture\\Model\\Sub\\Baz'])
        );

        $code = (string)file_get_contents(self::$modulePath . '/Test/Unit/Model/Sub/BazTest.php');
        $this->assertStringContainsString('namespace Yireo\\EvtFixture\\Test\\Unit\\Model\\Sub;', $code);
        $this->assertStringContainsString('use Yireo\\EvtFixture\\Model\\Sub\\Baz;', $code);
        $this->assertStringContainsString('function testQux(): void', $code);
        $this->assertStringNotContainsString('testInherited', $code);
        $this->assertStringNotContainsString('testHidden', $code);
        $this->assertIsValidPhp($code);
    }

    public function testFailsWhenTestFolderCannotBeCreated(): void
    {
        (new File())->createDirectory(self::$modulePath . '/Test/Unit');
        touch(self::$modulePath . '/Test/Unit/Blocked');

        $commandTester = $this->getCommandTester(self::$modulePath);
        $this->assertSame(
            Command::FAILURE,
            $commandTester->execute(['--module' => 'Yireo_EvtFixture', '--class' => 'Yireo\\EvtFixture\\Blocked\\Qux'])
        );
        $this->assertStringContainsString('cannot be created', $commandTester->getDisplay());
    }

    #[DataProvider('getInvalidInput')]
    public function testRejectsInvalidInput(string $module, string $class, string $message): void
    {
        $commandTester = $this->getCommandTester(self::$modulePath);
        $this->assertSame(Command::FAILURE, $commandTester->execute(['--module' => $module, '--class' => $class]));
        $this->assertStringContainsString($message, $commandTester->getDisplay());
    }

    public static function getInvalidInput(): array
    {
        return [
            'unknown module' => ['Yireo_Unknown', self::FIXTURE_CLASS, 'is not found'],
            'invalid module' => ['../Yireo', self::FIXTURE_CLASS, 'Invalid module name'],
            'class of other module' => ['Yireo_EvtFixture', 'Magento\\Framework\\Shell', 'does not belong'],
            'unknown class' => ['Yireo_EvtFixture', 'Yireo\\EvtFixture\\Model\\Nope', 'does not exist'],
            'invalid class' => ['Yireo_EvtFixture', 'Yireo\\EvtFixture\\..\\Foo', 'Invalid class name'],
            'interface' => ['Yireo_EvtFixture', 'Yireo\\EvtFixture\\Model\\FooInterface', 'is not a class'],
            'trait' => ['Yireo_EvtFixture', 'Yireo\\EvtFixture\\Model\\FooTrait', 'is not a class'],
            'enum' => ['Yireo_EvtFixture', 'Yireo\\EvtFixture\\Model\\FooEnum', 'is not a class'],
            'abstract class' => ['Yireo_EvtFixture', 'Yireo\\EvtFixture\\Model\\AbstractFoo', 'is abstract'],
        ];
    }

    public function testRejectsClassOutsideModuleFolder(): void
    {
        $otherPath = self::$modulePath . '-other';
        mkdir($otherPath);

        $commandTester = $this->getCommandTester($otherPath);
        $this->assertSame(Command::FAILURE, $commandTester->execute(['--module' => 'Yireo_EvtFixture', '--class' => self::FIXTURE_CLASS]));
        $this->assertStringContainsString('is not defined in the module folder', $commandTester->getDisplay());
        rmdir($otherPath);
    }

    private function assertIsValidPhp(string $code): void
    {
        $this->assertNotEmpty(token_get_all($code, TOKEN_PARSE));
    }

    private function getCommandTester(string $modulePath): CommandTester
    {
        $componentRegistrar = $this->createStub(ComponentRegistrar::class);
        $componentRegistrar->method('getPath')->willReturnCallback(
            fn ($type, $name) => $name === 'Yireo_EvtFixture' ? $modulePath : null
        );

        $command = new GenerateUnitTestCommand(
            new ModuleResolver($componentRegistrar),
            new WriteFactory(new DriverPool()),
            new File()
        );

        return new CommandTester($command);
    }
}
