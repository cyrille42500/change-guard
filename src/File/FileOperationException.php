<?php

declare(strict_types=1);

namespace ChangeGuard\File;

/**
 * A file that cannot be read or written.
 *
 * The message names the path and the problem, never the file's content.
 */
final class FileOperationException extends \RuntimeException
{
    public function __construct(
        private readonly string $path,
        private readonly string $reason,
    ) {
        parent::__construct(\sprintf('The file "%s" %s.', $path, $reason));
    }

    public function path(): string
    {
        return $this->path;
    }

    /**
     * @return string the problem, without the path, such as "cannot be written: its directory does not exist"
     */
    public function reason(): string
    {
        return $this->reason;
    }
}
