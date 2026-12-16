<?php

declare(strict_types=1);

namespace ChangeGuard\Routing\Snapshot;

use Symfony\Component\Routing\RouteCollection;

/**
 * Builds a snapshot from a RouteCollection, reading only route names, paths, methods, `_controller` and aliases.
 */
final class RouteSnapshotFactory
{
    public function fromRouteCollection(RouteCollection $collection): RouteSnapshot
    {
        $routes = [];
        $precedence = [];
        // all() returns routes in matching order: registration order adjusted by priority.
        foreach ($collection->all() as $name => $route) {
            $name = (string) $name;
            $routes[$name] = new RouteEntry(
                $route->getPath(),
                HttpMethods::fromDeclared($route->getMethods()),
                ControllerReference::fromRouteValue($route->getDefault('_controller')),
            );
            $precedence[] = $name;
        }

        $aliases = [];
        foreach ($collection->getAliases() as $name => $alias) {
            $target = $alias->getId();
            $aliases[(string) $name] = new AliasEntry($target, \array_key_exists($target, $routes));
        }

        return new RouteSnapshot($routes, $aliases, $precedence);
    }
}
