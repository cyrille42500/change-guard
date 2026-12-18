---
status: pending
---

# Instruction: Commands, wiring, kernel tests, documentation and contributor checks

## Architecture projection

```txt
.
├── README.md ✏️
├── config/
│   └── services.php ✏️
├── src/
│   ├── ChangeGuardBundle.php ✏️
│   └── Command/
│       ├── CheckCommand.php ✅
│       └── SnapshotCommand.php ✅
└── tests/
    ├── Fixtures/
    │   ├── KernelLifecycle.php ✅
    │   ├── RouterlessTestKernel.php ✅
    │   └── TestKernel.php ✏️
    ├── Functional/
    │   ├── BundleBootTest.php ✏️
    │   ├── CheckCommandTest.php ✅
    │   ├── RouteSnapshotCaptureTest.php ✏️
    │   ├── RouteSnapshotComparisonTest.php ✏️
    │   └── SnapshotCommandTest.php ✅
    └── Unit/
        └── Command/
            └── SnapshotCommandTest.php ✅
```

## Test Scope

| Scenario     | Action                  | Observable outcome   | Actor                           |
| ------------ | ----------------------- | -------------------- | ------------------------------- |
| Setup        | Boot `TestKernel` (env `test`) in its private temp dir; find commands through FrameworkBundle's console `Application` | both commands registered | cli |
| Happy path   | `change-guard:snapshot <tmp>/baseline.json` | exit 0, file decodes and equals the encoder's bytes | cli |
| Happy path   | `change-guard:check` on that file | exit 0, "no finding" report, limitations, summary | cli |
| Edge case    | Check a baseline with an extra route removed from the app or a lost method | exit 1, BREAKING ROUTE_002/ROUTE_004 line with name | cli |
| Edge case    | Check a baseline with a changed path or without a current route | exit 0, WARNING ROUTE_003 or INFO ROUTE_001 | cli |
| Edge case    | Check a missing file, a directory, an empty file, invalid JSON, version 2, an unexpected field, a file over the cap, an `http://` path | exit 2, stderr error naming the problem (location for refused snapshots), no finding, no baseline value in the output | cli |
| Edge case    | Snapshot into a missing dir, onto a directory, onto an existing file in a failing case | exit 2, error on stderr, no partial or temp file, existing file unchanged | cli |
| Edge case    | Snapshot with a router whose routes cannot be encoded (invalid UTF-8 path) or whose collection throws | exit 2, error, no file | cli |
| Edge case    | Check output with a route name containing `<error>` and a newline | escaped on one line | cli |
| Edge case    | Kernel with FrameworkBundle routing disabled | container build fails with a message naming the `router` requirement | system |
| Teardown     | Shut down kernels, remove temp dirs, restore exception handlers via the shared trait | no temp dir left | system |

## Tasks to do

### `1)` Commands

> Expose snapshot and check.

1. `SnapshotCommand` (`change-guard:snapshot`, argument `file`): collect, encode, write atomically; print the written path and route/alias counts; on any exception exit 2 with an error on stderr.
2. `CheckCommand` (`change-guard:check`, argument `file`): read, decode, collect, compare, render; exit 1 when `hasBreaking()`, else 0; read, decode or collect failure exits 2 with the error on stderr before any report; print the kernel environment in the header.
3. Exit codes as named constants; all printed paths and messages through `ConsoleText`.

### `2)` Wiring

> Commands available in any app using the bundle.

1. `config/services.php`: register both commands (autoconfigured console commands), plus `AtomicFileWriter`, `BaselineFileReader`, `RouteComparisonRenderer`.
2. `ChangeGuardBundle::build()`: add a compiler pass that fails container compilation with a clear message when no `router` service or alias exists.

### `3)` Tests

> Real kernel and failure paths.

1. Extract the kernel boot, teardown and exception handler restore into `tests/Fixtures/KernelLifecycle` and use it in the existing functional tests.
2. Add a fixture kernel without routing (no MicroKernelTrait route loading, FrameworkBundle router disabled) for the guard test; keep `TestKernel`'s routes, adding only what the command tests need.
3. Functional `SnapshotCommandTest` and `CheckCommandTest` through the kernel's console application with `CommandTester` (stderr captured separately); unit `SnapshotCommandTest` for encoding and collection failures: a test-only `RouterInterface` implementation passed to the real `RouteSnapshotCollector` and `RouteSnapshotFactory`, returning a collection whose path is invalid UTF-8, or throwing; the error must not echo the path.
4. `CoversClass`/`UsesClass` on every new or changed test.

### `4)` Documentation

> Accurate public claims.

1. README: status, usage with a reproducible example and sample output, exit codes, size cap, same explicit `APP_ENV` for snapshot and check, trusted baseline in CI (taken from the target branch, never from the change under review), `router` requirement, methods normalized but not validated as HTTP tokens, output contains names and paths.

### `5)` Contributor check

> Required before the PR.

1. `composer check` on PHP 8.6 / Symfony 8.2.
2. Re-resolve with every Symfony component pinned to `7.4.*` as ci.yml does, run `composer phpstan` and `composer test`, then restore the lock and vendor.

## Test acceptance criteria

| Task | Acceptance criteria              |
| ---- | -------------------------------- |
| 1 | Exit 0/1/2 as specified for every scenario; errors on stderr; no report on exit 2 |
| 2 | Commands listed by the kernel's console; missing router gives the guard message |
| 3 | All scenarios green; existing tests still green; no temp dir left |
| 4 | README matches the behavior and limits |
| 5 | `composer check` exits 0 on both Symfony lines |
