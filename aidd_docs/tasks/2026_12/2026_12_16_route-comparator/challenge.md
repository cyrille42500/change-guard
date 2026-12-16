# Challenge: Strict v1 route snapshot decoder and deterministic route comparator (issue #3)

## Round 1

Aim: let the check command (#4) trust a baseline and tell CI, deterministically, which recorded route contracts were lost, without ever claiming compatibility it did not verify.

### Deal breakers

- None

### To decide

- A baseline captured in one environment and checked in another reports every environment-only route as removed, evidence `/tmp/chal3/t.php` case 2: baseline with `_wdt` (dev) against current without it gives `F ROUTE_002 BREAKING [_wdt] Name no longer resolves to a route.` → should the commands of #4 require (or record in the snapshot) the kernel environment, so that `snapshot` and `check` are compared in the same one?

### Suggestions

- JSON objects with duplicate keys are accepted and the last value wins, evidence `/tmp/chal3/t.php` case 4: two `"a"` routes decode as `duplicate keys accepted silently` → if a hand-merged baseline must be caught, refuse documents whose canonical re-encoding has fewer keys than the input (or document that duplicate keys are not detected).
- Closure or other unsupported controllers give a `CONTROLLER_UNVERIFIABLE` notice on every run, even when nothing changed, evidence `RouteSnapshotComparator::compareControllers` → when #4 renders notices, group repeated ones so they do not drown findings.

### Holds

- A route renamed and kept under its old name as an alias (`x` → alias to new `y`, same path and methods) reports only `ROUTE_001` for `y`, no `ROUTE_002` (`/tmp/chal3/t.php` case 3).
- A self-referencing alias read from JSON (`self` → `self`) is decoded and reported as `BASELINE_ALIAS_UNRESOLVED (cycle)`, never as a finding (`/tmp/chal3/t.php` case 1).
- An empty route name round-trips byte for byte through decode and encode (`/tmp/chal3/t.php` case 1).
- A UTF-8 BOM, trailing garbage and 600 levels of nesting are refused as `not valid JSON` at `$` without a PHP error (`/tmp/chal3/t.php` case 5).
- A version 2 document of another shape is refused at `version`, and route names with quotes or newlines cannot break the one-line error message (validator round 2, `RouteSnapshotJsonDecoderTest::testNamesAreQuotedInLocations`).
- `phpunit` 173 tests OK, PHPStan max clean, php-cs-fixer clean at 686d33c; Symfony 7.4.27 green at 8d4df16 (run.md).
