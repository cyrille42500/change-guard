<?php

declare(strict_types=1);

namespace ChangeGuard\Routing\Comparison;

use ChangeGuard\Routing\Snapshot\RouteSnapshot;

/**
 * Resolves a name to the route it designates: a route name designates itself, an alias is followed until a route.
 *
 * Every name of a snapshot is resolved in one pass that visits each alias once, and the result is kept for as long as
 * the snapshot lives, so resolving all names costs O(routes + aliases) even along long alias chains.
 */
final class AliasResolver
{
    /** @var \WeakMap<RouteSnapshot, array<array-key, AliasResolution>> */
    private \WeakMap $resolutions;

    public function __construct()
    {
        $this->resolutions = new \WeakMap();
    }

    public function resolve(RouteSnapshot $snapshot, string $name): AliasResolution
    {
        $this->resolutions[$snapshot] ??= self::resolveAll($snapshot);

        return $this->resolutions[$snapshot][$name] ?? AliasResolution::unresolved(AliasResolution::MISSING_NAME);
    }

    /**
     * @return array<array-key, AliasResolution> the resolution of every route and alias name
     */
    private static function resolveAll(RouteSnapshot $snapshot): array
    {
        $resolutions = [];
        foreach (array_keys($snapshot->routes) as $route) {
            $resolutions[$route] = AliasResolution::resolved((string) $route);
        }

        foreach (array_keys($snapshot->aliases) as $start) {
            // Follow the chain until a name already resolved, a missing target or a name met earlier on this chain;
            // every alias on the chain then shares that outcome, so no alias is followed twice.
            $chain = [];
            $outcome = self::follow($snapshot, (string) $start, $resolutions, $chain);
            foreach (array_keys($chain) as $alias) {
                $resolutions[$alias] = $outcome;
            }
        }

        return $resolutions;
    }

    /**
     * Follows aliases from a name until a name already resolved, a missing target or a name met earlier on the chain.
     *
     * @param array<array-key, AliasResolution> $resolutions
     * @param array<string, true>               $chain       filled with the aliases followed, in order
     */
    private static function follow(RouteSnapshot $snapshot, string $name, array $resolutions, array &$chain): AliasResolution
    {
        while (!isset($resolutions[$name])) {
            if (!\array_key_exists($name, $snapshot->aliases)) {
                return AliasResolution::unresolved(AliasResolution::MISSING_TARGET);
            }
            if (isset($chain[$name])) {
                return AliasResolution::unresolved(AliasResolution::CYCLE);
            }
            $chain[$name] = true;
            $name = $snapshot->aliases[$name]->target;
        }

        return $resolutions[$name];
    }
}
