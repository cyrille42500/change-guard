<?php

declare(strict_types=1);

namespace ChangeGuard\Tests\Unit\File;

use ChangeGuard\File\AtomicFileWriter;
use ChangeGuard\File\FileOperationException;
use ChangeGuard\File\LocalPath;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

#[CoversClass(AtomicFileWriter::class)]
#[CoversClass(FileOperationException::class)]
#[CoversClass(LocalPath::class)]
final class AtomicFileWriterTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/change-guard-writer-'.bin2hex(random_bytes(8));
        mkdir($this->directory, 0o700);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
    }

    public function testWritesANewFile(): void
    {
        $path = $this->directory.'/baseline.json';

        (new AtomicFileWriter())->write($path, "{\"a\": 1}\n");

        self::assertSame("{\"a\": 1}\n", file_get_contents($path));
        self::assertSame(['baseline.json'], $this->listing());
    }

    public function testReplacesAnExistingFileWithExactlyTheNewContent(): void
    {
        $path = $this->directory.'/baseline.json';
        file_put_contents($path, str_repeat('previous content ', 100));

        (new AtomicFileWriter())->write($path, 'new');

        self::assertSame('new', file_get_contents($path));
        self::assertSame(['baseline.json'], $this->listing());
    }

    public function testWritesEmptyAndBinaryContent(): void
    {
        $writer = new AtomicFileWriter();

        $writer->write($this->directory.'/empty', '');
        $writer->write($this->directory.'/binary', "\x00\xFF\r\n");

        self::assertSame('', file_get_contents($this->directory.'/empty'));
        self::assertSame("\x00\xFF\r\n", file_get_contents($this->directory.'/binary'));
    }

    public function testWritesARelativePath(): void
    {
        $cwd = getcwd();
        self::assertIsString($cwd);
        chdir($this->directory);
        try {
            (new AtomicFileWriter())->write('baseline.json', 'relative');
        } finally {
            chdir($cwd);
        }

        self::assertSame('relative', file_get_contents($this->directory.'/baseline.json'));
    }

    public function testRefusesAMissingDirectory(): void
    {
        $this->assertRefused($this->directory.'/missing/baseline.json', 'cannot be written: its directory does not exist');
        self::assertSame([], $this->listing());
    }

    public function testRefusesAPathUnderARegularFile(): void
    {
        file_put_contents($this->directory.'/file', 'kept');

        $this->assertRefused($this->directory.'/file/baseline.json', 'cannot be written: its parent is not a directory');
        self::assertSame(['file'], $this->listing());
        self::assertSame('kept', file_get_contents($this->directory.'/file'));
    }

    public function testRefusesADirectory(): void
    {
        mkdir($this->directory.'/baseline.json');

        $this->assertRefused($this->directory.'/baseline.json', 'cannot be written: it is a directory');
        self::assertSame(['baseline.json'], $this->listing());
        self::assertDirectoryExists($this->directory.'/baseline.json');
    }

    public function testFailedReplaceKeepsThePreviousFileAndRemovesTheTemporaryFile(): void
    {
        $path = $this->directory.'/baseline.json';
        file_put_contents($path, 'previous');
        $temporary = null;
        $writer = new AtomicFileWriter(static function (string $from) use (&$temporary): bool {
            $temporary = $from;

            return false;
        });

        $this->assertRefused($path, 'cannot be written: it cannot be replaced', $writer);
        self::assertSame('previous', file_get_contents($path));
        self::assertSame(['baseline.json'], $this->listing());
        self::assertIsString($temporary);
        self::assertSame($this->directory, \dirname($temporary));
    }

    public function testReplacedFileKeepsItsPermissions(): void
    {
        $path = $this->directory.'/baseline.json';
        file_put_contents($path, 'previous');
        chmod($path, 0o640);

        (new AtomicFileWriter())->write($path, 'new');

        clearstatcache();
        self::assertSame('new', file_get_contents($path));
        self::assertSame(0o640, fileperms($path) & 0o7777);
    }

    public function testReplacesASymbolicLinkWithARegularFileAndLeavesItsTarget(): void
    {
        $target = $this->directory.'/target.json';
        file_put_contents($target, 'target');
        chmod($target, 0o600);
        $path = $this->directory.'/baseline.json';
        symlink($target, $path);

        (new AtomicFileWriter())->write($path, 'new');

        clearstatcache();
        self::assertFalse(is_link($path));
        self::assertSame('new', file_get_contents($path));
        self::assertSame('target', file_get_contents($target));
        self::assertSame(0o600, fileperms($target) & 0o7777);
    }

    public function testTemporaryFileIsPrivateBeforeAnyByteIsWritten(): void
    {
        $path = $this->directory.'/baseline.json';
        file_put_contents($path, 'previous');
        chmod($path, 0o600);
        $modes = [];
        $writer = new AtomicFileWriter(
            static function (string $from, string $to) use (&$modes): bool {
                clearstatcache(true, $from);
                $modes['rename'] = fileperms($from) & 0o7777;

                return rename($from, $to);
            },
            static function (string $temporary) use (&$modes): void {
                clearstatcache(true, $temporary);
                $modes['write'] = fileperms($temporary) & 0o7777;
                $modes['size'] = filesize($temporary);
            },
        );

        $this->withUmask(0o022, static fn () => $writer->write($path, 'SECRET'));

        clearstatcache();
        self::assertSame(['write' => 0o600, 'size' => 0, 'rename' => 0o600], $modes);
        self::assertSame(0o600, fileperms($path) & 0o7777);
        self::assertSame('SECRET', file_get_contents($path));
    }

    public function testNewFileGetsTheDefaultModeLessTheUmaskOnlyAfterItsContent(): void
    {
        $path = $this->directory.'/baseline.json';
        $modes = [];
        $writer = new AtomicFileWriter(
            static function (string $from, string $to) use (&$modes): bool {
                clearstatcache(true, $from);
                $modes['rename'] = fileperms($from) & 0o7777;

                return rename($from, $to);
            },
            static function (string $temporary) use (&$modes): void {
                clearstatcache(true, $temporary);
                $modes['write'] = fileperms($temporary) & 0o7777;
            },
        );

        $this->withUmask(0o022, static fn () => $writer->write($path, 'new'));

        clearstatcache();
        self::assertSame(['write' => 0o600, 'rename' => 0o644], $modes);
        self::assertSame(0o644, fileperms($path) & 0o7777);
    }

    public function testRefusesAFifo(): void
    {
        if (!\function_exists('posix_mkfifo')) {
            self::markTestSkipped('posix_mkfifo() is not available.');
        }
        $path = $this->directory.'/baseline.json';
        self::assertTrue(posix_mkfifo($path, 0o600));

        $this->assertRefused($path, 'cannot be written: it is not a regular file');
        clearstatcache();
        self::assertSame('fifo', filetype($path));
        self::assertSame(['baseline.json'], $this->listing());
    }

    public function testRefusesASocket(): void
    {
        $path = $this->directory.'/baseline.sock';
        $server = @stream_socket_server('unix://'.$path);
        if (false === $server) {
            self::markTestSkipped('A Unix socket cannot be created here.');
        }
        try {
            $this->assertRefused($path, 'cannot be written: it is not a regular file');
            clearstatcache();
            self::assertSame('socket', filetype($path));
            self::assertSame(['baseline.sock'], $this->listing());
        } finally {
            fclose($server);
        }
    }

    public function testReplacesASymbolicLinkToADirectoryAndLeavesTheDirectory(): void
    {
        $target = $this->directory.'/target';
        mkdir($target);
        file_put_contents($target.'/kept', 'kept');
        $path = $this->directory.'/baseline.json';
        symlink($target, $path);

        (new AtomicFileWriter())->write($path, 'new');

        clearstatcache();
        self::assertFalse(is_link($path));
        self::assertSame('new', file_get_contents($path));
        self::assertSame(['kept'], array_values(array_diff((array) scandir($target), ['.', '..'])));
        self::assertSame('kept', file_get_contents($target.'/kept'));
    }

    public function testReplacesABrokenSymbolicLink(): void
    {
        $path = $this->directory.'/baseline.json';
        symlink($this->directory.'/missing', $path);

        (new AtomicFileWriter())->write($path, 'new');

        clearstatcache();
        self::assertFalse(is_link($path));
        self::assertSame('new', file_get_contents($path));
        self::assertFileDoesNotExist($this->directory.'/missing');
    }

    public function testTemporaryFileHoldsTheCompleteContentBeforeTheReplace(): void
    {
        $seen = null;
        $writer = new AtomicFileWriter(static function (string $from, string $to) use (&$seen): bool {
            $seen = file_get_contents($from);

            return rename($from, $to);
        });

        $writer->write($this->directory.'/baseline.json', 'complete');

        self::assertSame('complete', $seen);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function wrapperPaths(): iterable
    {
        yield 'http' => ['http://example.invalid/baseline.json'];
        yield 'data' => ['data:text/plain,content'];
        yield 'phar' => ['phar:///tmp/archive.phar/baseline.json'];
        yield 'file scheme' => ['file:///tmp/baseline.json'];
        yield 'php' => ['php://memory'];
    }

    #[DataProvider('wrapperPaths')]
    public function testRefusesStreamWrapperPaths(string $path): void
    {
        $this->assertRefused($path, 'cannot be written: only local file paths are supported');
    }

    public function testRefusesAnEmptyPath(): void
    {
        $this->assertRefused('', 'cannot be written: the path is empty');
    }

    public function testRefusesAPathWithANulByte(): void
    {
        $this->assertRefused($this->directory."/base\0line.json", 'cannot be written: the path contains a NUL byte');
        self::assertSame([], $this->listing());
    }

    public function testEmitsNoPhpWarning(): void
    {
        $errors = [];
        set_error_handler(static function (int $level, string $message) use (&$errors): bool {
            $errors[] = $message;

            return true;
        });
        try {
            foreach ([$this->directory.'/missing/x', $this->directory, str_repeat('a', 300)] as $path) {
                try {
                    (new AtomicFileWriter())->write($path, 'content');
                } catch (FileOperationException) {
                }
            }
        } finally {
            restore_error_handler();
        }

        self::assertSame([], $errors);
    }

    private function assertRefused(string $path, string $reason, AtomicFileWriter $writer = new AtomicFileWriter()): void
    {
        try {
            $writer->write($path, 'SECRET-CONTENT');
            self::fail('The write should have been refused.');
        } catch (FileOperationException $exception) {
            self::assertSame($path, $exception->path());
            self::assertSame($reason, $exception->reason());
            self::assertSame(\sprintf('The file "%s" %s.', $path, $reason), $exception->getMessage());
            self::assertStringNotContainsString('SECRET', $exception->getMessage());
        }
    }

    private function withUmask(int $mask, \Closure $action): void
    {
        $previous = umask($mask);
        try {
            $action();
        } finally {
            umask($previous);
        }
    }

    /**
     * @return list<string>
     */
    private function listing(): array
    {
        $entries = scandir($this->directory);
        self::assertIsArray($entries);

        return array_values(array_diff($entries, ['.', '..']));
    }
}
