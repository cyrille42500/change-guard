<?php

declare(strict_types=1);

namespace ChangeGuard\Tests\Unit\File;

use ChangeGuard\File\BaselineFileReader;
use ChangeGuard\File\FileOperationException;
use ChangeGuard\File\LocalPath;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

#[CoversClass(BaselineFileReader::class)]
#[CoversClass(FileOperationException::class)]
#[CoversClass(LocalPath::class)]
final class BaselineFileReaderTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/change-guard-reader-'.bin2hex(random_bytes(8));
        mkdir($this->directory, 0o700);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
    }

    public function testReturnsTheFileBytes(): void
    {
        file_put_contents($this->directory.'/baseline.json', "{\"a\": \"\xC3\xA9\"}\n");

        self::assertSame("{\"a\": \"\xC3\xA9\"}\n", (new BaselineFileReader())->read($this->directory.'/baseline.json'));
    }

    public function testReadsAFileOfExactlyTheCap(): void
    {
        file_put_contents($this->directory.'/baseline.json', str_repeat('a', BaselineFileReader::MAX_BYTES));

        self::assertSame(BaselineFileReader::MAX_BYTES, \strlen((new BaselineFileReader())->read($this->directory.'/baseline.json')));
    }

    public function testRefusesAMissingFile(): void
    {
        $this->assertRefused($this->directory.'/missing.json', 'cannot be read: it does not exist');
    }

    public function testRefusesADirectory(): void
    {
        $this->assertRefused($this->directory, 'cannot be read: it is not a regular file');
    }

    public function testRefusesAFifoWithoutOpeningIt(): void
    {
        if (!\function_exists('posix_mkfifo')) {
            self::markTestSkipped('posix_mkfifo() is not available.');
        }
        $path = $this->directory.'/baseline.json';
        self::assertTrue(posix_mkfifo($path, 0o600));

        // Opening a FIFO with no writer would block: the refusal must come first.
        $this->assertRefused($path, 'cannot be read: it is not a regular file');
    }

    public function testRefusesAnEmptyFile(): void
    {
        touch($this->directory.'/baseline.json');

        $this->assertRefused($this->directory.'/baseline.json', 'cannot be read: it is empty');
    }

    public function testRefusesAFileOverTheCap(): void
    {
        file_put_contents($this->directory.'/baseline.json', str_repeat('a', BaselineFileReader::MAX_BYTES + 1));

        $this->assertRefused($this->directory.'/baseline.json', 'cannot be read: it is larger than the 16 MiB limit');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function wrapperPaths(): iterable
    {
        yield 'http' => ['http://example.invalid/baseline.json'];
        yield 'data' => ['data:text/plain,content'];
        yield 'data base64' => ['data://text/plain;base64,Y29udGVudA=='];
        yield 'phar' => ['phar:///tmp/archive.phar/baseline.json'];
        yield 'php' => ['php://stdin'];
        yield 'compress' => ['compress.zlib:///tmp/baseline.json.gz'];
    }

    #[DataProvider('wrapperPaths')]
    public function testRefusesStreamWrapperPaths(string $path): void
    {
        $this->assertRefused($path, 'cannot be read: only local file paths are supported');
    }

    public function testRefusesAnEmptyPath(): void
    {
        $this->assertRefused('', 'cannot be read: the path is empty');
    }

    public function testRefusesAPathWithANulByte(): void
    {
        $this->assertRefused($this->directory."/base\0line.json", 'cannot be read: the path contains a NUL byte');
    }

    public function testTreatsADriveLetterAsALocalPath(): void
    {
        $this->assertRefused('C:\\missing-change-guard-baseline.json', 'cannot be read: it does not exist');
    }

    public function testEmitsNoPhpWarning(): void
    {
        $errors = [];
        set_error_handler(static function (int $level, string $message) use (&$errors): bool {
            $errors[] = $message;

            return true;
        });
        try {
            foreach ([$this->directory.'/missing', $this->directory, "nul\0byte"] as $path) {
                try {
                    (new BaselineFileReader())->read($path);
                } catch (FileOperationException) {
                }
            }
        } finally {
            restore_error_handler();
        }

        self::assertSame([], $errors);
    }

    private function assertRefused(string $path, string $reason): void
    {
        try {
            (new BaselineFileReader())->read($path);
            self::fail('The read should have been refused.');
        } catch (FileOperationException $exception) {
            self::assertSame($path, $exception->path());
            self::assertSame($reason, $exception->reason());
            self::assertSame(\sprintf('The file "%s" %s.', $path, $reason), $exception->getMessage());
        }
    }
}
