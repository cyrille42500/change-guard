<?php

declare(strict_types=1);

namespace ChangeGuard\Routing\Snapshot;

/**
 * A route snapshot that is not a valid `change-guard.routes` version 1 document.
 *
 * The message names the offending location and the reason, never a field value.
 */
final class InvalidRouteSnapshotException extends \RuntimeException
{
    public function __construct(
        private readonly string $location,
        private readonly string $reason,
        ?\Throwable $previous = null,
    ) {
        parent::__construct(\sprintf('Invalid route snapshot at "%s": %s.', $location, $reason), 0, $previous);
    }

    /**
     * @return string the dotted path of the offending element, `$` for the document itself
     */
    public function location(): string
    {
        return $this->location;
    }

    public function reason(): string
    {
        return $this->reason;
    }
}
