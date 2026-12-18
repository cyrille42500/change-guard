<?php

declare(strict_types=1);

namespace ChangeGuard\File;

/**
 * Writes a file in one step: readers see the previous file or the complete new one, never a partial write.
 */
final class AtomicFileWriter
{
    private const string OPERATION = 'cannot be written';

    /** @var \Closure(string, string): bool */
    private readonly \Closure $rename;

    /**
     * @param (\Closure(string, string): bool)|null $rename moves the temporary file onto the target; tests replace it
     *
     * @internal the $rename argument is for tests only
     */
    public function __construct(?\Closure $rename = null)
    {
        $this->rename = $rename ?? rename(...);
    }

    /**
     * @throws FileOperationException when the file cannot be written; any previous file at the path is then unchanged
     */
    public function write(string $path, string $content): void
    {
        LocalPath::assert($path, self::OPERATION);

        // PHP warnings are replaced by the exceptions below, so none reaches the caller's error handler.
        set_error_handler(static fn (): bool => true);
        $temporary = null;
        try {
            $directory = \dirname($path);
            if (!is_dir($directory)) {
                throw new FileOperationException($path, self::OPERATION.(file_exists($directory) ? ': its parent is not a directory' : ': its directory does not exist'));
            }
            if (is_dir($path)) {
                throw new FileOperationException($path, self::OPERATION.': it is a directory');
            }

            // Same directory, so the rename stays on one file system and replaces the target atomically.
            $candidate = \sprintf('%s/.%s.%s.tmp', $directory, basename($path), bin2hex(random_bytes(8)));
            $handle = fopen($candidate, 'xb');
            if (false === $handle) {
                throw new FileOperationException($path, self::OPERATION.': a temporary file cannot be created in its directory');
            }
            $temporary = $candidate;

            $written = fwrite($handle, $content);
            $flushed = fflush($handle);
            $closed = fclose($handle);
            if (\strlen($content) !== $written || !$flushed || !$closed) {
                throw new FileOperationException($path, self::OPERATION.': the content cannot be written completely');
            }

            // A replaced regular file keeps its read, write and execute bits (never setuid, setgid or sticky); a symbolic link is replaced, so its target's are not read.
            clearstatcache(true, $path);
            if (is_file($path) && !is_link($path)) {
                $permissions = fileperms($path);
                if (false === $permissions || !chmod($temporary, $permissions & 0o777)) {
                    throw new FileOperationException($path, self::OPERATION.': its permissions cannot be kept');
                }
            }

            if (!($this->rename)($temporary, $path)) {
                throw new FileOperationException($path, self::OPERATION.': it cannot be replaced');
            }
            $temporary = null;
        } finally {
            if (null !== $temporary) {
                unlink($temporary);
            }
            restore_error_handler();
        }
    }
}
