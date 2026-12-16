# Contributing to Change Guard

## Setup

See [INSTALL.md](INSTALL.md). The package is currently being bootstrapped.

## Workflow

1. Branch off `main` and link an issue in the pull request.
2. Implement the smallest coherent change against the documented acceptance criteria.
3. Add unit and functional tests for changed behavior and edge cases.
4. Run the test suite, static analysis and coding-standard checks before opening a PR once available.
5. Keep the public documentation and compatibility claims accurate.

Use conventional commits (`<type>(<scope>): description`). Do not introduce unnecessary dependencies, telemetry or network calls. Never commit secrets, customer code, or real application data. AI-assisted contributions must be reviewed and verified by the contributor.
