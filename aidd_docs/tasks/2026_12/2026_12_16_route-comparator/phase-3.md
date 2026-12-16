---
status: pending
---

# Instruction: Service wiring, kernel round trip, coverage metadata and documentation

## Architecture projection

```txt
.
├── README.md ✏️
├── config/
│   └── services.php ✏️
└── tests/
    └── Functional/
        ├── BundleBootTest.php ✏️
        ├── RouteSnapshotCaptureTest.php ✏️
        └── RouteSnapshotComparisonTest.php ✅
```

## Test Scope

| Scenario     | Action                  | Observable outcome   | Actor                           |
| ------------ | ----------------------- | -------------------- | ------------------------------- |
| Setup        | Boot `TestKernel` in a private temp dir | kernel booted | system |
| Happy path   | Capture, encode, decode, compare against a fresh capture | empty findings and notices | system |
| Edge case    | Compare a decoded baseline with an extra route and a removed method against the kernel capture | ROUTE_001 and ROUTE_004 reported | system |
| Teardown     | Shut down kernels, remove temp dirs, restore exception handlers | no temp dir left, handlers restored | system |

## Tasks to do

### `1)` Services

> Make decoder and comparator available to issue #4.

1. `config/services.php`: register `RouteSnapshotJsonDecoder` and `RouteSnapshotComparator` as private services.

### `2)` Functional round trip

> Prove the pipeline on a real kernel.

1. `RouteSnapshotComparisonTest` with the same isolation as `RouteSnapshotCaptureTest`.
2. Add `UsesClass` metadata to `RouteSnapshotCaptureTest`, `BundleBootTest` (which boots the bundle and loads its services) and the new test for every class they execute without covering, so coverage runs with strict metadata report no risky test.

### `3)` Documentation

> Keep claims accurate.

1. README: status, comparison rules table, alias and GET/HEAD semantics, notices, limits; "normalized where applicable" wording.

### `4)` Contributor check

> Required before the PR.

1. `composer check` on PHP 8.6 / Symfony 8.2.
2. Back up `composer.lock`, re-resolve with every Symfony component pinned to `7.4.*` as ci.yml does, run `composer phpstan` and `composer test`, then restore the lock and vendor.

## Test acceptance criteria

| Task | Acceptance criteria              |
| ---- | -------------------------------- |
| 1 | Container compiles with the new services |
| 2 | Round trip yields no findings; seeded changes are reported; no risky test with coverage enabled |
| 3 | README matches the behavior and limits |
| 4 | `composer check` exits 0 on both Symfony lines |
