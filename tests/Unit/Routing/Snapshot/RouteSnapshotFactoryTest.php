<?php

declare(strict_types=1);

namespace ChangeGuard\Tests\Unit\Routing\Snapshot;

use ChangeGuard\Routing\Snapshot\AliasEntry;
use ChangeGuard\Routing\Snapshot\ControllerReference;
use ChangeGuard\Routing\Snapshot\HttpMethods;
use ChangeGuard\Routing\Snapshot\RouteEntry;
use ChangeGuard\Routing\Snapshot\RouteSnapshot;
use ChangeGuard\Routing\Snapshot\RouteSnapshotFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

#[CoversClass(RouteSnapshotFactory::class)]
#[CoversClass(RouteSnapshot::class)]
#[CoversClass(RouteEntry::class)]
#[CoversClass(AliasEntry::class)]
#[CoversClass(HttpMethods::class)]
#[CoversClass(ControllerReference::class)]
final class RouteSnapshotFactoryTest extends TestCase
{
    public function testCapturesNamePathMethodsControllerAndAliases(): void
    {
        $collection = new RouteCollection();
        $collection->add('zeta', new Route('/zeta', ['_controller' => 'App\Ctrl::zeta'], methods: ['post', 'GET', 'get']));
        $collection->add('alpha', new Route('/alpha/{id}'));
        $collection->addAlias('legacy_zeta', 'zeta');
        $collection->addAlias('ghost', 'missing');

        $snapshot = (new RouteSnapshotFactory())->fromRouteCollection($collection);

        self::assertSame(['alpha', 'zeta'], array_keys($snapshot->routes));
        self::assertSame(['zeta', 'alpha'], $snapshot->precedence);

        $zeta = $snapshot->routes['zeta'];
        self::assertSame('/zeta', $zeta->path);
        self::assertSame(['GET', 'POST'], $zeta->methods->allowed());
        self::assertSame('App\Ctrl::zeta', $zeta->controller->identifier());

        $alpha = $snapshot->routes['alpha'];
        self::assertFalse($alpha->methods->isRestricted());
        self::assertSame(ControllerReference::ABSENT, $alpha->controller->status());

        self::assertSame(['ghost', 'legacy_zeta'], array_keys($snapshot->aliases));
        self::assertEquals(new AliasEntry('zeta', true), $snapshot->aliases['legacy_zeta']);
        self::assertEquals(new AliasEntry('missing', false), $snapshot->aliases['ghost']);
    }

    public function testPrecedenceFollowsPriority(): void
    {
        $collection = new RouteCollection();
        $collection->add('first', new Route('/{slug}'));
        $collection->add('second', new Route('/static'), 10);

        $snapshot = (new RouteSnapshotFactory())->fromRouteCollection($collection);

        self::assertSame(['second', 'first'], $snapshot->precedence);
    }

    public function testNumericRouteNamesAreCapturedAsStrings(): void
    {
        $collection = new RouteCollection();
        $collection->add('0', new Route('/zero'));
        $collection->addAlias('1', '0');

        $snapshot = (new RouteSnapshotFactory())->fromRouteCollection($collection);

        self::assertSame(['0'], $snapshot->precedence);
        self::assertTrue($snapshot->aliases['1']->targetRegistered);
        self::assertSame('0', $snapshot->aliases['1']->target);
    }

    public function testAliasToAnotherAliasIsNotARegisteredRoute(): void
    {
        $collection = new RouteCollection();
        $collection->add('route', new Route('/'));
        $collection->addAlias('first', 'route');
        $collection->addAlias('second', 'first');

        $snapshot = (new RouteSnapshotFactory())->fromRouteCollection($collection);

        self::assertFalse($snapshot->aliases['second']->targetRegistered);
    }
}
