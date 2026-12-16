<?php

declare(strict_types=1);

namespace ChangeGuard\Routing\Snapshot;

/**
 * The allowlisted metadata of one route.
 */
final readonly class RouteEntry
{
    public function __construct(
        public string $path,
        public HttpMethods $methods,
        public ControllerReference $controller,
    ) {
    }
}
