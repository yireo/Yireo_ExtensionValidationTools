<?php declare(strict_types=1);

namespace Yireo\ExtensionValidationTools\Test\Unit\Console;

use InvalidArgumentException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Filesystem\DirectoryList;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\Phrase;
use Magento\Framework\Shell;
use Magento\Framework\Shell\CommandRenderer;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\BufferedOutput;
use Yireo\ExtensionValidationTools\Console\ToolRunner;

class ToolRunnerTest extends TestCase
{
    public function testRunEscapesArgumentsAndRunsFromRoot(): void
    {
        $root = (string)realpath(sys_get_temp_dir());
        $toolRunner = new ToolRunner(new Shell(new CommandRenderer()), $this->getDirectoryList($root));

        $this->assertSame('$(echo pwned);id', $toolRunner->run('printf %s', ['$(echo pwned);id']));
        $this->assertSame($root, $toolRunner->run('pwd', []));
    }

    public function testExecuteReturnsFailureAndPrintsToolOutput(): void
    {
        $toolRunner = new ToolRunner(new Shell(new CommandRenderer()), $this->getDirectoryList(sys_get_temp_dir()));
        $output = new BufferedOutput();

        $this->assertSame(Command::FAILURE, $toolRunner->execute('sh -c %s', ['echo "<error>oops"; exit 3'], $output));
        $this->assertStringContainsString('<error>oops', $output->fetch());
    }

    public function testExecuteReturnsSuccess(): void
    {
        $toolRunner = new ToolRunner(new Shell(new CommandRenderer()), $this->getDirectoryList(sys_get_temp_dir()));
        $output = new BufferedOutput();

        $this->assertSame(Command::SUCCESS, $toolRunner->execute('printf %s', ['done'], $output));
        $this->assertStringContainsString('done', $output->fetch());
    }

    public function testGetBinaryThrowsWhenMissing(): void
    {
        $toolRunner = new ToolRunner($this->createStub(Shell::class), $this->getDirectoryList('/does/not/exist'));

        $this->expectException(InvalidArgumentException::class);
        $toolRunner->getBinary('phpcs');
    }

    public function testGetRootPathStripsTrailingSlash(): void
    {
        $toolRunner = new ToolRunner($this->createStub(Shell::class), $this->getDirectoryList('/var/www/html/'));

        $this->assertSame('/var/www/html/vendor/bin/phpcs', $toolRunner->getRootPath('vendor/bin/phpcs'));
    }

    public function testGetBinaryReturnsExistingBinary(): void
    {
        $root = sys_get_temp_dir() . '/yireo-evt-root-' . uniqid();
        mkdir($root . '/vendor/bin', 0777, true);
        touch($root . '/vendor/bin/phpstan');

        $toolRunner = new ToolRunner($this->createStub(Shell::class), $this->getDirectoryList($root));
        try {
            $this->assertSame($root . '/vendor/bin/phpstan', $toolRunner->getBinary('phpstan'));
        } finally {
            (new File())->deleteDirectory($root);
        }
    }

    public function testExecutePrintsOwnMessageWithoutPreviousException(): void
    {
        $shell = $this->createStub(Shell::class);
        $shell->method('execute')->willThrowException(new LocalizedException(new Phrase('Shell is not available')));
        $toolRunner = new ToolRunner($shell, $this->getDirectoryList(sys_get_temp_dir()));
        $output = new BufferedOutput();

        $this->assertSame(Command::FAILURE, $toolRunner->execute('true', [], $output));
        $this->assertStringContainsString('Shell is not available', $output->fetch());
    }

    private function getDirectoryList(string $root): DirectoryList
    {
        $directoryList = $this->createStub(DirectoryList::class);
        $directoryList->method('getRoot')->willReturn($root);
        return $directoryList;
    }
}
