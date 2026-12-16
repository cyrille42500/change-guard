<?php

declare(strict_types=1);

namespace ChangeGuard\Routing\Snapshot;

use Symfony\Component\Routing\RouterInterface;

/**
 * Captures the routes registered in the application's router.
 */
final readonly class RouteSnapshotCollector
{
    public function __construct(
        private RouterInterface $router,
        private RouteSnapshotFactory $factory,
    ) {
    }

    public function collect(): RouteSnapshot
    {
        return $this->factory->fromRouteCollection($this->router->getRouteCollection());
    }
}
