# Challenge: Bootstrap of the Change Guard Symfony bundle and quality tooling (issue #1)

## Round 1

Aim: give Change Guard a verified, minimal harness that later route-contract features can build on, on PHP ^8.4 and Symfony ^7.4 || ^8.0.

### Deal breakers

- None

### To decide

- The Composer package name `change-guard/change-guard` fixes the vendor prefix future users will `composer require`, and no source document names it, evidence `composer.json:2` → keep `change-guard/change-guard`, or use another vendor such as your GitHub login?

### Suggestions

- The test kernel uses one fixed temp folder, so two checkouts testing at once on the same machine would delete each other's cache, evidence `tests/Fixtures/TestKernel.php` `tempDir()` → suffix the folder with a hash of the project path when parallel runs appear.
- PHP 8.5 sits inside the advertised range but has no CI job, evidence `.github/workflows/ci.yml` matrix → add a PHP 8.5 / Symfony 8.2 job if 8.5 support is claimed later.

### Holds

- Pointing the bundle at a missing `config/missing.php` makes `vendor/bin/phpunit` error with `LoaderLoadException`, so the wiring claim is not vacuous.
- Removing `ChangeGuardBundle` from the test kernel fails the suite (2 tests, 1 error, 1 failure).
- The lowest CI job, which stopped at Symfony 7.4.27 because of security advisories, now resolves config, dependency-injection, http-kernel and framework-bundle 7.4.0 and passes (run 49817994799).
- Runtime requirements stay at config, dependency-injection and http-kernel; FrameworkBundle and Filesystem are dev-only.
