<?php

declare(strict_types=1);

namespace ChangeGuard\Routing\Comparison;

use ChangeGuard\Routing\Snapshot\RouteSnapshot;

/**
 * Resolves a name to the route it designates: a route name designates itself, an alias is followed until a route.
 */
final class AliasResolver
{
    public function resolve(RouteSnapshot $snapshot, string $name): AliasResolution
    {
        if (!\array_key_exists($name, $snapshot->routes) && !\array_key_exists($name, $snapshot->aliases)) {
            return AliasResolution::unresolved(AliasResolution::MISSING_NAME);
        }

        $visited = [];
        while (!\array_key_exists($name, $snapshot->routes)) {
            if (!\array_key_exists($name, $snapshot->aliases)) {
                return AliasResolution::unresolved(AliasResolution::MISSING_TARGET);
            }
            if (isset($visited[$name])) {
                return AliasResolution::unresolved(AliasResolution::CYCLE);
            }
            $visited[$name] = true;
            $name = $snapshot->aliases[$name]->target;
        }

        return AliasResolution::resolved($name);
    }
}
