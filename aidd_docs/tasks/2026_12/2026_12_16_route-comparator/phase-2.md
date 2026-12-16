---
status: pending
---

# Instruction: Comparator, findings and report

## Architecture projection

```txt
.
├── src/
│   └── Routing/
│       └── Comparison/
│           ├── AliasResolver.php ✅
│           ├── Finding.php ✅
│           ├── Notice.php ✅
│           ├── RouteComparisonReport.php ✅
│           ├── RouteSnapshotComparator.php ✅
│           └── Severity.php ✅
└── tests/
    └── Unit/
        └── Routing/
            └── Comparison/
                ├── AliasResolverTest.php ✅
                └── RouteSnapshotComparatorTest.php ✅
```

## Test Scope

| Scenario     | Action                  | Observable outcome   | Actor                           |
| ------------ | ----------------------- | -------------------- | ------------------------------- |
| Setup        | Build snapshots with `RouteSnapshotFactory` from real `RouteCollection` instances | baseline and current ready | system |
| Happy path   | Compare identical snapshots | no findings, no notices, limits listed, `hasBreaking()` false | system |
| Edge case    | Added route; removed route with no alias; removed route replaced by alias to an existing route | ROUTE_001 INFO; ROUTE_002 BREAKING; no ROUTE_002 and target differences under that name | system |
| Edge case    | Path changed; known controller changed or became absent; controller became unsupported | ROUTE_003; ROUTE_005; notice `CONTROLLER_UNVERIFIABLE` | system |
| Edge case    | POST removed; method added; unrestricted to GET; restricted to unrestricted; GET,HEAD to GET; GET to HEAD | ROUTE_004; nothing; ROUTE_004; nothing; nothing; ROUTE_004 for GET | system |
| Edge case    | Multi-hop alias chain kept; chain target changed; dangling and cyclic current chain; alias dangling in baseline | compatible with target compare; compare under alias name once; ROUTE_002 plus notice; notice only | system |
| Edge case    | Numeric route names `0`, `10`; same snapshots built in different orders | correct findings; identical reports | system |

## Tasks to do

### `1)` Report model

> Console-independent, deterministic result.

1. `Severity` enum (`INFO`, `WARNING`, `BREAKING`).
2. `Finding` (rule id, severity, name, message, before/after details as strings), `Notice` (code, name, message).
3. `RouteComparisonReport`: sorted findings and notices, `limitations()` list, `hasBreaking()`.

### `2)` Alias resolution

> Resolve names to terminal routes.

1. `AliasResolver::resolve(RouteSnapshot, string $name)`: route name returns itself; aliases followed with a visited set; returns the terminal route name, or a reason (`missing target`, `cycle`).

### `3)` Comparator

> Classify each change per the spec.

1. `RouteSnapshotComparator::compare(RouteSnapshot $baseline, RouteSnapshot $current): RouteComparisonReport`.
2. ROUTE_001 for current routes whose name is absent from the baseline names.
3. For each baseline name in byte order: unresolvable in baseline → notice; unresolvable in current → ROUTE_002 (+ notice when the current alias exists but dangles/cycles); else compare terminal pair once (ROUTE_003, ROUTE_004 on effective methods, ROUTE_005, controller notice).

## Test acceptance criteria

| Task | Acceptance criteria              |
| ---- | -------------------------------- |
| 1 | Reports are ordered by name, rule and detail regardless of input order |
| 2 | Multi-hop, dangling, cycle and self-route cases resolve as specified |
| 3 | Each rule has positive and negative tests; GET/HEAD and unrestricted cases behave as specified |
