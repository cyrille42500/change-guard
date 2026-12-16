<?php

declare(strict_types=1);

namespace ChangeGuard\Tests\Fixtures;

use Symfony\Component\HttpFoundation\Response;

final class FixtureController
{
    public function __invoke(): Response
    {
        return new Response();
    }

    public function show(): Response
    {
        return new Response();
    }
}
