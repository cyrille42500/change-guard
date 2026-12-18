# Contributing to Change Guard

## Setup

See [INSTALL.md](INSTALL.md).

## Workflow

1. Branch off `main` and link an issue in the pull request.
2. Implement the smallest coherent change against the documented acceptance criteria.
3. Add unit and functional tests for changed behavior and edge cases.
4. Run `composer check` (composer.json validation, coding standard, static analysis and tests) before opening a PR; with pcov or Xdebug installed, `composer test:coverage` also checks the tests' `CoversClass` and `UsesClass` metadata.
5. Keep the public documentation and compatibility claims accurate.

Use conventional commits (`<type>(<scope>): description`). Do not introduce unnecessary dependencies, telemetry or network calls. Never commit secrets, customer code, or real application data. AI-assisted contributions must be reviewed and verified by the contributor.
