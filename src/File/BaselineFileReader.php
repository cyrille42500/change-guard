<?php

declare(strict_types=1);

namespace ChangeGuard\File;

/**
 * Reads a local baseline file of bounded size.
 */
final class BaselineFileReader
{
    /** Largest baseline, in bytes (16 MiB): change-guard:check reads no more and change-guard:snapshot writes no more. */
    public const int MAX_BYTES = 16 * 1024 * 1024;

    private const string OPERATION = 'cannot be read';

    /**
     * @throws FileOperationException when the file is missing, not a regular file, unreadable, empty or larger than
     *                                {@see self::MAX_BYTES}
     */
    public function read(string $path): string
    {
        LocalPath::assert($path, self::OPERATION);

        // PHP warnings are replaced by the exceptions below, so none reaches the caller's error handler.
        set_error_handler(static fn (): bool => true);
        try {
            if (!file_exists($path)) {
                throw new FileOperationException($path, self::OPERATION.': it does not exist');
            }
            if (!is_file($path)) {
                throw new FileOperationException($path, self::OPERATION.': it is not a regular file');
            }
            $handle = fopen($path, 'rb');
            if (false === $handle) {
                throw new FileOperationException($path, self::OPERATION.': it cannot be opened');
            }
            // One byte past the cap is enough to tell an oversized file, whatever its size on disk.
            $content = stream_get_contents($handle, self::MAX_BYTES + 1);
            fclose($handle);
        } finally {
            restore_error_handler();
        }

        if (false === $content) {
            throw new FileOperationException($path, self::OPERATION.': its content cannot be read');
        }
        if ('' === $content) {
            throw new FileOperationException($path, self::OPERATION.': it is empty');
        }
        if (\strlen($content) > self::MAX_BYTES) {
            throw new FileOperationException($path, \sprintf('%s: it is larger than the %d MiB limit', self::OPERATION, self::MAX_BYTES / 1024 / 1024));
        }

        return $content;
    }
}
