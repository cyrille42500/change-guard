---
status: pending
---

# Instruction: Snapshot model, capture from a RouteCollection and JSON encoding

## Architecture projection

```txt
.
├── composer.json ✏️
├── src/
│   └── Routing/
│       └── Snapshot/
│           ├── AliasEntry.php ✅
│           ├── ControllerReference.php ✅
│           ├── HttpMethods.php ✅
│           ├── RouteEntry.php ✅
│           ├── RouteSnapshot.php ✅
│           ├── RouteSnapshotFactory.php ✅
│           └── RouteSnapshotJsonEncoder.php ✅
└── tests/
    └── Unit/
        └── Routing/
            └── Snapshot/
                ├── ControllerReferenceTest.php ✅
                ├── HttpMethodsTest.php ✅
                ├── RouteSnapshotFactoryTest.php ✅
                └── RouteSnapshotJsonEncoderTest.php ✅
```

## Test Scope

| Scenario     | Action                  | Observable outcome   | Actor                           |
| ------------ | ----------------------- | -------------------- | ------------------------------- |
| Setup        | Build real `RouteCollection` instances with routes and aliases | collections ready, no kernel needed | system |
| Happy path   | Capture and encode a collection with routes, methods, controllers and an alias | JSON has `format` `change-guard.routes`, `version` 1, `not_captured`, routes sorted by name, methods upper-cased and sorted, controller `known`, alias with registered target, `precedence` in registration order | system |
| Edge case    | Same routes registered in reverse order | `routes` and `aliases` bytes identical; only `precedence` differs | system |
| Edge case    | Route with methods `post`, `GET`, `get` | `allowed` is `["GET","POST"]` | system |
| Edge case    | Route without methods | `{"restricted": false}` | system |
| Edge case    | Defaults, requirements, options, host, schemes, condition holding secret-looking values | none of those values appears in the JSON | system |
| Edge case    | Controller as closure, object, invokable object, non-string scalar, array with object, malformed string, missing `_controller` | `unsupported` with kind `closure`, `object`, `scalar`, `array`, `string`, or `absent`; the value never appears | system |
| Edge case    | Controller `\App\Ctrl::run`, `App\Ctrl`, `app.service::run`, `['App\Ctrl', 'run']` | `known` with `App\Ctrl::run`, `App\Ctrl`, `app.service::run`, `App\Ctrl::run` | system |
| Edge case    | Two routes where the later one has a higher priority | `precedence` lists the higher-priority route first | system |
| Edge case    | Alias to a missing route | `target_registered: false` | system |
| Edge case    | Empty collection | `routes` and `aliases` are `{}`, `precedence` is `[]` | system |
| Edge case    | Route name `0` or non-ASCII name and path | encoded as object key / unescaped UTF-8 without failure | system |

## Tasks to do

### `1)` Runtime requirement

> Declare the routing component the snapshot reads.

1. `composer.json`: require `symfony/routing: ^7.4 || ^8.0` (sorted).

### `2)` Value objects

> Immutable, explicit representations of captured metadata.

1. `HttpMethods`: unrestricted or restricted with a normalized list (upper-case, unique, sorted with `strcmp`); named constructor `fromDeclared(list<string>)`.
2. `ControllerReference`: `known(identifier)`, `absent()`, `unsupported(kind)`; `fromRouteValue(mixed)` normalizes a string or two-string array matching `^[A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*([\\.][A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*)*(::[A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*)?$` after stripping one leading `\`; kinds `closure`, `object`, `array`, `scalar`, `string`.
3. `RouteEntry` (path, methods, controller), `AliasEntry` (target, targetRegistered), `RouteSnapshot` (routes and aliases keyed by name and sorted, precedence list).

### `3)` Capture

> Build a snapshot from a real `RouteCollection` reading only allowlisted fields.

1. `RouteSnapshotFactory::fromRouteCollection(RouteCollection)`: name cast to string (PHP turns `'0'` keys into integers), `getPath()`, `getMethods()`, `getDefault('_controller')` only; aliases via `getAliases()` and `Alias::getId()`; precedence from `all()` order (registration order adjusted by priority).

### `4)` Encoding

> Produce byte-stable JSON.

1. `RouteSnapshotJsonEncoder::encode(RouteSnapshot): string` with constants `FORMAT = 'change-guard.routes'`, `VERSION = 1`, `NOT_CAPTURED` (sorted list); maps as objects even when empty; flags pretty print, unescaped slashes and unicode, throw on error; trailing newline.

### `5)` Unit tests

> Prove the spec's Done-when on real collections.

1. Tests listed in the projection covering every Test Scope row.

## Test acceptance criteria

| Task | Acceptance criteria              |
| ---- | -------------------------------- |
| 1 | `composer validate --strict` passes and `symfony/routing` resolves |
| 2 | Method and controller normalization tests pass for every listed input |
| 3 | Factory reads only name, path, methods, `_controller` and aliases; precedence follows `all()` order, priority included |
| 4 | Same routes in any order give identical `routes`/`aliases` bytes; empty maps are `{}`; no default, requirement, option, host, scheme or condition value appears |
| 5 | `composer test` and `composer phpstan` pass |
