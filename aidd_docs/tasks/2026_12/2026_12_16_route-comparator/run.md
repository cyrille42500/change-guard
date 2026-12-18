# Run: Compare route snapshots and classify contract changes

## Run 1

- Head: `dd2d2c9`
- Left: nothing committed or pushed (the caller asked for working-tree changes only); an `AliasResolution` result class was added next to `AliasResolver`, not in the plan's projection; a pair of target routes is reported under the route's own name when it is still the same route, then under a name that was a route in the baseline, then under the first alias in byte order (the plan said first name in byte order; the caller asked for route names first); `AliasResolver` is registered as a private service because the comparator depends on it; `BundleBootTest` gained `CoversClass(ChangeGuardBundle)` rather than `UsesClass`, since booting only runs the bundle's own code; no coverage driver (pcov or Xdebug) is available on PHP 8.6 here and building pcov was not permitted, so "no risky test with coverage enabled" is left to a run with a driver; PHP 8.4 is left to CI.

| Task | Validation | Result |
| ---- | ---------- | ------ |
| 1.1 | Name both route and alias (also numeric), wrong `targetRegistered` (also numeric and alias-to-alias), precedence missing, duplicating, adding a name, `vendor/bin/phpunit` (`RouteSnapshotTest`, `RouteSnapshotFactoryTest`, `RouteSnapshotJsonEncoderTest`) | `InvalidArgumentException` for each; existing factory and encoder tests green |
| 1.2 | Every refused input asserts the location in the message and no fixture value (`SECRET`) in it; invalid JSON keeps `JsonException` as previous, `vendor/bin/phpunit` (`RouteSnapshotJsonDecoderTest`) | green |
| 1.3 | Encoder output decoded and re-encoded (fixture, empty, numeric `0`/`10`, non-ASCII), 51 malformed cases from the phase Test Scope, `vendor/bin/phpunit` (`RouteSnapshotJsonDecoderTest`) | byte-identical round trip; every malformed case refused at its location |
| 2.1 | Findings and notices sorted by name byte order (`10` before `9`), rule, detail; reverse-built snapshots give equal reports, `vendor/bin/phpunit` (`RouteSnapshotComparatorTest`) | green |
| 2.2 | Route to itself, numeric names, single and multi hop, dangling, chain to dangling, cycle, chain into cycle, self alias, `vendor/bin/phpunit` (`AliasResolverTest`) | green |
| 2.3 | ROUTE_001..005 positive and negative, removed route replaced by alias, alias target change reported once, same-route pair under the route name, dangling and cyclic current alias, baseline-unresolved alias, 13 method cases (unrestricted, GET/HEAD), 7 controller cases, `vendor/bin/phpunit` (`RouteSnapshotComparatorTest`) | green |
| 3.1 | Kernel boot with `RouteSnapshotJsonDecoder`, `AliasResolver`, `RouteSnapshotComparator` as private services fetched through test aliases, `vendor/bin/phpunit` (`RouteSnapshotComparisonTest`, `BundleBootTest`) | container compiles; services resolved |
| 3.2 | Capture, encode, decode, compare with a fresh kernel; seeded baseline (route removed, DELETE added), `vendor/bin/phpunit` (`RouteSnapshotComparisonTest`) | no findings or notices; ROUTE_001 `fixture_invoke` and ROUTE_004 `DELETE` on `fixture_submit`; coverage metadata added, not verified with a driver |
| 3.3 | README status, comparison section (rules, aliases, GET/HEAD, notices, limits, strict baseline), alias bullet and "normalized where applicable" wording read against the code and tests | matches |
| 3.4 | `composer check` on PHP 8.6 / Symfony 8.2; `phpstan` and `phpunit` on PHP 8.6 with every Symfony component pinned to 7.4.* as CI does, then lock and vendor restored | exit 0, 167 tests OK, PHPStan max no errors; Symfony 7.4.27: PHPStan no errors, 167 tests OK |

## Run 2

- Head: `8d4df16`
- Review fixes: the decoder checks the top level is an object, then `format`, then `version`, then the exact top-level keys, so another format or version is diagnosed as such whatever its shape; the unreachable `try`/`catch` around `new RouteSnapshot(...)` is gone; route and alias names in error locations are JSON-quoted (`routes."show".methods`); unused `AliasResolution::isResolved()` removed; README states that a current-only alias with an unresolvable target produces no notice.
- Deviation: unexpected keys are JSON-quoted in locations too (`"extra"`, `routes."show"."host"`), since they are document-supplied like names; missing keys stay bare.
- Left: PHP 8.4 / Symfony 7.4 runs are left to CI; no coverage driver here.

| Task | Validation | Result |
| ---- | ---------- | ------ |
| 1.1 | Unchanged; `vendor/bin/phpunit` (`RouteSnapshotTest`) | green |
| 1.2 | Locations JSON-quote names and unexpected keys; outer quotes dropped from the message (`686d33c`); route and alias names with a quote, newline and tab, `vendor/bin/phpunit` (`RouteSnapshotJsonDecoderTest`) | message on one line, escaped, no value leaked |
| 1.3 | `format` then `version` checked before the key set; version 2 with an extra and with a missing top-level key, `{"format":"other"}`, `{"version":1}`; unreachable `try`/`catch` and encoding fallback removed, `vendor/bin/phpunit` (`RouteSnapshotJsonDecoderTest`) | refused at `version`, `version`, `format`, `format` |
| 2.1 | Unchanged; `vendor/bin/phpunit` (`RouteSnapshotComparatorTest`) | green |
| 2.2 | Unused `AliasResolution::isResolved()` removed, `vendor/bin/phpunit` (`AliasResolverTest`) | green |
| 2.3 | Unchanged; `vendor/bin/phpunit` (`RouteSnapshotComparatorTest`) | green |
| 3.1 | Unchanged; `vendor/bin/phpunit` (`BundleBootTest`, `RouteSnapshotComparisonTest`) | green |
| 3.2 | Unchanged; `vendor/bin/phpunit` (`RouteSnapshotComparisonTest`) | green |
| 3.3 | README strict-baseline paragraph (quoted locations, format and version first) and known limit on current-only aliases read against the code | matches |
| 3.4 | `composer validate --strict`, `cs:check`, `phpstan`, `test` on PHP 8.6 / Symfony 8.2 at `686d33c`; Symfony 7.4 left to CI for this run | exit 0, 173 tests OK, PHPStan no errors |

## Run 3

- Head: `e5b2157`
- Review fixes: the decoder refuses a member name repeated in one object at any depth, compared after JSON unescaping, through a byte scanner (`JsonDuplicateMemberDetector`) that runs once `json_decode()` has accepted the syntax; the first duplicate in document order is reported at its path (`routes."show".methods.restricted`, `aliases."view"`), with reason `is a duplicate member`. The controller status is dispatched with `match` (strict), so `true`, `0`, `null` or a list never pass as `known`. `CURRENT_ALIAS_UNRESOLVED` is emitted once for every unresolvable current alias, current-only and already-unresolved ones included, with no finding for names that never resolved in the baseline; `ROUTE_002` is unchanged. `AliasResolver` resolves every name of a snapshot in one pass that follows each alias once, kept per snapshot in a `WeakMap`, so resolution is O(routes + aliases). CI gained a `Coverage (PHP 8.6 / Symfony 8.2)` job (pcov, `composer audit --locked`, `composer test:coverage`, summary in `$GITHUB_STEP_SUMMARY`); README and CONTRIBUTING describe it.
- Deviations: the coverage job pins every Symfony component to `8.2.*` the way the matrix does, rather than a bare `composer update`, so its name stays true once a later Symfony line ships. A duplicate location prints format keys bare, and route or alias names and other keys JSON-quoted, which matches how `keys()` reports locations.
- Left: no coverage driver is available here, so the strict coverage metadata was checked by reading every test class and by listing the source classes each test file loads. Only the functional kernel tests load classes they do not declare (container compilation reflects on the service classes without running them), and that is left for the coverage job to confirm. PHP 8.4 / Symfony 7.4 is also left to CI.

| Task | Validation | Result |
| ---- | ---------- | ------ |
| 1.1 | Unchanged; `vendor/bin/phpunit` (`RouteSnapshotTest`) | green |
| 1.2 | Duplicate members (top-level, escaped `\u0076ersion`, unknown key with a quote, route name, escaped route name, route, methods, controller and alias keys, object in an array, first in document order, inner before outer) refused at their path with no value in the message; the scanner's own cases (strings holding `{`, `:`, `,`, `\"`, backslashes, numeric-looking names, values equal to keys, sibling objects, surrogate pairs), `vendor/bin/phpunit` (`RouteSnapshotJsonDecoderTest`, `JsonDuplicateMemberDetectorTest`) | green |
| 1.3 | Controller status `true`, `false`, `0`, `1`, `null`, list, object, `KNOWN` refused at `routes."show".controller.status`; names and paths holding quotes, braces, colons and commas round-trip, `vendor/bin/phpunit` (`RouteSnapshotJsonDecoderTest`) | green |
| 2.1 | Unchanged; `vendor/bin/phpunit` (`RouteSnapshotComparatorTest`) | green |
| 2.2 | 5000-alias chain ending at a route, at a missing target and in a cycle back to its middle, every alias resolved in both orders; tails listed before and after a cycle; separate snapshots not mixed, `vendor/bin/phpunit` (`AliasResolverTest`) | green |
| 2.3 | Current-only dangling and cyclic aliases (and a tail into a cycle) give only notices; an alias unresolved on both sides gives one notice per side and no finding; cyclic current alias also notices its loop partner, `vendor/bin/phpunit` (`RouteSnapshotComparatorTest`) | green |
| 3.1 | Unchanged; `vendor/bin/phpunit` (`BundleBootTest`) | green |
| 3.2 | `UsesClass(JsonDuplicateMemberDetector)` added to the functional comparison test; every test class read and its loaded source classes listed against its metadata, `vendor/bin/phpunit` (`RouteSnapshotComparisonTest`) | green; strict metadata not run with a driver |
| 3.3 | README strict-baseline paragraph (duplicates, strict status), `CURRENT_ALIAS_UNRESOLVED` row, removed known limit on current-only aliases, coverage job paragraph; CONTRIBUTING `composer test:coverage` read against the code and `ci.yml` | matches |
| 3.4 | `composer validate --strict`, `cs:check`, `phpstan`, `test`, `check` on PHP 8.6 / Symfony 8.2 (assert round 3) | exit 0, 226 tests OK, PHPStan no errors |
