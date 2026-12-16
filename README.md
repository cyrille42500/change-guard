# Change Guard

Application contract drift detection for Symfony.

Change Guard is an independent open-source developer tool designed to identify potentially breaking changes between versions of a Symfony application. It complements static analysis and functional tests; it does not prove runtime or business compatibility.

## Status

Early development. The bundle package boots in a Symfony kernel; no release or route commands are implemented yet.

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

See the [v0.1 specification](docs/mvp.md) and [contribution guide](CONTRIBUTING.md).

Change Guard is not affiliated with or endorsed by Symfony.
