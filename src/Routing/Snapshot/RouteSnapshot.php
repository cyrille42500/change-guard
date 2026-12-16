<?php

declare(strict_types=1);

namespace ChangeGuard\Routing\Snapshot;

/**
 * Routes and aliases keyed by name in byte-wise name order, plus route names in matching order.
 *
 * PHP stores numeric-string names such as "0" as integer keys: cast keys to string when reading them.
 */
final readonly class RouteSnapshot
{
    /** @var array<array-key, RouteEntry> */
    public array $routes;

    /** @var array<array-key, AliasEntry> */
    public array $aliases;

    /**
     * @param array<array-key, RouteEntry> $routes
     * @param array<array-key, AliasEntry> $aliases
     * @param list<string>                 $precedence route names in matching order
     */
    public function __construct(array $routes, array $aliases, public array $precedence)
    {
        $this->routes = self::sortByName($routes);
        $this->aliases = self::sortByName($aliases);
    }

    /**
     * @template T
     *
     * @param array<array-key, T> $entries
     *
     * @return array<array-key, T>
     */
    private static function sortByName(array $entries): array
    {
        uksort($entries, static fn (int|string $a, int|string $b): int => strcmp((string) $a, (string) $b));

        return $entries;
    }
}
