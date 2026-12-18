---
objective: "Change Guard strictly decodes a v1 baseline route snapshot and compares it with the current snapshot into a deterministic report of ROUTE_001 to ROUTE_005 findings, notices and documented limits, verified on real snapshots and a real test kernel."
status: implemented
---

# Plan: Compare route snapshots and classify contract changes

Source: GitHub issue #3 of cyrille42500/change-guard, contract in [`spec.md`](./spec.md)

## Phases

| #   | Phase        | File                         | Depends on |
| --- | ------------ | ---------------------------- | ---------- |
| 1   | Snapshot invariants and strict v1 decoder | [`phase-1.md`](./phase-1.md) | none |
| 2   | Comparator, findings and report | [`phase-2.md`](./phase-2.md) | 1 |
| 3   | Service wiring, kernel round trip, coverage metadata and documentation | [`phase-3.md`](./phase-3.md) | 1, 2 |

## External sources

| URL   | What it settled   |
| ----- | ----------------- |
| https://github.com/symfony/routing/blob/8.2/Matcher/UrlMatcher.php | `matchCollection()` treats a HEAD request as GET ("HEAD and GET are equivalent as per RFC"), so a route accepting GET also accepts HEAD |
| https://github.com/symfony/routing/blob/8.2/Matcher/Dumper/CompiledUrlMatcherTrait.php | The compiled matcher accepts a route when its methods contain the request method or its canonical method (HEAD becomes GET) |
| https://github.com/symfony/routing/blob/8.2/RouteCollection.php | `add()` removes an alias of the same name and `addAlias()` removes a route of the same name, so a name is never both a route and an alias; an alias may target another alias |
| https://www.php.net/manual/en/function.json-decode.php | Decoding without `associative` keeps JSON objects as `stdClass`, so `{}` and `[]` stay distinguishable; `JSON_THROW_ON_ERROR` raises `JsonException` |

## Impact

| Category                                           | Verdict and evidence | Handled in         |
| -------------------------------------------------- | -------------------- | ------------------ |
| runtime | PHP 8.6.0 at /opt/php86/bin/php (observed); Composer dependencies are being installed with the git-source workaround from project memory (unverified until it finishes, phase 1 waits for it); Symfony 7.4 is checked by re-resolving with `--with symfony/*:7.4.*` as ci.yml does (phase 3); PHP 8.4 is verified by the CI matrix only. No new dependency: `ext-json` is part of PHP core since 8.0 | 1, 2, 3 |
| regression | low to medium (inferred): `RouteSnapshot` gains constructor validation used by `RouteSnapshotFactory`; `RouteSnapshotFactoryTest`, `RouteSnapshotJsonEncoderTest` and `RouteSnapshotCaptureTest` cover it and must stay green; the factory always produces consistent snapshots because Symfony forbids a name being a route and an alias | 1 |
| architecture | observed in src/: adds `RouteSnapshotJsonDecoder` and `InvalidRouteSnapshotException` next to the encoder, and a new `ChangeGuard\Routing\Comparison\` namespace (comparator, alias resolution, findings, notices, report) independent of the console (issue #4) | 1, 2, 3 |
| documentation | observed in README.md:  status (comparison exists as a service, commands still missing), comparison rules and severities, alias and GET/HEAD semantics, notices, known limits; replace "HEAD is not added to GET routes" context with a pointer to the comparator's GET/HEAD rule; fix the "written as declared" wording to "normalized where applicable" (PR 9 review nit) | 3 |

## Rules

| Rule   | Why it applies |
| ------ | -------------- |
| docs/mvp.md: rule table, alias preserves name compatibility only, unrestricted is not empty, GET/HEAD accounted for or flagged, limits reported explicitly | Defines the comparator's behavior |
| docs/mvp.md: invalid or unsupported snapshot format is an input error | The decoder refuses with a dedicated exception that issue #4 maps to exit code 2 |
| Project memory (PR 9 decision): keep v1 alias shape; resolve chains with a visited set; `target_registered: false` never breaking alone; test multi-hop, dangling, cycle, numeric names | Alias resolution and its tests |
| Project memory: value object constructors validate invariants before the decoder exists; strict baseline validation | Phase 1 |
| Project memory: with strict coverage metadata, functional tests declare the classes they use | Phase 3 |
| CONTRIBUTING: unit and functional tests for changed behavior; `composer check` before a PR; conventional commits; no unnecessary dependencies | Test scope and last task |

## Decisions

| Decision   | Why   |
| ---------- | ----- |
| Effective methods = declared methods plus HEAD when GET is declared; ROUTE_004 compares effective sets; unrestricted to restricted reports "any other method" removed | Mirrors Symfony's default matchers; custom matchers are listed as a limit |
| Every baseline name (route or alias) is resolved on both sides; findings ROUTE_003..005 are emitted once per (baseline target, current target) pair, under the first name in byte order | Alias compatibility without duplicate findings |
| Unverifiable comparisons produce notices (`CONTROLLER_UNVERIFIABLE`, `BASELINE_ALIAS_UNRESOLVED`, `CURRENT_ALIAS_UNRESOLVED`) separate from rule findings | The report never silently claims compatibility, and issue #4 can render them distinctly |
| Snapshot invariants (name not both route and alias, `target_registered` consistent, precedence is exactly the route names) live in the `RouteSnapshot` constructor | One source of truth for the factory and the decoder |
