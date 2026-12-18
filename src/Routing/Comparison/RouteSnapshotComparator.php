<?php

declare(strict_types=1);

namespace ChangeGuard\Routing\Comparison;

use ChangeGuard\Routing\Snapshot\ControllerReference;
use ChangeGuard\Routing\Snapshot\HttpMethods;
use ChangeGuard\Routing\Snapshot\RouteEntry;
use ChangeGuard\Routing\Snapshot\RouteSnapshot;

/**
 * Classifies the route contract changes between a trusted baseline snapshot and the current one.
 */
final readonly class RouteSnapshotComparator
{
    public function __construct(private AliasResolver $resolver)
    {
    }

    public function compare(RouteSnapshot $baseline, RouteSnapshot $current): RouteComparisonReport
    {
        $findings = [];
        $notices = [];

        foreach (array_keys($current->routes) as $name) {
            $name = (string) $name;
            if (!\array_key_exists($name, $baseline->routes) && !\array_key_exists($name, $baseline->aliases)) {
                $findings[] = new Finding(Finding::ROUTE_ADDED, Severity::INFO, $name, 'Route added.', after: $current->routes[$name]->path);
            }
        }

        // Every unresolvable current alias gets a notice, whether or not the baseline knew the name.
        foreach (array_keys($current->aliases) as $name) {
            $name = (string) $name;
            $after = $this->resolver->resolve($current, $name);
            if (null === $after->route) {
                $notices[] = new Notice(Notice::CURRENT_ALIAS_UNRESOLVED, $name, \sprintf('The alias does not resolve to a route in the current snapshot (%s).', $after->failure));
            }
        }

        /** @var list<array{string, string, string}> $pairs name, baseline route, current route */
        $pairs = [];
        foreach (self::names($baseline) as $name) {
            $before = $this->resolver->resolve($baseline, $name);
            if (null === $before->route) {
                $notices[] = new Notice(Notice::BASELINE_ALIAS_UNRESOLVED, $name, \sprintf('The alias does not resolve to a route in the baseline (%s), so it is not compared.', $before->failure));
                continue;
            }

            $after = $this->resolver->resolve($current, $name);
            if (null === $after->route) {
                $findings[] = new Finding(Finding::ROUTE_REMOVED, Severity::BREAKING, $name, 'Name no longer resolves to a route.', before: $before->route);
                continue;
            }

            $pairs[] = [$name, $before->route, $after->route];
        }

        // Each pair of routes is compared once: under a route that still is the same route, else under a name that
        // was a route in the baseline, else under the first alias in byte order.
        usort($pairs, static fn (array $a, array $b): int => (self::rank($a) <=> self::rank($b)) ?: strcmp($a[0], $b[0]));
        $compared = [];
        foreach ($pairs as [$name, $before, $after]) {
            if (isset($compared[$before][$after])) {
                continue;
            }
            $compared[$before][$after] = true;
            $this->compareRoutes($name, $baseline->routes[$before], $current->routes[$after], $findings, $notices);
        }

        return new RouteComparisonReport($findings, $notices);
    }

    /**
     * @param list<Finding> $findings
     * @param list<Notice>  $notices
     */
    private function compareRoutes(string $name, RouteEntry $before, RouteEntry $after, array &$findings, array &$notices): void
    {
        if ($before->path !== $after->path) {
            $findings[] = new Finding(Finding::PATH_CHANGED, Severity::WARNING, $name, 'Path changed.', $before->path, $after->path);
        }

        $this->compareMethods($name, $before->methods, $after->methods, $findings);
        $this->compareControllers($name, $before->controller, $after->controller, $findings, $notices);
    }

    /**
     * @param list<Finding> $findings
     */
    private function compareMethods(string $name, HttpMethods $before, HttpMethods $after, array &$findings): void
    {
        if (!$after->isRestricted()) {
            return;
        }

        $accepted = self::effective($after);
        if (!$before->isRestricted()) {
            $list = implode(', ', $accepted);
            $findings[] = new Finding(Finding::METHOD_REMOVED, Severity::BREAKING, $name, \sprintf('Route accepted any method and now accepts only %s.', $list), 'ANY', $list);

            return;
        }

        foreach (array_diff(self::effective($before), $accepted) as $method) {
            $findings[] = new Finding(Finding::METHOD_REMOVED, Severity::BREAKING, $name, \sprintf('Method %s is no longer accepted.', $method), $method);
        }
    }

    /**
     * @param list<Finding> $findings
     * @param list<Notice>  $notices
     */
    private function compareControllers(string $name, ControllerReference $before, ControllerReference $after, array &$findings, array &$notices): void
    {
        if (ControllerReference::UNSUPPORTED === $before->status() || ControllerReference::UNSUPPORTED === $after->status()) {
            $notices[] = new Notice(Notice::CONTROLLER_UNVERIFIABLE, $name, \sprintf(
                'The controller cannot be compared: it is recorded as %s in the baseline and %s in the current snapshot.',
                self::describe($before),
                self::describe($after),
            ));

            return;
        }
        if (ControllerReference::KNOWN !== $before->status() || $before->identifier() === $after->identifier()) {
            return;
        }

        $findings[] = null === $after->identifier()
            ? new Finding(Finding::CONTROLLER_CHANGED, Severity::WARNING, $name, 'Controller removed.', $before->identifier())
            : new Finding(Finding::CONTROLLER_CHANGED, Severity::WARNING, $name, 'Controller changed.', $before->identifier(), $after->identifier());
    }

    /**
     * Declared methods plus HEAD when GET is declared, as Symfony's default matchers accept HEAD for GET routes.
     *
     * @return list<string>
     */
    private static function effective(HttpMethods $methods): array
    {
        $allowed = $methods->allowed();
        if (\in_array('GET', $allowed, true) && !\in_array('HEAD', $allowed, true)) {
            $allowed[] = 'HEAD';
            usort($allowed, strcmp(...));
        }

        return $allowed;
    }

    private static function describe(ControllerReference $controller): string
    {
        return match ($controller->status()) {
            ControllerReference::UNSUPPORTED => \sprintf('unsupported (%s)', $controller->kind()),
            default => $controller->status(),
        };
    }

    /**
     * @param array{string, string, string} $pair
     */
    private static function rank(array $pair): int
    {
        [$name, $before, $after] = $pair;
        if ($name === $before) {
            return $name === $after ? 0 : 1;
        }

        return 2;
    }

    /**
     * @return list<string> route and alias names in byte order
     */
    private static function names(RouteSnapshot $snapshot): array
    {
        $names = array_map(strval(...), [...array_keys($snapshot->routes), ...array_keys($snapshot->aliases)]);
        usort($names, strcmp(...));

        return $names;
    }
}
