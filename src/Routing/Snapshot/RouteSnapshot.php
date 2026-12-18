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
     *
     * @throws \InvalidArgumentException when a name is both a route and an alias, an alias's `targetRegistered`
     *                                   disagrees with the routes, or the precedence is not each route name once
     */
    public function __construct(array $routes, array $aliases, public array $precedence)
    {
        foreach ($aliases as $name => $alias) {
            if (\array_key_exists($name, $routes)) {
                throw new \InvalidArgumentException(\sprintf('The name "%s" is both a route and an alias.', $name));
            }
            if ($alias->targetRegistered !== \array_key_exists($alias->target, $routes)) {
                throw new \InvalidArgumentException(\sprintf('The alias "%s" records target_registered %s, which disagrees with the routes.', $name, $alias->targetRegistered ? 'true' : 'false'));
            }
        }

        $expected = array_map(strval(...), array_keys($routes));
        $actual = $precedence;
        sort($expected, \SORT_STRING);
        sort($actual, \SORT_STRING);
        if ($expected !== $actual) {
            throw new \InvalidArgumentException('The precedence must list every route name exactly once and nothing else.');
        }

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
