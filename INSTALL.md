# Development setup

## Prerequisites

- Git
- PHP 8.4 or newer (development targets PHP 8.6)
- Composer 2

## Install

```sh
git clone <repository-url> change-guard
cd change-guard
composer install
```

`composer.lock` is not committed: Composer resolves the newest Symfony release allowed by `composer.json` (`^7.4 || ^8.0`) for your PHP version.

## Composer scripts

| Command | What it does |
| --- | --- |
| `composer test` | Runs the PHPUnit suite. |
| `composer phpstan` | Runs PHPStan at level `max` on `src`, `tests` and `config`. |
| `composer cs:check` | Reports PHP-CS-Fixer violations as a diff without changing files. |
| `composer cs:fix` | Fixes PHP-CS-Fixer violations. |
| `composer check` | Runs `composer validate --strict`, then `cs:check`, `phpstan` and `test`. |

PHP-CS-Fixer may not yet support the newest PHP release; the configuration allows it to run there, and CI also runs it on PHP 8.4.

CI runs `phpstan` and `test` on PHP 8.4, 8.5 and 8.6 against several Symfony lines; the [README](README.md) lists each tested combination.
