---
status: pending
---

# Instruction: Snapshot invariants and strict v1 decoder

## Architecture projection

```txt
.
├── src/
│   └── Routing/
│       └── Snapshot/
│           ├── InvalidRouteSnapshotException.php ✅
│           ├── RouteSnapshot.php ✏️
│           └── RouteSnapshotJsonDecoder.php ✅
└── tests/
    └── Unit/
        └── Routing/
            └── Snapshot/
                ├── RouteSnapshotJsonDecoderTest.php ✅
                └── RouteSnapshotTest.php ✅
```

## Test Scope

| Scenario     | Action                  | Observable outcome   | Actor                           |
| ------------ | ----------------------- | -------------------- | ------------------------------- |
| Setup        | Encode snapshots built from real `RouteCollection` instances with the existing encoder | v1 JSON fixtures ready | system |
| Happy path   | Decode encoder output, re-encode it | bytes identical to the input; routes, aliases, precedence equal | system |
| Edge case    | Empty routes and aliases `{}`, numeric route name `0`, non-ASCII names | decoded and re-encoded identically | system |
| Edge case    | Invalid JSON, top level not an object, `format` other than `change-guard.routes`, `version` 2 or `"1"` | `InvalidRouteSnapshotException`, message names the location; `JsonException` kept as previous | system |
| Edge case    | Missing or unknown key at top level, in a route, in `methods`, `controller` or alias | refused, message names the location | system |
| Edge case    | `routes` or `aliases` as JSON list, `not_captured` different from the v1 list | refused | system |
| Edge case    | `methods.allowed` empty, lower-case, unsorted, duplicated, non-string, or present when `restricted` is false | refused | system |
| Edge case    | Controller `known` with an unsafe identifier, unknown status, unknown unsupported kind | refused | system |
| Edge case    | Name both a route and an alias, `target_registered` wrong, precedence missing, duplicating or adding a name | refused (decoder) and `InvalidArgumentException` (constructor) | system |

## Tasks to do

### `1)` Snapshot invariants

> Snapshots can only be built consistent.

1. `RouteSnapshot` constructor: throw `\InvalidArgumentException` when a name is both a route and an alias, when an alias's `targetRegistered` disagrees with the routes, or when `precedence` is not exactly the route names once each.
2. Keep `RouteEntry` and `AliasEntry` as plain records: any string is a path or target Symfony can hold, and `HttpMethods`/`ControllerReference` already enforce theirs.

### `2)` Exception

> One input-error type for issue #4.

1. `InvalidRouteSnapshotException extends \RuntimeException`, built with a location (JSON pointer-like `routes.<name>.methods`) and a reason; never includes field values.

### `3)` Decoder

> Reads only valid v1 baselines.

1. `RouteSnapshotJsonDecoder::decode(string $json): RouteSnapshot` using `json_decode` with objects, `JSON_THROW_ON_ERROR`, bounded depth.
2. Validate exact key sets and types per level; reuse `HttpMethods::fromDeclared` and require the input to equal its normalized form; reuse `ControllerReference::known`/`absent`/`unsupported`.
3. Wrap `JsonException` and constructor `InvalidArgumentException` into `InvalidRouteSnapshotException`.

## Test acceptance criteria

| Task | Acceptance criteria              |
| ---- | -------------------------------- |
| 1 | Inconsistent snapshots cannot be constructed; existing factory tests stay green |
| 2 | Messages name the location, not the value |
| 3 | Encoder output round-trips byte for byte; every listed malformed input is refused |
