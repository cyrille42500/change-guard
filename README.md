# Change Guard

Application contract drift detection for Symfony.

Change Guard is an independent open-source developer tool designed to identify potentially breaking changes between versions of a Symfony application. It complements static analysis and functional tests; it does not prove runtime or business compatibility.

## Status

Early development. No installable release or implemented commands yet.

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

Target compatibility: PHP 8.4–8.6, Symfony 7.4 LTS and 8.2; support for intermediate Symfony 8.x versions will be verified separately. Development targets PHP 8.6 and Symfony 8.2.

The initial version does not analyze security policies, route matching equivalence, OpenAPI schemas, Messenger contracts or runtime behavior. It performs local analysis without a network service or AI dependency.

See the [v0.1 specification](docs/mvp.md) and [contribution guide](CONTRIBUTING.md).

Change Guard is not affiliated with or endorsed by Symfony.
