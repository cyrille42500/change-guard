# Run: Bootstrap the Symfony bundle and quality tooling

## Run 1

- Head: `9a8af78473484a296dffef1060623ccff63e5a21` (all changes uncommitted in the working tree)
- Left: CI matrix not run (branch not pushed); PHP 8.4 never run locally, Symfony 7.4 checked on PHP 8.6 only; nothing committed. CI pins every installed Symfony component with `composer update --with` instead of `composer require --no-update`, so composer.json stays untouched and transitive components follow the line. Phase statuses use `implemented` instead of `done`.

| Task | Validation | Result |
| ---- | ---------- | ------ |
| 1.1 | Edge case: `composer validate --strict` | `./composer.json is valid` |
| 1.2 | Happy path: `vendor/bin/phpunit` boots TestKernel with the bundle | OK (2 tests, 4 assertions); `change_guard` extension alias asserted |
| 1.3 | Happy path + teardown: `vendor/bin/phpunit`, then `git status` and `ls /tmp` | green; no file left in the repository or the temp dir |
| 2.1 | `composer phpstan` | [OK] No errors at level max |
| 2.2 | `composer cs:check` on the codebase, then with a brace-style violation in src/ChangeGuardBundle.php | exit 0, then exit 8 with diff |
| 2.3 | `composer check` | validate, cs:check, phpstan and test pass, exit 0 |
| 3.1 | CI install step replayed locally (PHP 8.6) for 7.4.* highest, 7.4.* lowest, 8.2.* highest, then cs:check, phpstan, test | every Symfony component on the pinned line (7.4.27 / 7.4.0 / 8.2.x); all checks pass. GitHub Actions run 49817391376 green; its lowest job resolved 7.4.27 because Composer skips releases with advisories, so the lowest job now disables advisory blocking |
| 3.2 | Review of README.md, INSTALL.md, CONTRIBUTING.md | README lists only the two CI-matrix combinations, stated as verified by CI |
| 3.3 | `composer check` | passes locally; CI pending |
