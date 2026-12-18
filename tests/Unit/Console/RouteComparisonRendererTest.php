<?php

declare(strict_types=1);

namespace ChangeGuard\Tests\Unit\Console;

use ChangeGuard\Console\ConsoleText;
use ChangeGuard\Console\RouteComparisonRenderer;
use ChangeGuard\Routing\Comparison\Finding;
use ChangeGuard\Routing\Comparison\Notice;
use ChangeGuard\Routing\Comparison\RouteComparisonReport;
use ChangeGuard\Routing\Comparison\Severity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\BufferedOutput;

#[CoversClass(RouteComparisonRenderer::class)]
#[UsesClass(ConsoleText::class)]
#[UsesClass(RouteComparisonReport::class)]
#[UsesClass(Finding::class)]
#[UsesClass(Notice::class)]
#[UsesClass(Severity::class)]
final class RouteComparisonRendererTest extends TestCase
{
    private const string LIMITATIONS = <<<'TXT'

        Limitations (not verified):
          - Route precedence and shadowing are not compared.
          - Host, schemes, requirements, condition, defaults and options are not compared.
          - GET and HEAD are compared with the semantics of Symfony's default URL matchers; a custom matcher may differ.
          - Findings describe changes between recorded route contracts, not runtime or matching equivalence.

        TXT;

    public function testRendersFindingsWithDetailsLimitationsAndSummary(): void
    {
        $report = new RouteComparisonReport([
            new Finding(Finding::ROUTE_ADDED, Severity::INFO, 'new_route', 'Route added.', after: '/new'),
            new Finding(Finding::PATH_CHANGED, Severity::WARNING, 'moved', 'Path changed.', '/old', '/moved'),
            new Finding(Finding::ROUTE_REMOVED, Severity::BREAKING, 'gone', 'Name no longer resolves to a route.', before: 'gone'),
            new Finding(Finding::METHOD_REMOVED, Severity::BREAKING, 'moved', 'Method DELETE is no longer accepted.', 'DELETE'),
        ], []);

        self::assertSame(<<<'TXT'
            Findings:
              [BREAKING] ROUTE_002 "gone": Name no longer resolves to a route.
                  before: "gone"
              [WARNING] ROUTE_003 "moved": Path changed.
                  before: "/old"
                  after: "/moved"
              [BREAKING] ROUTE_004 "moved": Method DELETE is no longer accepted.
                  before: "DELETE"
              [INFO] ROUTE_001 "new_route": Route added.
                  after: "/new"

            TXT.self::LIMITATIONS.<<<'TXT'

            Summary: 2 breaking, 1 warning, 1 info, 0 notices.

            TXT, $this->render($report));
    }

    public function testRendersAnEmptyReport(): void
    {
        self::assertSame(<<<'TXT'
            Findings:
              No route contract change detected.

            TXT.self::LIMITATIONS.<<<'TXT'

            Summary: 0 breaking, 0 warning, 0 info, 0 notices.

            TXT, $this->render(new RouteComparisonReport([], [])));
    }

    public function testGroupsNoticesByCodeWithCounts(): void
    {
        $unverifiable = 'The controller cannot be compared: it is recorded as unsupported (closure) in the baseline and unsupported (closure) in the current snapshot.';
        $report = new RouteComparisonReport([], [
            new Notice(Notice::CONTROLLER_UNVERIFIABLE, 'c', $unverifiable),
            new Notice(Notice::CURRENT_ALIAS_UNRESOLVED, 'alias', 'The alias does not resolve to a route in the current snapshot (cycle).'),
            new Notice(Notice::CONTROLLER_UNVERIFIABLE, 'a', $unverifiable),
            new Notice(Notice::CONTROLLER_UNVERIFIABLE, 'b', $unverifiable),
        ]);

        self::assertSame(<<<TXT
            Findings:
              No route contract change detected.

            Notices:
              CONTROLLER_UNVERIFIABLE (3):
                "a": {$unverifiable}
                "b": {$unverifiable}
                "c": {$unverifiable}
              CURRENT_ALIAS_UNRESOLVED (1):
                "alias": The alias does not resolve to a route in the current snapshot (cycle).

            TXT.self::LIMITATIONS.<<<'TXT'

            Summary: 0 breaking, 0 warning, 0 info, 4 notices.

            TXT, $this->render($report));
    }

    public function testSingleNoticeIsCountedInTheSingular(): void
    {
        $report = new RouteComparisonReport([], [new Notice(Notice::BASELINE_ALIAS_UNRESOLVED, 'a', 'Unresolved.')]);

        self::assertStringEndsWith("Summary: 0 breaking, 0 warning, 0 info, 1 notice.\n", $this->render($report));
    }

    public function testHostileNamesAndValuesStayOnOneInertLine(): void
    {
        $hostile = "<error>x</>\n\r\e[31m\x7F\u{85}\u{202E}\xFF";
        $report = new RouteComparisonReport(
            [new Finding(Finding::PATH_CHANGED, Severity::WARNING, $hostile, 'Path changed.', $hostile, '/'.$hostile)],
            [new Notice(Notice::CURRENT_ALIAS_UNRESOLVED, $hostile, 'Method <info>'.$hostile)],
        );
        $escaped = '<error>x</>\u000a\u000d\u001b[31m\u007f\u0085\u202e\xff';

        foreach ([false, true] as $decorated) {
            $output = $this->render($report, $decorated);

            self::assertStringContainsString(\sprintf('  [WARNING] ROUTE_003 "%s": Path changed.'."\n", $escaped), $output);
            self::assertStringContainsString(\sprintf('      before: "%s"'."\n", $escaped), $output);
            self::assertStringContainsString(\sprintf('      after: "/%s"'."\n", $escaped), $output);
            self::assertStringContainsString(\sprintf('    "%s": Method <info>%s'."\n", $escaped, $escaped), $output);
            // Only line feeds end lines; no other control byte, C1 or bidi character, and no invalid UTF-8 remains.
            self::assertDoesNotMatchRegularExpression('/[\x00-\x09\x0B-\x1F\x7F]/', $output);
            self::assertDoesNotMatchRegularExpression('/[\x{80}-\x{9F}\x{202E}]/u', $output);
            self::assertTrue(mb_check_encoding($output, 'UTF-8'));
        }
    }

    public function testOutputIsIdenticalAcrossRuns(): void
    {
        $report = new RouteComparisonReport(
            [new Finding(Finding::ROUTE_ADDED, Severity::INFO, 'a', 'Route added.', after: '/a')],
            [new Notice(Notice::CONTROLLER_UNVERIFIABLE, 'b', 'Unverifiable.')],
        );

        self::assertSame($this->render($report), $this->render($report));
    }

    private function render(RouteComparisonReport $report, bool $decorated = false): string
    {
        $output = new BufferedOutput(decorated: $decorated);
        (new RouteComparisonRenderer())->render($report, $output);

        return $output->fetch();
    }
}
