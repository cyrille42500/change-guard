<?php

declare(strict_types=1);

namespace ChangeGuard\Routing\Comparison;

/**
 * The route a name resolves to, or why it does not resolve.
 */
final readonly class AliasResolution
{
    public const string MISSING_NAME = 'missing name';
    public const string MISSING_TARGET = 'missing target';
    public const string CYCLE = 'cycle';

    private function __construct(
        public ?string $route,
        public ?string $failure,
    ) {
    }

    public static function resolved(string $route): self
    {
        return new self($route, null);
    }

    /**
     * @param self::MISSING_NAME|self::MISSING_TARGET|self::CYCLE $reason
     */
    public static function unresolved(string $reason): self
    {
        return new self(null, $reason);
    }

    public function isResolved(): bool
    {
        return null !== $this->route;
    }
}
