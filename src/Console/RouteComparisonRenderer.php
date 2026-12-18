<?php

declare(strict_types=1);

namespace ChangeGuard\Console;

use ChangeGuard\Routing\Comparison\Finding;
use ChangeGuard\Routing\Comparison\Notice;
use ChangeGuard\Routing\Comparison\RouteComparisonReport;
use ChangeGuard\Routing\Comparison\Severity;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Writes a comparison report as readable, deterministic console lines: findings, notices grouped by code,
 * limitations and a summary.
 */
final class RouteComparisonRenderer
{
    public function render(RouteComparisonReport $report, OutputInterface $output): void
    {
        $output->writeln('Findings:');
        if ([] === $report->findings) {
            $output->writeln('  No route contract change detected.');
        }
        foreach ($report->findings as $finding) {
            $output->writeln(\sprintf(
                '  [%s] %s %s: %s',
                $finding->severity->value,
                ConsoleText::escape($finding->rule),
                ConsoleText::quote($finding->name),
                ConsoleText::escape($finding->message),
            ));
            if (null !== $finding->before) {
                $output->writeln('      before: '.ConsoleText::quote($finding->before));
            }
            if (null !== $finding->after) {
                $output->writeln('      after: '.ConsoleText::quote($finding->after));
            }
        }

        if ([] !== $report->notices) {
            $output->writeln(['', 'Notices:']);
            foreach (self::groupByCode($report->notices) as $code => $notices) {
                $output->writeln(\sprintf('  %s (%d):', ConsoleText::escape($code), \count($notices)));
                foreach ($notices as $notice) {
                    $output->writeln(\sprintf('    %s: %s', ConsoleText::quote($notice->name), ConsoleText::escape($notice->message)));
                }
            }
        }

        $output->writeln(['', 'Limitations (not verified):']);
        foreach ($report->limitations() as $limitation) {
            $output->writeln('  - '.ConsoleText::escape($limitation));
        }

        $count = static fn (Severity $severity): int => \count(array_filter(
            $report->findings,
            static fn (Finding $finding): bool => $severity === $finding->severity,
        ));
        $output->writeln(['', \sprintf(
            'Summary: %d breaking, %d warning, %d info, %d %s.',
            $count(Severity::BREAKING),
            $count(Severity::WARNING),
            $count(Severity::INFO),
            \count($report->notices),
            1 === \count($report->notices) ? 'notice' : 'notices',
        )]);
    }

    /**
     * Groups notices by code in code byte order, each group keeping the report order.
     *
     * @param list<Notice> $notices
     *
     * @return array<string, list<Notice>>
     */
    private static function groupByCode(array $notices): array
    {
        $groups = [];
        foreach ($notices as $notice) {
            $groups[$notice->code][] = $notice;
        }
        uksort($groups, static fn (string $a, string $b): int => strcmp($a, $b));

        return $groups;
    }
}
