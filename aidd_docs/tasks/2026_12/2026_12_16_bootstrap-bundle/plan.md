---
objective: "Change Guard is an installable Symfony bundle (PHP ^8.4, Symfony ^7.4 || ^8.0) whose kernel boot is tested and whose tests, static analysis and coding standard run locally and in CI on Symfony 7.4 and 8.2."
status: in-progress
---

# Plan: Bootstrap the Symfony bundle and quality tooling

Source: GitHub issue #1 of cyrille42500/change-guard

## Phases

| #   | Phase        | File                         | Depends on |
| --- | ------------ | ---------------------------- | ---------- |
| 1   | Package and bundle boot | [`phase-1.md`](./phase-1.md) | none |
| 2   | Quality tooling and Composer scripts | [`phase-2.md`](./phase-2.md) | 1 |
| 3   | CI matrix and documentation | [`phase-3.md`](./phase-3.md) | 2 |

## External sources

| URL   | What it settled   |
| ----- | ----------------- |
| https://repo.packagist.org/p2/symfony/framework-bundle.json | Symfony 8.2.x is released (8.2.2); Symfony 8.x requires PHP >=8.4.1 |
| https://repo.packagist.org/p2/phpunit/phpunit.json | PHPUnit 13.5 requires PHP >=8.4.1, so one PHPUnit major covers every supported runtime |
| https://repo.packagist.org/p2/phpstan/phpstan.json | PHPStan 2.x runs on PHP ^7.4 \|\| ^8.0 |
| https://repo.packagist.org/p2/friendsofphp/php-cs-fixer.json | PHP-CS-Fixer 3.95 is current; it may refuse PHP versions newer than it knows, so it runs on the lowest CI runtime (README of setup-php observed listing 8.6 as Stable on GitHub-hosted runners) |
| https://github.com/shivammathur/setup-php | PHP 8.6 is a stable series available on GitHub-hosted runners |

## Impact

| Category                                           | Verdict and evidence | Handled in         |
| -------------------------------------------------- | -------------------- | ------------------ |
| runtime | PHP 8.6.0 is available locally from conda-forge at /opt/php86/bin/php (observed); no PHP 8.4 is available locally (Docker Hub rate-limited), so PHP 8.4 + Symfony 7.4 is verified only by the CI matrix | 1, 3 |
| regression | none: the repository holds only documentation (git ls-files) | none |
| architecture | none yet: introduces the `ChangeGuard\` namespace and an `AbstractBundle` with `config/services.php` | 1 |
| documentation | INSTALL.md says no package exists; README status; CONTRIBUTING step 4 refers to checks "once available" | 3 |

## Rules

| Rule   | Why it applies |
| ------ | -------------- |
| CONTRIBUTING: no unnecessary dependencies, telemetry or network calls | Runtime requires only http-kernel, dependency-injection and config |
| CONTRIBUTING: conventional commits | Commit messages |
| docs/mvp.md: use only APIs and syntax available at the minimum supported versions | Code must run on PHP 8.4 and Symfony 7.4 |
| docs/mvp.md: do not advertise unverified combinations | Docs list only the CI-verified PHP/Symfony pairs |

## Decisions

| Decision   | Why   |
| ---------- | ----- |
| Bundle extends `Symfony\Component\HttpKernel\Bundle\AbstractBundle` and loads `config/services.php` | Modern, available since Symfony 6.1, no separate Extension class |
| PHP-CS-Fixer (`@PER-CS` + `@Symfony`) as the coding-standard tool | Symfony ecosystem standard, single dev dependency |
| Local commands run as `COMPOSER_ALLOW_SUPERUSER=1 /opt/php86/bin/php /usr/local/bin/composer …` (system `php` is 8.3); PHP-CS-Fixer on a PHP newer than it supports is settled with its `setUnsupportedPhpVersionAllowed(true)` config only if it refuses, CI runs it on 8.4 | Keeps `composer check` runnable on the development runtime |
| PHPUnit ^13.5 with FrameworkBundle only in require-dev for the test kernel | PHPUnit 13 covers PHP 8.4–8.6; runtime stays minimal |
