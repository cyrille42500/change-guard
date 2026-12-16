# Change Guard

Application contract drift detection for Symfony.

Change Guard is an independent open-source developer tool designed to identify potentially breaking changes between versions of a Symfony application. It complements static analysis and functional tests; it does not prove runtime or business compatibility.

## Status

Early development. The bundle boots in a Symfony kernel and can capture a route snapshot as a service (see [Route snapshot](#route-snapshot)). No release exists yet; the snapshot and check commands are not implemented, and snapshots cannot be compared yet.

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
- `methods` is `{"restricted": false}` for a route that accepts any method; otherwise `allowed` lists the declared methods upper-cased, deduplicated and sorted. HEAD is not added to GET routes.
- `controller` is `known` with a normalized identifier (`Class::method`, `Class`, `service.id::method` or `service.id`, without a leading backslash), `absent` when the route has no `_controller`, or `unsupported` with only the value's kind (`closure`, `object`, `array`, `scalar` or `string` for a malformed string), never the value itself.
- `aliases` is keyed by alias name, sorted byte-wise, with the target name and whether a route with that name is registered. Alias chains are not resolved.
- `precedence` lists route names in matching order (registration order adjusted by route priority).
- `not_captured` lists the route fields the snapshot never records: route defaults other than the controller, requirements, options, host, schemes and condition are never read, so they are not exported.

The output is UTF-8 JSON with unescaped slashes and a trailing newline; the same routes give the same bytes.

**Confidentiality.** The allowlist limits which fields are exported; it is not a secret scanner. Every captured field (route and alias names, paths, alias targets and controller identifiers) is written as declared and may contain internal or sensitive information, such as admin or debug endpoints, internal identifiers, or a literal value shaped like a class or service identifier. Treat snapshots as internal documents and review them before sharing or committing them.

See the [v0.1 specification](docs/mvp.md) and [contribution guide](CONTRIBUTING.md).

Change Guard is not affiliated with or endorsed by Symfony.
