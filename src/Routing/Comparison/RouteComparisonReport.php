<?php

declare(strict_types=1);

namespace ChangeGuard\Routing\Comparison;

/**
 * Findings and notices of one comparison in a fixed order (name byte order, then rule or code, then detail), with
 * the limits the comparison never verifies.
 */
final readonly class RouteComparisonReport
{
    private const array LIMITATIONS = [
        'Route precedence and shadowing are not compared.',
        'Host, schemes, requirements, condition, defaults and options are not compared.',
        'GET and HEAD are compared with the semantics of Symfony\'s default URL matchers; a custom matcher may differ.',
        'Findings describe changes between recorded route contracts, not runtime or matching equivalence.',
    ];

    /** @var list<Finding> */
    public array $findings;

    /** @var list<Notice> */
    public array $notices;

    /**
     * @param list<Finding> $findings
     * @param list<Notice>  $notices
     */
    public function __construct(array $findings, array $notices)
    {
        usort($findings, static fn (Finding $a, Finding $b): int => self::compare(
            [$a->name, $a->rule, $a->message, $a->before ?? '', $a->after ?? ''],
            [$b->name, $b->rule, $b->message, $b->before ?? '', $b->after ?? ''],
        ));
        usort($notices, static fn (Notice $a, Notice $b): int => self::compare([$a->name, $a->code, $a->message], [$b->name, $b->code, $b->message]));

        $this->findings = $findings;
        $this->notices = $notices;
    }

    /**
     * @return list<string>
     */
    public function limitations(): array
    {
        return self::LIMITATIONS;
    }

    public function hasBreaking(): bool
    {
        foreach ($this->findings as $finding) {
            if (Severity::BREAKING === $finding->severity) {
                return true;
            }
        }

        return false;
    }

    /**
     * Byte-wise, so that numeric names such as "10" and "9" never compare as numbers.
     *
     * @param list<string> $a
     * @param list<string> $b
     */
    private static function compare(array $a, array $b): int
    {
        foreach ($a as $index => $value) {
            $order = strcmp($value, $b[$index]);
            if (0 !== $order) {
                return $order;
            }
        }

        return 0;
    }
}
