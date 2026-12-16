# v0.1 — Route Contract Guard

## Objective

Detect selected changes in registered Symfony routing metadata between a baseline and the current application, locally and in CI. The snapshot is a description of selected contracts, not a proof of runtime equivalence.

## Scope

Two Symfony Console commands: `change-guard:snapshot <file>` and `change-guard:check <file>`.

Snapshot: versioned JSON; stable ordering of route names and method sets; preserve route precedence separately if captured. Collect only an explicit allowlist of metadata: name, path, methods, alias target and a safe normalized controller identifier when available. Do not export arbitrary defaults, environment variables, credentials or service configuration. Document that route paths themselves may contain internal information; treat snapshots accordingly.

Rules:

| ID | Change | Default severity |
| --- | --- | --- |
| ROUTE_001 | Added route | INFO |
| ROUTE_002 | Removed route name without a resolvable alias | BREAKING |
| ROUTE_003 | Changed path | WARNING |
| ROUTE_004 | Removed previously allowed HTTP method | BREAKING |
| ROUTE_005 | Changed known controller identifier | WARNING |

A breaking finding indicates loss of a selected recorded contract, not a demonstrated production failure. Alias resolution preserves name compatibility only; compare the target's captured contract separately. Treat an unrestricted method set as unrestricted, not empty access. Account for Symfony GET/HEAD matching semantics, or explicitly flag unsupported ambiguous cases without reporting them as verified compatible. Report unsupported fields and limitations explicitly; do not silently claim full compatibility.

Check exit codes: 0 = no detected breaking findings (warnings may exist), 1 = at least one breaking finding, 2 = operational or input error (including invalid/unsupported snapshot format). Snapshot failures must be non-zero. Reports must be deterministic and readable. CI must use a trusted baseline, not a baseline that can be silently replaced by the change being checked.

## Non-goals

No security analysis, OpenAPI diff engine, Messenger, Doctrine, database, UI, AI service, Packagist release or automatic remediation. Host, scheme, requirements, route ordering/shadowing, dynamic/custom routing and controller behavior are outside full semantic verification; document these limitations.

## Compatibility

Develop on PHP 8.6 / Symfony 8.2. Runtime target PHP ^8.4 and Symfony ^7.4 || ^8.0, with Symfony 7.4 and 8.2 as initial tested branches. Use only APIs/syntax available at the minimum supported versions. Verify Composer resolution and choose compatible development tools rather than requiring the newest PHPUnit on every runtime. CI should test supported PHP/Symfony combinations at the low and high ends; do not advertise combinations that have not been verified.

## Definition of done

Both commands work against a real Symfony test kernel; all five rule types have positive and negative tests; alias, unrestricted methods, GET/HEAD, deterministic output and malformed snapshots are tested or explicitly handled as unsupported with appropriate diagnostics; no arbitrary route defaults are serialized; CI passes; README includes a reproducible example and known limits.
