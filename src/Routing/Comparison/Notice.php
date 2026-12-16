<?php

declare(strict_types=1);

namespace ChangeGuard\Routing\Comparison;

/**
 * Something the comparator could not verify, reported under a route or alias name instead of being assumed compatible.
 */
final readonly class Notice
{
    public const string BASELINE_ALIAS_UNRESOLVED = 'BASELINE_ALIAS_UNRESOLVED';
    public const string CURRENT_ALIAS_UNRESOLVED = 'CURRENT_ALIAS_UNRESOLVED';
    public const string CONTROLLER_UNVERIFIABLE = 'CONTROLLER_UNVERIFIABLE';

    public function __construct(
        public string $code,
        public string $name,
        public string $message,
    ) {
    }
}
