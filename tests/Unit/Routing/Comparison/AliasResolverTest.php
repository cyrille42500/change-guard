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

    /**
     * Chains are resolved once per snapshot, so a long chain stays linear; every alias on it gets the outcome of its end.
     */
    #[DataProvider('longChainEnds')]
    public function testResolvesEveryAliasOfALongChain(?string $route, ?string $failure): void
    {
        $length = 5000;
        $routes = ['home' => new RouteEntry('/', HttpMethods::unrestricted(), ControllerReference::absent())];
        $aliases = [];
        for ($index = 0; $index < $length; ++$index) {
            // Names sort so that the snapshot lists the chain head first, its end last.
            $aliases[\sprintf('chain_%05d', $index)] = new AliasEntry(\sprintf('chain_%05d', $index + 1), false);
        }
        $end = \sprintf('chain_%05d', $length);
        $aliases[$end] = match ($failure) {
            null => new AliasEntry('home', true),
            AliasResolution::MISSING_TARGET => new AliasEntry('missing', false),
            default => new AliasEntry('chain_02500', false),
        };
        $snapshot = new RouteSnapshot($routes, $aliases, ['home']);
        $resolver = new AliasResolver();

        $outcomes = [];
        foreach ([...array_reverse(array_keys($aliases)), ...array_keys($aliases)] as $name) {
            $resolution = $resolver->resolve($snapshot, (string) $name);
            $outcomes[$resolution->route.'|'.$resolution->failure] = ($outcomes[$resolution->route.'|'.$resolution->failure] ?? 0) + 1;
        }

        self::assertSame([$route.'|'.$failure => 2 * ($length + 1)], $outcomes);
        self::assertSame('home', $resolver->resolve($snapshot, 'home')->route);
        self::assertSame(AliasResolution::MISSING_NAME, $resolver->resolve($snapshot, 'missing')->failure);
    }

    /**
     * @return iterable<string, array{?string, ?string}>
     */
    public static function longChainEnds(): iterable
    {
        yield 'ends at a route' => ['home', null];
        yield 'ends at a missing target' => [null, AliasResolution::MISSING_TARGET];
        yield 'ends in a cycle back to its middle' => [null, AliasResolution::CYCLE];
    }

    public function testCycleReachedFromTailsListedBeforeAndAfterIt(): void
    {
        $snapshot = new RouteSnapshot([], [
            'a_tail' => new AliasEntry('m_loop', false),
            'm_loop' => new AliasEntry('n_loop', false),
            'n_loop' => new AliasEntry('m_loop', false),
            'z_tail' => new AliasEntry('a_tail', false),
        ], []);
        $resolver = new AliasResolver();

        foreach (['a_tail', 'm_loop', 'n_loop', 'z_tail'] as $name) {
            self::assertSame(AliasResolution::CYCLE, $resolver->resolve($snapshot, $name)->failure);
        }
    }

    public function testResolutionsOfDifferentSnapshotsDoNotMix(): void
    {
        $resolver = new AliasResolver();
        $first = new RouteSnapshot(['a' => new RouteEntry('/', HttpMethods::unrestricted(), ControllerReference::absent())], ['x' => new AliasEntry('a', true)], ['a']);
        $second = new RouteSnapshot([], ['x' => new AliasEntry('a', false)], []);

        self::assertSame('a', $resolver->resolve($first, 'x')->route);
        self::assertSame(AliasResolution::MISSING_TARGET, $resolver->resolve($second, 'x')->failure);
        self::assertSame('a', $resolver->resolve($first, 'x')->route);
    }
}
