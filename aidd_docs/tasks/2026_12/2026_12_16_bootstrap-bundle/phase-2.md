---
status: implemented
---

# Instruction: Quality tooling and Composer scripts

## Architecture projection

```txt
.
├── composer.json ✏️
├── phpstan.dist.neon ✅
└── .php-cs-fixer.dist.php ✅
```

## Test Scope

| Scenario     | Action                  | Observable outcome   | Actor                           |
| ------------ | ----------------------- | -------------------- | ------------------------------- |
| Setup        | `composer install` with new dev tools | tools installed | cli |
| Happy path   | `composer check` | validate, cs:check, phpstan and test all pass | cli |
| Edge case    | introduce a style violation then run `composer cs:check` | non-zero exit with diff | cli |

## Tasks to do

### `1)` Static analysis

> PHPStan at max level over src and tests.

1. require-dev `phpstan/phpstan ^2.1`, `phpstan/phpstan-phpunit ^2.0`, `phpstan/phpstan-symfony ^2.0`, `phpstan/extension-installer` (allow-plugins).
2. `phpstan.dist.neon`: level `max`, paths `src`, `tests`, `config`.

### `2)` Coding standard

> PHP-CS-Fixer with a committed ruleset.

1. require-dev `friendsofphp/php-cs-fixer ^3.95`.
2. `.php-cs-fixer.dist.php`: `@PER-CS` and `@Symfony` rules, `declare_strict_types`, risky allowed, finder on `src`, `tests`, `config`.

### `3)` Composer scripts

> One command per check plus an aggregate.

1. Scripts `test`, `phpstan`, `cs:check` (dry-run diff), `cs:fix`, `check` (validate --strict, cs:check, phpstan, test), with `scripts-descriptions`.

## Test acceptance criteria

| Task | Acceptance criteria              |
| ---- | -------------------------------- |
| 1 | `composer phpstan` reports no errors |
| 2 | `composer cs:check` exits 0 on the codebase and non-zero on a violation |
| 3 | `composer check` runs all checks and passes |
