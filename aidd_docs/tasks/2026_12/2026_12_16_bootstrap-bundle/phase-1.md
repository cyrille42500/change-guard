---
status: implemented
---

# Instruction: Package and bundle boot

## Architecture projection

```txt
.
├── composer.json ✅
├── .gitignore ✅
├── phpunit.dist.xml ✅
├── config/
│   └── services.php ✅
├── src/
│   └── ChangeGuardBundle.php ✅
└── tests/
    ├── Fixtures/
    │   └── TestKernel.php ✅
    └── Functional/
        └── BundleBootTest.php ✅
```

## Test Scope

| Scenario     | Action                  | Observable outcome   | Actor                           |
| ------------ | ----------------------- | -------------------- | ------------------------------- |
| Setup        | `composer install` | dependencies resolve, autoloader generated | cli |
| Happy path   | `vendor/bin/phpunit` boots TestKernel with FrameworkBundle and ChangeGuardBundle | kernel boots, `ChangeGuardBundle` is in `getBundles()`, the `change_guard` extension is loaded | cli |
| Edge case    | `composer validate --strict` | composer.json is valid | cli |
| Teardown     | Test removes the kernel cache dir under the system temp dir | no files left in the repository | system |

## Tasks to do

### `1)` Composer package

> Declare the package, constraints and PSR-4 autoloading.

1. `composer.json`: name `change-guard/change-guard` type `symfony-bundle`, license from LICENSE, `php: ^8.4`, require `symfony/http-kernel`, `symfony/dependency-injection`, `symfony/config` at `^7.4 || ^8.0`; require-dev `symfony/framework-bundle ^7.4 || ^8.0`, `phpunit/phpunit ^13.5`; autoload `ChangeGuard\\` → `src/`, autoload-dev `ChangeGuard\\Tests\\` → `tests/`; `config.sort-packages: true`.
2. `.gitignore`: `/vendor/`, `/composer.lock` (library), `/.phpunit.cache/`, `/.php-cs-fixer.cache`, `/var/`.

### `2)` Bundle and service wiring

> Register the bundle and load its service definitions.

1. `src/ChangeGuardBundle.php`: final class extending `AbstractBundle`, `loadExtension()` imports `../config/services.php`.
2. `config/services.php`: `ContainerConfigurator` closure setting `defaults()->private()->autowire()->autoconfigure()`; no placeholder services.

### `3)` Smoke test

> Prove the bundle boots in a minimal Symfony kernel.

1. `tests/Fixtures/TestKernel.php`: `MicroKernelTrait`, bundles FrameworkBundle + ChangeGuardBundle, `framework.test: true`, `secret`, cache/log dirs under `sys_get_temp_dir()`.
2. `tests/Functional/BundleBootTest.php`: boot kernel, assert bundle registered and container has extension `change_guard`; clean temp dir.
3. `phpunit.dist.xml`: strict settings (fail on warning/deprecation/risky), `tests/` suite, `src/` source.

## Test acceptance criteria

| Task | Acceptance criteria              |
| ---- | -------------------------------- |
| 1 | `composer validate --strict` passes |
| 2 | ChangeGuardBundle loads `config/services.php` without error |
| 3 | `vendor/bin/phpunit` is green with the boot test |
