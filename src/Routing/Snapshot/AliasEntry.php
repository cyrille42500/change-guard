<?php

declare(strict_types=1);

namespace ChangeGuard\Routing\Snapshot;

/**
 * A route alias: its target name and whether a route with that name is registered.
 */
final readonly class AliasEntry
{
    public function __construct(
        public string $target,
        public bool $targetRegistered,
    ) {
    }
}
