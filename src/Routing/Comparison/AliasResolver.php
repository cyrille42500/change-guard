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
            $name = (string) $start;
            while (true) {
                if (isset($resolutions[$name])) {
                    $outcome = $resolutions[$name];
                    break;
                }
                if (!\array_key_exists($name, $snapshot->aliases)) {
                    $outcome = AliasResolution::unresolved(AliasResolution::MISSING_TARGET);
                    break;
                }
                if (isset($chain[$name])) {
                    $outcome = AliasResolution::unresolved(AliasResolution::CYCLE);
                    break;
                }
                $chain[$name] = true;
                $name = $snapshot->aliases[$name]->target;
            }
            foreach (array_keys($chain) as $alias) {
                $resolutions[$alias] = $outcome;
            }
        }

        return $resolutions;
    }
}
