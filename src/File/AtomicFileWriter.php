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
     * @param (\Closure(string, string): bool)|null $rename      moves the temporary file onto the target; tests replace it
     * @param (\Closure(string): void)|null         $beforeWrite called with the temporary file's path just before its
     *                                                           content is written; tests observe it
     *
     * @internal both arguments are for tests only
     */
    public function __construct(
        ?\Closure $rename = null,
        private readonly ?\Closure $beforeWrite = null,
    ) {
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
            // lstat() does not follow a symbolic link: the link itself is replaced, whatever it points to (a file, a
            // directory or nothing), and its target is left untouched. Any other existing entry that is not a regular
            // file (directory, FIFO, socket, device) is refused, so the write never replaces or opens it.
            clearstatcache(true, $path);
            $status = lstat($path);
            $type = false === $status ? null : $status['mode'] & 0o170000;
            if (0o040000 === $type) {
                throw new FileOperationException($path, self::OPERATION.': it is a directory');
            }
            if (null !== $type && 0o100000 !== $type && 0o120000 !== $type) {
                throw new FileOperationException($path, self::OPERATION.': it is not a regular file');
            }
            // A replaced regular file keeps its read, write and execute bits (never setuid, setgid or sticky); a new
            // file, or one replacing a symbolic link, gets the usual default of 0666 less the process umask.
            $mode = false !== $status && 0o100000 === $type ? $status['mode'] & 0o777 : 0o666 & ~umask();

            // Same directory, so the rename stays on one file system and replaces the target atomically.
            $candidate = \sprintf('%s/.%s.%s.tmp', $directory, basename($path), bin2hex(random_bytes(8)));
            // A private umask while creating it, so the file is never more open than 0600, even before chmod():
            // another user cannot open it in the instant between its creation and its first byte.
            $umask = umask(0o077);
            try {
                $handle = fopen($candidate, 'xb');
            } finally {
                umask($umask);
            }
            if (false === $handle) {
                throw new FileOperationException($path, self::OPERATION.': a temporary file cannot be created in its directory');
            }
            $temporary = $candidate;
            // chmod() as well, in case the file system ignores the umask: still empty, so no byte is ever readable
            // beyond the owner before the final mode is set.
            if (!chmod($temporary, 0o600)) {
                fclose($handle);
                throw new FileOperationException($path, self::OPERATION.': its permissions cannot be set');
            }

            if (null !== $this->beforeWrite) {
                ($this->beforeWrite)($temporary);
            }
            $written = fwrite($handle, $content);
            $flushed = fflush($handle);
            $closed = fclose($handle);
            if (\strlen($content) !== $written || !$flushed || !$closed) {
                throw new FileOperationException($path, self::OPERATION.': the content cannot be written completely');
            }

            if (!chmod($temporary, $mode)) {
                throw new FileOperationException($path, self::OPERATION.': its permissions cannot be set');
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
