<?php

declare(strict_types=1);

namespace ChangeGuard\Tests\Unit\Routing\Comparison;

use ChangeGuard\Routing\Comparison\AliasResolution;
use ChangeGuard\Routing\Comparison\AliasResolver;
use ChangeGuard\Routing\Comparison\Finding;
use ChangeGuard\Routing\Comparison\Notice;
use ChangeGuard\Routing\Comparison\RouteComparisonReport;
use ChangeGuard\Routing\Comparison\RouteSnapshotComparator;
use ChangeGuard\Routing\Comparison\Severity;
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

#[CoversClass(RouteSnapshotComparator::class)]
#[CoversClass(RouteComparisonReport::class)]
#[CoversClass(Finding::class)]
#[CoversClass(Notice::class)]
#[CoversClass(Severity::class)]
#[UsesClass(AliasResolver::class)]
#[UsesClass(AliasResolution::class)]
#[UsesClass(RouteSnapshotFactory::class)]
#[UsesClass(RouteSnapshot::class)]
#[UsesClass(RouteEntry::class)]
#[UsesClass(AliasEntry::class)]
#[UsesClass(HttpMethods::class)]
#[UsesClass(ControllerReference::class)]
final class RouteSnapshotComparatorTest extends TestCase
{
    public function testIdenticalSnapshotsGiveAnEmptyReportWithLimits(): void
    {
        $routes = ['show' => new Route('/show/{id}', ['_controller' => 'App\Ctrl::show'], methods: ['GET']), 'home' => new Route('/')];

        $report = self::compare(self::snapshot($routes, ['view' => 'show']), self::snapshot($routes, ['view' => 'show']));

        self::assertSame([], $report->findings);
        self::assertSame([], $report->notices);
        self::assertFalse($report->hasBreaking());
        self::assertCount(4, $report->limitations());
        $limits = implode("\n", $report->limitations());
        foreach (['precedence', 'shadowing', 'Host', 'schemes', 'requirements', 'condition', 'defaults', 'options', 'HEAD', 'runtime'] as $needle) {
            self::assertStringContainsString($needle, $limits);
        }
    }

    public function testAddedRouteIsInfo(): void
    {
        $report = self::compare(self::snapshot(['a' => new Route('/a')]), self::snapshot(['a' => new Route('/a'), 'b' => new Route('/b')]));

        self::assertSame([['ROUTE_001', 'INFO', 'b', 'Route added.', null, '/b']], self::findings($report));
        self::assertFalse($report->hasBreaking());
    }

    public function testAddedAliasOrRouteReplacingABaselineAliasIsNotAnAddition(): void
    {
        $baseline = self::snapshot(['a' => new Route('/a')], ['legacy' => 'a']);
        $current = self::snapshot(['a' => new Route('/a'), 'legacy' => new Route('/a')], ['new_alias' => 'a']);

        self::assertSame([], self::findings(self::compare($baseline, $current)));
    }

    public function testRemovedRouteIsBreaking(): void
    {
        $report = self::compare(self::snapshot(['a' => new Route('/a'), 'b' => new Route('/b')]), self::snapshot(['a' => new Route('/a')]));

        self::assertSame([['ROUTE_002', 'BREAKING', 'b', 'Name no longer resolves to a route.', 'b', null]], self::findings($report));
        self::assertSame([], $report->notices);
        self::assertTrue($report->hasBreaking());
    }

    public function testRemovedRouteReplacedByAnAliasKeepsTheNameAndComparesTheTarget(): void
    {
        $baseline = self::snapshot([
            'old' => new Route('/old', ['_controller' => 'App\Old'], methods: ['GET', 'POST']),
            'new' => new Route('/new', ['_controller' => 'App\New'], methods: ['GET']),
        ]);
        $current = self::snapshot(['new' => new Route('/new', ['_controller' => 'App\New'], methods: ['GET'])], ['old' => 'new']);

        self::assertSame([
            ['ROUTE_003', 'WARNING', 'old', 'Path changed.', '/old', '/new'],
            ['ROUTE_004', 'BREAKING', 'old', 'Method POST is no longer accepted.', 'POST', null],
            ['ROUTE_005', 'WARNING', 'old', 'Controller changed.', 'App\Old', 'App\New'],
        ], self::findings(self::compare($baseline, $current)));
    }

    public function testPathChangeIsAWarning(): void
    {
        $report = self::compare(self::snapshot(['a' => new Route('/a')]), self::snapshot(['a' => new Route('/a/{id}')]));

        self::assertSame([['ROUTE_003', 'WARNING', 'a', 'Path changed.', '/a', '/a/{id}']], self::findings($report));
        self::assertFalse($report->hasBreaking());
    }

    /**
     * @param list<array{string, string, string, string, ?string, ?string}> $findings
     * @param list<array{string, string, string}>                           $notices
     */
    #[DataProvider('controllerChanges')]
    public function testControllerChanges(mixed $before, mixed $after, array $findings, array $notices): void
    {
        $report = self::compare(
            self::snapshot(['a' => new Route('/a', ['_controller' => $before])]),
            self::snapshot(['a' => new Route('/a', ['_controller' => $after])]),
        );

        self::assertSame($findings, self::findings($report));
        self::assertSame($notices, self::notices($report));
    }

    /**
     * @return iterable<string, array{mixed, mixed, list<array{string, string, string, string, ?string, ?string}>, list<array{string, string, string}>}>
     */
    public static function controllerChanges(): iterable
    {
        $unverifiable = 'The controller cannot be compared: it is recorded as %s in the baseline and %s in the current snapshot.';

        yield 'same known controller' => ['App\Ctrl::run', '\App\Ctrl::run', [], []];
        yield 'known controller changed' => ['App\Ctrl::run', 'App\Ctrl::other', [['ROUTE_005', 'WARNING', 'a', 'Controller changed.', 'App\Ctrl::run', 'App\Ctrl::other']], []];
        yield 'known controller removed' => ['App\Ctrl::run', null, [['ROUTE_005', 'WARNING', 'a', 'Controller removed.', 'App\Ctrl::run', null]], []];
        yield 'known controller became unsupported' => ['App\Ctrl::run', static fn (): string => 'x', [], [['CONTROLLER_UNVERIFIABLE', 'a', \sprintf($unverifiable, 'known', 'unsupported (closure)')]]];
        yield 'unsupported controller became known' => ['bad controller', 'App\Ctrl::run', [], [['CONTROLLER_UNVERIFIABLE', 'a', \sprintf($unverifiable, 'unsupported (string)', 'known')]]];
        yield 'absent controller became known' => [null, 'App\Ctrl::run', [], []];
        yield 'absent controller stays absent' => [null, null, [], []];
    }

    /**
     * @param list<string>                                                  $before
     * @param list<string>                                                  $after
     * @param list<array{string, string, string, string, ?string, ?string}> $findings
     */
    #[DataProvider('methodChanges')]
    public function testMethodChanges(array $before, array $after, array $findings): void
    {
        $report = self::compare(
            self::snapshot(['a' => new Route('/a', methods: $before)]),
            self::snapshot(['a' => new Route('/a', methods: $after)]),
        );

        self::assertSame($findings, self::findings($report));
    }

    /**
     * @return iterable<string, array{list<string>, list<string>, list<array{string, string, string, string, ?string, ?string}>}>
     */
    public static function methodChanges(): iterable
    {
        yield 'unchanged' => [['GET', 'POST'], ['post', 'get'], []];
        yield 'POST removed' => [['GET', 'POST'], ['GET'], [['ROUTE_004', 'BREAKING', 'a', 'Method POST is no longer accepted.', 'POST', null]]];
        yield 'two methods removed' => [['DELETE', 'GET', 'PUT'], ['GET'], [
            ['ROUTE_004', 'BREAKING', 'a', 'Method DELETE is no longer accepted.', 'DELETE', null],
            ['ROUTE_004', 'BREAKING', 'a', 'Method PUT is no longer accepted.', 'PUT', null],
        ]];
        yield 'method added' => [['GET'], ['GET', 'POST'], []];
        yield 'unrestricted to GET' => [[], ['GET'], [['ROUTE_004', 'BREAKING', 'a', 'Route accepted any method and now accepts only GET, HEAD.', 'ANY', 'GET, HEAD']]];
        yield 'unrestricted to POST' => [[], ['POST'], [['ROUTE_004', 'BREAKING', 'a', 'Route accepted any method and now accepts only POST.', 'ANY', 'POST']]];
        yield 'restricted to unrestricted' => [['GET'], [], []];
        yield 'unrestricted stays unrestricted' => [[], [], []];
        yield 'GET and HEAD to GET' => [['GET', 'HEAD'], ['GET'], []];
        yield 'GET to GET and HEAD' => [['GET'], ['GET', 'HEAD'], []];
        yield 'GET to HEAD' => [['GET'], ['HEAD'], [['ROUTE_004', 'BREAKING', 'a', 'Method GET is no longer accepted.', 'GET', null]]];
        yield 'HEAD to POST' => [['HEAD'], ['POST'], [['ROUTE_004', 'BREAKING', 'a', 'Method HEAD is no longer accepted.', 'HEAD', null]]];
        yield 'GET to POST removes the implicit HEAD' => [['GET'], ['POST'], [
            ['ROUTE_004', 'BREAKING', 'a', 'Method GET is no longer accepted.', 'GET', null],
            ['ROUTE_004', 'BREAKING', 'a', 'Method HEAD is no longer accepted.', 'HEAD', null],
        ]];
    }

    public function testMultiHopAliasStaysCompatibleWhileItResolves(): void
    {
        $baseline = self::snapshot(['target' => new Route('/t')], ['first' => 'second', 'second' => 'target']);
        $current = self::snapshot(['target' => new Route('/t')], ['first' => 'third', 'third' => 'second', 'second' => 'target']);

        $report = self::compare($baseline, $current);

        self::assertSame([], self::findings($report));
        self::assertSame([], $report->notices);
    }

    public function testAliasTargetChangeIsComparedOnceUnderTheFirstAliasName(): void
    {
        $routes = ['one' => new Route('/one', methods: ['GET']), 'two' => new Route('/two', methods: ['GET'])];
        $baseline = self::snapshot($routes, ['legacy_a' => 'one', 'legacy_b' => 'one']);
        $current = self::snapshot($routes, ['legacy_a' => 'two', 'legacy_b' => 'two']);

        self::assertSame([['ROUTE_003', 'WARNING', 'legacy_a', 'Path changed.', '/one', '/two']], self::findings(self::compare($baseline, $current)));
    }

    public function testRouteComparedWithItselfIsReportedUnderItsOwnNameNotUnderAnAlias(): void
    {
        $baseline = self::snapshot(['b' => new Route('/b')], ['a' => 'b']);
        $current = self::snapshot(['b' => new Route('/b2')], ['a' => 'b']);

        self::assertSame([['ROUTE_003', 'WARNING', 'b', 'Path changed.', '/b', '/b2']], self::findings(self::compare($baseline, $current)));
    }

    public function testDanglingCurrentAliasIsRemovedWithANotice(): void
    {
        $baseline = self::snapshot(['target' => new Route('/t')], ['legacy' => 'target']);
        $current = self::snapshot(['other' => new Route('/t')], ['legacy' => 'target']);

        $report = self::compare($baseline, $current);

        self::assertSame([
            ['ROUTE_002', 'BREAKING', 'legacy', 'Name no longer resolves to a route.', 'target', null],
            ['ROUTE_001', 'INFO', 'other', 'Route added.', null, '/t'],
            ['ROUTE_002', 'BREAKING', 'target', 'Name no longer resolves to a route.', 'target', null],
        ], self::findings($report));
        self::assertSame([['CURRENT_ALIAS_UNRESOLVED', 'legacy', 'The alias does not resolve to a route in the current snapshot (missing target).']], self::notices($report));
    }

    public function testCyclicCurrentAliasIsRemovedWithANotice(): void
    {
        $baseline = self::snapshot(['target' => new Route('/t')], ['legacy' => 'target']);
        $current = self::snapshot(['target' => new Route('/t')], ['legacy' => 'loop', 'loop' => 'legacy']);

        $report = self::compare($baseline, $current);

        self::assertSame([['ROUTE_002', 'BREAKING', 'legacy', 'Name no longer resolves to a route.', 'target', null]], self::findings($report));
        self::assertSame([
            ['CURRENT_ALIAS_UNRESOLVED', 'legacy', 'The alias does not resolve to a route in the current snapshot (cycle).'],
            ['CURRENT_ALIAS_UNRESOLVED', 'loop', 'The alias does not resolve to a route in the current snapshot (cycle).'],
        ], self::notices($report));
    }

    public function testUnresolvableCurrentOnlyAliasesGiveOnlyANotice(): void
    {
        $baseline = self::snapshot(['a' => new Route('/a')]);
        $current = self::snapshot(['a' => new Route('/a')], ['fine' => 'a', 'ghost' => 'missing', 'into_loop' => 'loop', 'loop' => 'loop_back', 'loop_back' => 'loop']);

        $report = self::compare($baseline, $current);

        self::assertSame([], self::findings($report));
        self::assertSame([
            ['CURRENT_ALIAS_UNRESOLVED', 'ghost', 'The alias does not resolve to a route in the current snapshot (missing target).'],
            ['CURRENT_ALIAS_UNRESOLVED', 'into_loop', 'The alias does not resolve to a route in the current snapshot (cycle).'],
            ['CURRENT_ALIAS_UNRESOLVED', 'loop', 'The alias does not resolve to a route in the current snapshot (cycle).'],
            ['CURRENT_ALIAS_UNRESOLVED', 'loop_back', 'The alias does not resolve to a route in the current snapshot (cycle).'],
        ], self::notices($report));
        self::assertFalse($report->hasBreaking());
    }

    public function testAliasUnresolvedOnBothSidesGivesOneNoticePerSideAndNoFinding(): void
    {
        $baseline = self::snapshot(['a' => new Route('/a')], ['ghost' => 'missing']);
        $current = self::snapshot(['a' => new Route('/a')], ['ghost' => 'other_missing']);

        $report = self::compare($baseline, $current);

        self::assertSame([], self::findings($report));
        self::assertSame([
            ['BASELINE_ALIAS_UNRESOLVED', 'ghost', 'The alias does not resolve to a route in the baseline (missing target), so it is not compared.'],
            ['CURRENT_ALIAS_UNRESOLVED', 'ghost', 'The alias does not resolve to a route in the current snapshot (missing target).'],
        ], self::notices($report));
    }

    public function testAliasAlreadyUnresolvedInTheBaselineOnlyGivesANotice(): void
    {
        $baseline = self::snapshot(['a' => new Route('/a')], ['ghost' => 'missing', 'loop' => 'loop_back', 'loop_back' => 'loop']);
        $current = self::snapshot(['a' => new Route('/a')], []);

        $report = self::compare($baseline, $current);

        self::assertSame([], self::findings($report));
        self::assertSame([
            ['BASELINE_ALIAS_UNRESOLVED', 'ghost', 'The alias does not resolve to a route in the baseline (missing target), so it is not compared.'],
            ['BASELINE_ALIAS_UNRESOLVED', 'loop', 'The alias does not resolve to a route in the baseline (cycle), so it is not compared.'],
            ['BASELINE_ALIAS_UNRESOLVED', 'loop_back', 'The alias does not resolve to a route in the baseline (cycle), so it is not compared.'],
        ], self::notices($report));
    }

    public function testNumericNamesAreComparedAsNamesInByteOrder(): void
    {
        $baseline = self::snapshot(['0' => new Route('/zero'), '10' => new Route('/ten'), '2' => new Route('/two')], ['1' => '0']);
        $current = self::snapshot(['0' => new Route('/zéro'), '2' => new Route('/two'), '9' => new Route('/nine')], ['1' => '0']);

        self::assertSame([
            ['ROUTE_003', 'WARNING', '0', 'Path changed.', '/zero', '/zéro'],
            ['ROUTE_002', 'BREAKING', '10', 'Name no longer resolves to a route.', '10', null],
            ['ROUTE_001', 'INFO', '9', 'Route added.', null, '/nine'],
        ], self::findings(self::compare($baseline, $current)));
    }

    public function testReportDoesNotDependOnEntryOrder(): void
    {
        $routes = [
            'b' => new Route('/b', ['_controller' => 'App\B'], methods: ['GET', 'POST']),
            'a' => new Route('/a', ['_controller' => static fn (): string => 'x']),
            '10' => new Route('/ten'),
            '9' => new Route('/nine', methods: ['PUT']),
        ];
        $changed = [
            'b' => new Route('/b2', ['_controller' => 'App\C'], methods: ['GET']),
            'a' => new Route('/a', ['_controller' => 'App\A']),
            'c' => new Route('/c'),
            '9' => new Route('/nine', methods: ['GET']),
        ];
        $aliases = ['x' => 'b', 'y' => '10', 'z' => 'a'];

        $forward = self::compare(self::snapshot($routes, $aliases), self::snapshot($changed, $aliases));
        $reverse = self::compare(
            self::snapshot(array_reverse($routes, true), array_reverse($aliases, true)),
            self::snapshot(array_reverse($changed, true), array_reverse($aliases, true)),
        );

        self::assertEquals($forward, $reverse);
        self::assertSame(self::findings($forward), self::findings($reverse));
        self::assertSame(self::notices($forward), self::notices($reverse));
        self::assertSame([
            ['ROUTE_002', 'BREAKING', '10', 'Name no longer resolves to a route.', '10', null],
            ['ROUTE_004', 'BREAKING', '9', 'Method PUT is no longer accepted.', 'PUT', null],
            ['ROUTE_003', 'WARNING', 'b', 'Path changed.', '/b', '/b2'],
            ['ROUTE_004', 'BREAKING', 'b', 'Method POST is no longer accepted.', 'POST', null],
            ['ROUTE_005', 'WARNING', 'b', 'Controller changed.', 'App\B', 'App\C'],
            ['ROUTE_001', 'INFO', 'c', 'Route added.', null, '/c'],
            ['ROUTE_002', 'BREAKING', 'y', 'Name no longer resolves to a route.', '10', null],
        ], self::findings($forward));
        self::assertSame(['a', 'y'], array_map(static fn (Notice $notice): string => $notice->name, $forward->notices));
    }

    public function testReportSortsFindingsAndNoticesByNameRuleAndDetail(): void
    {
        $report = new RouteComparisonReport(
            [
                new Finding('ROUTE_004', Severity::BREAKING, 'b', 'Method PUT is no longer accepted.'),
                new Finding('ROUTE_003', Severity::WARNING, 'b', 'Path changed.'),
                new Finding('ROUTE_004', Severity::BREAKING, 'b', 'Method DELETE is no longer accepted.'),
                new Finding('ROUTE_001', Severity::INFO, '9', 'Route added.'),
                new Finding('ROUTE_001', Severity::INFO, '10', 'Route added.'),
            ],
            [new Notice('CODE_B', 'a', 'm'), new Notice('CODE_A', 'a', 'm'), new Notice('CODE_A', '10', 'm')],
        );

        self::assertSame([
            ['ROUTE_001', 'INFO', '10', 'Route added.', null, null],
            ['ROUTE_001', 'INFO', '9', 'Route added.', null, null],
            ['ROUTE_003', 'WARNING', 'b', 'Path changed.', null, null],
            ['ROUTE_004', 'BREAKING', 'b', 'Method DELETE is no longer accepted.', null, null],
            ['ROUTE_004', 'BREAKING', 'b', 'Method PUT is no longer accepted.', null, null],
        ], self::findings($report));
        self::assertSame([['CODE_A', '10', 'm'], ['CODE_A', 'a', 'm'], ['CODE_B', 'a', 'm']], self::notices($report));
    }

    private static function compare(RouteSnapshot $baseline, RouteSnapshot $current): RouteComparisonReport
    {
        return (new RouteSnapshotComparator(new AliasResolver()))->compare($baseline, $current);
    }

    /**
     * @param array<array-key, Route>  $routes
     * @param array<array-key, string> $aliases
     */
    private static function snapshot(array $routes, array $aliases = []): RouteSnapshot
    {
        $collection = new RouteCollection();
        foreach ($routes as $name => $route) {
            $collection->add((string) $name, $route);
        }
        foreach ($aliases as $name => $target) {
            $collection->addAlias((string) $name, $target);
        }

        return (new RouteSnapshotFactory())->fromRouteCollection($collection);
    }

    /**
     * @return list<array{string, string, string, string, ?string, ?string}>
     */
    private static function findings(RouteComparisonReport $report): array
    {
        return array_map(
            static fn (Finding $finding): array => [$finding->rule, $finding->severity->value, $finding->name, $finding->message, $finding->before, $finding->after],
            $report->findings,
        );
    }

    /**
     * @return list<array{string, string, string}>
     */
    private static function notices(RouteComparisonReport $report): array
    {
        return array_map(static fn (Notice $notice): array => [$notice->code, $notice->name, $notice->message], $report->notices);
    }
}
