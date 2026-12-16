---
objective: "Change Guard captures the routes registered in a Symfony application into a deterministic, versioned JSON snapshot that holds only allowlisted metadata, verified on a real RouteCollection and a real test kernel."
status: implemented
---

# Plan: Capture and serialize deterministic route snapshots

Source: GitHub issue #2 of cyrille42500/change-guard, contract in [`spec.md`](./spec.md)

## Phases

| #   | Phase        | File                         | Depends on |
| --- | ------------ | ---------------------------- | ---------- |
| 1   | Snapshot model, capture from a RouteCollection and JSON encoding | [`phase-1.md`](./phase-1.md) | none |
| 2   | Router wiring, kernel fixture and documentation | [`phase-2.md`](./phase-2.md) | 1 |

## External sources

| URL   | What it settled   |
| ----- | ----------------- |
| https://symfony.com/doc/current/routing.html#route-aliasing | Route aliases exist since Symfony 5.4 and are read with `RouteCollection::getAliases()` (`Alias::getId()` gives the target), so they are available on 7.4 and 8.2 |
| https://symfony.com/doc/current/routing.html#matching-http-methods | Routes without `methods` match any method; Symfony matches HEAD on GET routes, a rule left to the comparator (issue #3) |
| https://www.php.net/manual/en/json.constants.php | `JSON_THROW_ON_ERROR`, `JSON_UNESCAPED_SLASHES`, `JSON_UNESCAPED_UNICODE`, `JSON_PRETTY_PRINT` are available on PHP 8.4 |

## Impact

| Category                                           | Verdict and evidence | Handled in         |
| -------------------------------------------------- | -------------------- | ------------------ |
| runtime | PHP 8.6.0 runs locally from conda-forge at /opt/php86/bin/php (observed, `composer check` green on main); no PHP 8.4 locally, so PHP 8.4 is verified by the CI matrix only. `symfony/routing` becomes a direct runtime requirement (`^7.4 \|\| ^8.0`); it is already installed transitively by `symfony/framework-bundle` (observed in vendor/). The `router` service comes from FrameworkBundle | 1, 2 |
| regression | low (inferred, not measured): only `config/services.php` and `tests/Fixtures/TestKernel.php` change; `tests/Functional/BundleBootTest.php` covers boot and must stay green | 2 |
| architecture | introduces `ChangeGuard\Routing\Snapshot\`: immutable value objects, a factory from `RouteCollection`, a router-backed collector service and a JSON encoder, independent of the console (issue #4) and the comparator (issue #3) | 1, 2 |
| documentation | README "Status" says no route commands exist: add that snapshot capture exists as a service, document the snapshot format, its allowlist, `not_captured` fields and that paths may reveal internal information | 2 |

## Rules

| Rule   | Why it applies |
| ------ | -------------- |
| docs/mvp.md: explicit allowlist, never export defaults, env vars, credentials or service configuration | Defines what the encoder may write |
| docs/mvp.md: use only APIs available at the minimum supported versions | Code must run on PHP 8.4 / Symfony 7.4 |
| CONTRIBUTING: unit and functional tests for changed behavior; `composer check` before a PR | Test scope and last task |
| CONTRIBUTING: no unnecessary dependencies; conventional commits | Only `symfony/routing` is added, and it is already in the tree |
| Project memory: tests isolated (private temp dirs, restored handlers) | Kernel fixture reuses `TestKernel` and its cleanup |

## Decisions

| Decision   | Why   |
| ---------- | ----- |
| JSON shape: top-level `format`, `version`, `not_captured`, `routes` (object keyed by name), `aliases` (object keyed by name), `precedence` (list); maps are always JSON objects, even when empty | Keyed maps give stable lookups for the comparator; empty maps stay objects so the type never changes |
| `methods` is `{"restricted": false}` or `{"restricted": true, "allowed": [...]}`; `controller` is `{"status": "known", "identifier": ...}`, `{"status": "absent"}` or `{"status": "unsupported", "kind": ...}` | Unrestricted and unknown values are explicit and never confused with empty ones |
| Methods are recorded as declared (normalized), without adding HEAD | GET/HEAD semantics belong to the comparator; the snapshot stays a faithful record |
