---
status: implemented
---

# Instruction: CI matrix and documentation

## Architecture projection

```txt
.
├── .github/
│   └── workflows/
│       └── ci.yml ✅
├── README.md ✏️
├── INSTALL.md ✏️
└── CONTRIBUTING.md ✏️
```

## Test Scope

| Scenario     | Action                  | Observable outcome   | Actor                           |
| ------------ | ----------------------- | -------------------- | ------------------------------- |
| Setup        | push the branch | workflow triggered on push and pull_request | system |
| Happy path   | matrix PHP 8.4 + Symfony 7.4.*, PHP 8.6 + Symfony 8.2.* | each job resolves the pinned Symfony line and passes tests and PHPStan | system |
| Edge case    | `--prefer-lowest` job on PHP 8.4 + Symfony 7.4.* | lowest constraints resolve and tests pass | system |

## Tasks to do

### `1)` CI workflow

> Verify resolution and checks on the low and high supported ends.

1. `.github/workflows/ci.yml`: `shivammathur/setup-php` (coverage none, tools composer:v2), read-only permissions, concurrency cancel.
2. Matrix: {8.4, 7.4.*, lowest}, {8.4, 7.4.*, highest}, {8.6, 8.2.*, highest}; pin Symfony by `composer require --no-update` on each `symfony/*` package then `composer update` with the matrix stability; print resolved versions with `composer show symfony/*`.
3. Steps: `composer validate --strict`, `composer test`, `composer phpstan`; `composer cs:check` on the PHP 8.4 highest job only.

### `2)` Documentation

> Replace bootstrap-stage text with exact setup and supported combinations.

1. INSTALL.md: prerequisites, `composer install`, each Composer script.
2. README.md: status line and tested combinations table, marked as CI-verified only after the CI runs green.
3. CONTRIBUTING.md: step 4 names `composer check`.

### `3)` Contributor checks

> Run the contributing guide's checks before the pull request.

1. Run `composer check`; confirm CI green on the pushed branch.

## Test acceptance criteria

| Task | Acceptance criteria              |
| ---- | -------------------------------- |
| 1 | All CI matrix jobs green on GitHub Actions |
| 2 | Docs list only combinations a green CI job verified |
| 3 | `composer check` passes locally and CI is green |
