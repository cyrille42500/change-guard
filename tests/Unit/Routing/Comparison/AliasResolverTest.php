<?php

declare(strict_types=1);

namespace ChangeGuard\Tests\Unit\Routing\Comparison;

use ChangeGuard\Routing\Comparison\AliasResolution;
use ChangeGuard\Routing\Comparison\AliasResolver;
use ChangeGuard\Routing\Snapshot\AliasEntry;
use ChangeGuard\Routing\Snapshot\ControllerReference;
use ChangeGuard\Routing\Snapshot\HttpMethods;
use ChangeGuard\Routing\Snapshot\RouteEntry;
use ChangeGuard\Routing\Snapshot\RouteSnapshot;
use ChangeGuard\Routing\Snapshot\RouteSnapshotFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

#[CoversClass(AliasResolver::class)]
#[CoversClass(AliasResolution::class)]
#[UsesClass(RouteSnapshotFactory::class)]
#[UsesClass(RouteSnapshot::class)]
#[UsesClass(RouteEntry::class)]
#[UsesClass(AliasEntry::class)]
#[UsesClass(HttpMethods::class)]
#[UsesClass(ControllerReference::class)]
final class AliasResolverTest extends TestCase
{
    #[DataProvider('names')]
    public function testResolvesNames(string $name, ?string $route, ?string $failure): void
    {
        $collection = new RouteCollection();
        $collection->add('home', new Route('/'));
        $collection->add('0', new Route('/zero'));
        $collection->addAlias('one_hop', 'home');
        $collection->addAlias('two_hops', 'one_hop');
        $collection->addAlias('three_hops', 'two_hops');
        $collection->addAlias('10', '0');
        $collection->addAlias('dangling', 'missing');
        $collection->addAlias('dangling_chain', 'dangling');
        $collection->addAlias('cycle_a', 'cycle_b');
        $collection->addAlias('cycle_b', 'cycle_a');
        $collection->addAlias('into_cycle', 'cycle_a');

        $resolution = (new AliasResolver())->resolve((new RouteSnapshotFactory())->fromRouteCollection($collection), $name);

        self::assertSame($route, $resolution->route);
        self::assertSame($failure, $resolution->failure);
        self::assertSame(null !== $route, $resolution->isResolved());
    }

    /**
     * @return iterable<string, array{string, ?string, ?string}>
     */
    public static function names(): iterable
    {
        yield 'route resolves to itself' => ['home', 'home', null];
        yield 'numeric route resolves to itself' => ['0', '0', null];
        yield 'single hop' => ['one_hop', 'home', null];
        yield 'multi hop' => ['three_hops', 'home', null];
        yield 'numeric alias to numeric route' => ['10', '0', null];
        yield 'unknown name' => ['nothing', null, AliasResolution::MISSING_NAME];
        yield 'dangling alias' => ['dangling', null, AliasResolution::MISSING_TARGET];
        yield 'chain to a dangling alias' => ['dangling_chain', null, AliasResolution::MISSING_TARGET];
        yield 'cycle' => ['cycle_a', null, AliasResolution::CYCLE];
        yield 'chain into a cycle' => ['into_cycle', null, AliasResolution::CYCLE];
    }

    public function testSelfReferencingAliasIsACycle(): void
    {
        $snapshot = new RouteSnapshot([], ['self' => new AliasEntry('self', false)], []);

        self::assertSame(AliasResolution::CYCLE, (new AliasResolver())->resolve($snapshot, 'self')->failure);
    }
}
