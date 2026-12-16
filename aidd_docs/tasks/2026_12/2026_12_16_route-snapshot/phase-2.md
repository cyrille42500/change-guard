---
status: pending
---

# Instruction: Router wiring, kernel fixture and documentation

## Architecture projection

```txt
.
├── README.md ✏️
├── config/
│   └── services.php ✏️
├── src/
│   └── Routing/
│       └── Snapshot/
│           └── RouteSnapshotCollector.php ✅
└── tests/
    ├── Fixtures/
    │   ├── FixtureController.php ✅
    │   └── TestKernel.php ✏️
    └── Functional/
        └── RouteSnapshotCaptureTest.php ✅
```

## Test Scope

| Scenario     | Action                  | Observable outcome   | Actor                           |
| ------------ | ----------------------- | -------------------- | ------------------------------- |
| Setup        | Boot `TestKernel` with fixture routes (controller methods, invokable, unrestricted, multi-method, secret-looking defaults/requirements, an alias) | kernel boots in its private temp dir | system |
| Happy path   | Fetch the collector through a test-only public alias, collect, encode | JSON lists the fixture routes and alias with the expected methods and controllers | system |
| Edge case    | Encode twice and from two separate kernels | byte-identical output | system |
| Edge case    | Search the output for the fixture's secret-looking default and requirement values | not found | system |
| Edge case    | Existing `BundleBootTest` | still green | system |
| Teardown     | Shut down kernels, remove their temp dirs, restore exception handlers | no file left; handlers restored | system |

## Tasks to do

### `1)` Collector service

> Read the application's registered routes from the router.

1. `RouteSnapshotCollector(RouterInterface $router)`: `collect(): RouteSnapshot` delegates to `RouteSnapshotFactory` with `$router->getRouteCollection()`.
2. `config/services.php`: register `RouteSnapshotFactory`, `RouteSnapshotJsonEncoder` and `RouteSnapshotCollector` (router argument `service('router')`), private.

### `2)` Kernel fixture and functional test

> Prove capture on a real Symfony router.

1. `tests/Fixtures/FixtureController.php`: invokable class with an action method.
2. `tests/Fixtures/TestKernel.php`: `configureRoutes()` declaring the fixture routes and alias; a test-only public alias to the collector and encoder in `configureContainer()`.
3. `tests/Functional/RouteSnapshotCaptureTest.php`: same isolation as `BundleBootTest` (kernel cleanup, exception-handler restore).

### `3)` Documentation

> Keep public claims accurate.

1. `README.md`: status (capture available as a service, commands pending), snapshot format with an example, captured allowlist, `not_captured` fields, unsupported controller kinds, confidentiality of paths.

### `4)` Contributor check

> Run the project's required check.

1. `composer check` passes on PHP 8.6 (`/opt/php86/bin/php`) with Symfony 8.2, and tests and PHPStan pass on PHP 8.6 with Symfony 7.4 pinned as CI does (`composer.lock` is gitignored, restore the 8.2 install afterwards); PHP 8.4 is left to CI.

## Test acceptance criteria

| Task | Acceptance criteria              |
| ---- | -------------------------------- |
| 1 | The container builds with the services; the collector returns the router's routes |
| 2 | Functional test is green, output byte-identical across kernels, no secret fixture value in output |
| 3 | README describes the shipped format and limits only |
| 4 | `composer check` exits 0 |
