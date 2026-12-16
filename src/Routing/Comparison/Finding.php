<?php

declare(strict_types=1);

namespace ChangeGuard\Routing\Comparison;

/**
 * A route contract change classified by a rule, reported under a route or alias name.
 */
final readonly class Finding
{
    public const string ROUTE_ADDED = 'ROUTE_001';
    public const string ROUTE_REMOVED = 'ROUTE_002';
    public const string PATH_CHANGED = 'ROUTE_003';
    public const string METHOD_REMOVED = 'ROUTE_004';
    public const string CONTROLLER_CHANGED = 'ROUTE_005';

    /**
     * @param string|null $before the baseline value the finding is about, null when there is none
     * @param string|null $after  the current value the finding is about, null when there is none
     */
    public function __construct(
        public string $rule,
        public Severity $severity,
        public string $name,
        public string $message,
        public ?string $before = null,
        public ?string $after = null,
    ) {
    }
}
