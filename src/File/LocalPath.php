<?php

declare(strict_types=1);

namespace ChangeGuard\File;

/**
 * Refuses paths that PHP would open through a stream wrapper, so that file access stays local.
 *
 * @internal
 */
final class LocalPath
{
    /**
     * PHP treats a scheme of two characters or more followed by ":" (`http://`, `phar://`, `data:`) as a wrapper;
     * a single letter, such as the Windows drive in `C:\`, is a local path.
     *
     * @throws FileOperationException when the path is empty, contains a NUL byte or names a stream wrapper
     */
    public static function assert(string $path, string $operation): void
    {
        if ('' === $path) {
            throw new FileOperationException($path, $operation.': the path is empty');
        }
        if (str_contains($path, "\0")) {
            throw new FileOperationException($path, $operation.': the path contains a NUL byte');
        }
        if (1 === preg_match('/^[A-Za-z][A-Za-z0-9+.-]+:/', $path)) {
            throw new FileOperationException($path, $operation.': only local file paths are supported');
        }
    }
}
