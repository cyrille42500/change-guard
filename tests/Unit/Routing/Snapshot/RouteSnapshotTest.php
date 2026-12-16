<?php

declare(strict_types=1);

namespace ChangeGuard\Tests\Unit\Routing\Snapshot;

use ChangeGuard\Routing\Snapshot\AliasEntry;
use ChangeGuard\Routing\Snapshot\ControllerReference;
use ChangeGuard\Routing\Snapshot\HttpMethods;
use ChangeGuard\Routing\Snapshot\RouteEntry;
use ChangeGuard\Routing\Snapshot\RouteSnapshot;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RouteSnapshot::class)]
#[UsesClass(RouteEntry::class)]
#[UsesClass(AliasEntry::class)]
#[UsesClass(HttpMethods::class)]
#[UsesClass(ControllerReference::class)]
final class RouteSnapshotTest extends TestCase
{
    public function testSortsRoutesAndAliasesByNameAndKeepsPrecedence(): void
    {
        $snapshot = new RouteSnapshot(
            ['b' => self::route(), '10' => self::route(), '0' => self::route()],
            ['z' => new AliasEntry('b', true), 'a' => new AliasEntry('ghost', false), '2' => new AliasEntry('0', true)],
            ['b', '10', '0'],
        );

        self::assertSame(['0', '10', 'b'], array_map(strval(...), array_keys($snapshot->routes)));
        self::assertSame(['2', 'a', 'z'], array_map(strval(...), array_keys($snapshot->aliases)));
        self::assertSame(['b', '10', '0'], $snapshot->precedence);
    }

    public function testEmptySnapshotIsValid(): void
    {
        $snapshot = new RouteSnapshot([], [], []);

        self::assertSame([], $snapshot->routes);
        self::assertSame([], $snapshot->aliases);
    }

    /**
     * @param array<array-key, RouteEntry> $routes
     * @param array<array-key, AliasEntry> $aliases
     * @param list<string>                 $precedence
     */
    #[DataProvider('inconsistentSnapshots')]
    public function testRejectsInconsistentSnapshots(array $routes, array $aliases, array $precedence, string $message): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        new RouteSnapshot($routes, $aliases, $precedence);
    }

    /**
     * @return iterable<string, array{array<array-key, RouteEntry>, array<array-key, AliasEntry>, list<string>, string}>
     */
    public static function inconsistentSnapshots(): iterable
    {
        yield 'name both route and alias' => [['a' => self::route()], ['a' => new AliasEntry('a', true)], ['a'], 'both a route and an alias'];
        yield 'numeric name both route and alias' => [['0' => self::route()], ['0' => new AliasEntry('0', true)], ['0'], 'both a route and an alias'];
        yield 'target registered but missing' => [['a' => self::route()], ['x' => new AliasEntry('b', true)], ['a'], 'target_registered true'];
        yield 'target not registered but present' => [['a' => self::route()], ['x' => new AliasEntry('a', false)], ['a'], 'target_registered false'];
        yield 'numeric target not registered but present' => [['0' => self::route()], ['x' => new AliasEntry('0', false)], ['0'], 'target_registered false'];
        yield 'alias target is an alias marked registered' => [['a' => self::route()], ['x' => new AliasEntry('a', true), 'y' => new AliasEntry('x', true)], ['a'], 'target_registered true'];
        yield 'precedence missing a route' => [['a' => self::route(), 'b' => self::route()], [], ['a'], 'precedence'];
        yield 'precedence duplicating a route' => [['a' => self::route()], [], ['a', 'a'], 'precedence'];
        yield 'precedence adding a name' => [['a' => self::route()], [], ['a', 'b'], 'precedence'];
        yield 'precedence naming an alias' => [['a' => self::route()], ['x' => new AliasEntry('a', true)], ['a', 'x'], 'precedence'];
    }

    private static function route(): RouteEntry
    {
        return new RouteEntry('/', HttpMethods::unrestricted(), ControllerReference::absent());
    }
}
