# Change Guard

Application contract drift detection for Symfony.

Change Guard is an independent open-source developer tool designed to identify potentially breaking changes between versions of a Symfony application. It complements static analysis and functional tests; it does not prove runtime or business compatibility.

## Status

Early development. The bundle boots in a Symfony kernel; it can capture a route snapshot (see [Route snapshot](#route-snapshot)) and compare a baseline snapshot with the current one (see [Route comparison](#route-comparison)) as services. No release exists yet; the snapshot and check commands are not implemented.

## v0.1 scope

- Capture a deterministic JSON snapshot of registered routes.
- Compare the current application with a trusted baseline.
- Report additions, removed route names and HTTP methods, changed paths and controller references.
- Expose stable exit codes suitable for CI.

Planned usage (not implemented yet):

```sh
php bin/console change-guard:snapshot baseline.json
php bin/console change-guard:check baseline.json
```

Target compatibility: PHP 8.4–8.6, Symfony 7.4 LTS and 8.x (8.0 at its floor, 8.1 and 8.2). Development targets PHP 8.6 and Symfony 8.2.

Tested combinations, each verified by a job of the [CI matrix](.github/workflows/ci.yml) (tests and static analysis; the highest jobs also run a blocking `composer audit`, the lowest jobs are compatibility checks only):

| PHP | Symfony | Dependencies |
| --- | --- | --- |
| 8.4 | 7.4.* | lowest |
| 8.4 | 7.4.* | highest (also coding standard) |
| 8.4 | 8.0.* | lowest |
| 8.4 | 8.2.* | highest |
| 8.5 | 7.4.* | highest |
| 8.5 | 8.2.* | highest |
| 8.6 | 7.4.* | highest |
| 8.6 | 8.1.* | highest |
| 8.6 | 8.2.* | highest |

A separate `Coverage (PHP 8.6 / Symfony 8.2)` job runs the tests with pcov on the highest dependencies of the Symfony 8.2 line, after a blocking `composer audit`, and adds the coverage summary to the job summary. A test that runs source code not listed in its `CoversClass` or `UsesClass` attributes fails that job; `composer test:coverage` runs the same locally with pcov or Xdebug.

Other combinations allowed by `composer.json` are not verified.

Known compatibility limits:

- Symfony 8.0 is tested only at its dependency floor (8.0.0): the line is no longer maintained, so no highest job covers its later releases.
- The lowest jobs check compatibility only: their dependency sets may contain releases with known security advisories, which they report without failing. Security is checked by the blocking `composer audit` of the highest jobs.
- PHPUnit `^13.5` (PHP 8.4.1 and newer) runs on every runtime; no per-runtime PHPUnit version is needed.

The initial version does not analyze security policies, route matching equivalence, OpenAPI schemas, Messenger contracts or runtime behavior. It performs local analysis without a network service or AI dependency.

## Route snapshot

The bundle registers private services in the `ChangeGuard\Routing\Snapshot` namespace: `RouteSnapshotCollector::collect()` reads the routes registered in the application's `router` service, and `RouteSnapshotJsonEncoder::encode()` turns the result into JSON. There is no public entry point yet: the console commands will use these services.

Example for one route with an alias:

```json
{
    "format": "change-guard.routes",
    "version": 1,
    "not_captured": [
        "condition",
        "defaults",
        "host",
        "options",
        "requirements",
        "schemes"
    ],
    "routes": {
        "product_show": {
            "path": "/products/{id}",
            "methods": {
                "restricted": true,
                "allowed": [
                    "GET"
                ]
            },
            "controller": {
                "status": "known",
                "identifier": "App\\Controller\\ProductController::show"
            }
        }
    },
    "aliases": {
        "product_view": {
            "target": "product_show",
            "target_registered": true
        }
    },
    "precedence": [
        "product_show"
    ]
}
```

Format (`change-guard.routes`, version `1`):

- `routes` is keyed by route name, sorted byte-wise. Each route records only its path, HTTP methods and controller.
- `methods` is `{"restricted": false}` for a route that accepts any method; otherwise `allowed` lists the declared methods upper-cased, deduplicated and sorted. HEAD is not added to GET routes; the comparator accounts for it (see [GET and HEAD](#get-and-head)).
- `controller` is `known` with a normalized identifier (`Class::method`, `Class`, `service.id::method` or `service.id`, without a leading backslash), `absent` when the route has no `_controller`, or `unsupported` with only the value's kind (`closure`, `object`, `array`, `scalar` or `string` for a malformed string), never the value itself.
- `aliases` is keyed by alias name, sorted byte-wise, with the target name and whether a route with that name is registered. Aliases are recorded as declared: an alias to another alias has `target_registered: false`, and the comparator resolves chains (see [Aliases](#aliases)).
- `precedence` lists route names in matching order (registration order adjusted by route priority).
- `not_captured` lists the route fields the snapshot never records: route defaults other than the controller, requirements, options, host, schemes and condition are never read, so they are not exported.

The output is UTF-8 JSON with unescaped slashes and a trailing newline; the same routes give the same bytes.

**Confidentiality.** The allowlist limits which fields are exported; it is not a secret scanner. Every captured field (route and alias names, paths, alias targets and controller identifiers) is normalized where applicable (methods upper-cased, controller identifiers without a leading backslash) but otherwise recorded as declared, and may contain internal or sensitive information, such as admin or debug endpoints, internal identifiers, or a literal value shaped like a class or service identifier. Treat snapshots as internal documents and review them before sharing or committing them.

## Route comparison

`RouteSnapshotJsonDecoder::decode()` reads a baseline snapshot and `RouteSnapshotComparator::compare()` compares it with the current snapshot. Both are private services in the bundle; the check command will use them. The result is a `RouteComparisonReport` (namespace `ChangeGuard\Routing\Comparison`) with findings, notices and the limits of the comparison.

**Strict baseline.** The decoder accepts only format `change-guard.routes` version `1` (an integer) with exactly the shape the encoder writes. A member name repeated in the same object (compared after JSON unescaping, so `"a"` and `"\u0061"` are the same name), a missing or unexpected field, a wrong type, a JSON list where an object is expected, a `not_captured` list other than version 1's, a method list that is empty, not upper-cased, unsorted or duplicated, a controller status other than the exact strings `known`, `absent` and `unsupported`, an unknown unsupported kind, an unsafe controller identifier, a name recorded as both a route and an alias, a `target_registered` that disagrees with the routes, or a precedence list that is not exactly the route names is refused with an `InvalidRouteSnapshotException`. Its message names the offending location and the reason, never the value. Route and alias names, and unexpected keys, appear in the location as JSON strings (such as `routes."product_show".methods.allowed`), so quotes and control characters cannot distort the message. A duplicate member is reported first, at the first repeated name in document order; another format or version is then reported at `format` or `version` before the rest of the shape is checked. No comparison runs on a refused baseline.

| Rule | Severity | Reported when |
| --- | --- | --- |
| `ROUTE_001` | INFO | A route name that is neither a route nor an alias in the baseline appears as a route. |
| `ROUTE_002` | BREAKING | A baseline name, route or alias, that resolved to a route no longer resolves to any route. |
| `ROUTE_003` | WARNING | The path a name resolves to changed. |
| `ROUTE_004` | BREAKING | An HTTP method accepted in the baseline is no longer accepted, one finding per method; a route that accepted any method and becomes restricted gives one finding. |
| `ROUTE_005` | WARNING | A known controller identifier changed to another identifier or disappeared. |

Added aliases, added methods, a route that becomes unrestricted and a controller that becomes known give no finding. Findings and notices are sorted by name (byte order), then rule or code, then detail, so the same two snapshots always give the same report whatever the order of their entries. Numeric names such as `0` compare as names.

### Aliases

A name resolves by following alias targets until a route is reached; a missing target or a cycle makes it unresolvable. `target_registered: false` alone never gives a finding. A name that still resolves keeps name compatibility, even when it moved from route to alias or its alias now points to another route: the baseline and current target routes are then compared for `ROUTE_003` to `ROUTE_005`. Each pair of target routes is compared once: under the route's own name when it is still the same route, otherwise under a name that was a route in the baseline, otherwise under the first alias name in byte order.

### GET and HEAD

Methods follow the semantics of Symfony's default URL matchers: a route that accepts GET also accepts HEAD. Dropping HEAD while GET stays is not a removal; dropping GET while HEAD stays removes GET. An unrestricted route accepts every method; method order and case never matter.

### Notices

Changes the comparator cannot verify are reported as notices, never treated as compatible:

| Code | Reported when |
| --- | --- |
| `BASELINE_ALIAS_UNRESOLVED` | A baseline alias does not resolve in the baseline itself; it is not compared. |
| `CURRENT_ALIAS_UNRESOLVED` | An alias in the current snapshot does not resolve (missing target or cycle), once per alias, whether or not the baseline knew the name. A baseline name that resolved also gets its `ROUTE_002`; an alias that is new or already unresolved in the baseline gets no finding. |
| `CONTROLLER_UNVERIFIABLE` | A controller is recorded as `unsupported` on either side. |

### Known limits

Listed by `RouteComparisonReport::limitations()`: route precedence and shadowing, host, schemes, requirements, condition, defaults and options are not compared; GET/HEAD handling assumes Symfony's default matchers, so a custom matcher may differ; findings describe changes between recorded route contracts, not runtime or matching equivalence.

See the [v0.1 specification](docs/mvp.md) and [contribution guide](CONTRIBUTING.md).

Change Guard is not affiliated with or endorsed by Symfony.
