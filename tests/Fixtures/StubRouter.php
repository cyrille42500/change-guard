<?php

declare(strict_types=1);

namespace ChangeGuard\Tests\Fixtures;

use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Routing\RouterInterface;

/**
 * A router that only returns the given routes, or throws the given exception.
 */
final class StubRouter implements RouterInterface
{
    private RequestContext $context;

    public function __construct(private readonly RouteCollection|\Throwable $routes)
    {
        $this->context = new RequestContext();
    }

    public function getRouteCollection(): RouteCollection
    {
        if ($this->routes instanceof \Throwable) {
            throw $this->routes;
        }

        return $this->routes;
    }

    public function setContext(RequestContext $context): void
    {
        $this->context = $context;
    }

    public function getContext(): RequestContext
    {
        return $this->context;
    }

    /**
     * @param array<string, mixed> $parameters
     */
    public function generate(string $name, array $parameters = [], int $referenceType = self::ABSOLUTE_PATH): string
    {
        throw new \LogicException('Not used.');
    }

    /**
     * @return array<string, mixed>
     */
    public function match(string $pathinfo): array
    {
        throw new ResourceNotFoundException();
    }
}
