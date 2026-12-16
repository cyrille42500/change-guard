# Run: Capture and serialize deterministic route snapshots

## Run 1

- Head: `231627b`
- Left: nothing committed or pushed (the caller asked for working-tree changes only); `composer.json` `phpstan` script gained `--memory-limit=512M`, not in the plan, because a cold-cache PHPStan run exceeded the local 128M PHP memory limit; the Symfony 7.4 install was restored from a backup of the 8.2 `vendor/` and `composer.lock` instead of a plain `composer update`; PHP 8.4 is left to CI.

| Task | Validation | Result |
| ---- | ---------- | ------ |
| 1.1 | `composer validate --strict` after `composer update symfony/routing` | valid; `symfony/routing` v8.2.2 locked |
| 1.2 | Method and controller normalization data sets, `vendor/bin/phpunit` (`HttpMethodsTest`, `ControllerReferenceTest`) | green for every listed input |
| 1.3 | Factory on real collections: fields, aliases, priority precedence, numeric names, `vendor/bin/phpunit` (`RouteSnapshotFactoryTest`) | green |
| 1.4 | Reverse-order bytes, empty maps `{}`, secret values absent, non-ASCII, `vendor/bin/phpunit` (`RouteSnapshotJsonEncoderTest`) | green |
| 1.5 | `composer test` and `composer phpstan` | 44 tests OK; PHPStan max no errors |
| 2.1 | Container builds with the services and the collector returns the router's routes, `vendor/bin/phpunit` (`RouteSnapshotCaptureTest`) | green |
| 2.2 | Byte-identical output across captures and two kernels, no fixture secret, temp dirs removed, `vendor/bin/phpunit` | green; no `change-guard-tests-*` dir left in the temp dir |
| 2.3 | README example compared byte for byte with the encoder output for the same collection (ad hoc PHP script) | identical |
| 2.4 | `composer check` on PHP 8.6 / Symfony 8.2 with a cleared PHPStan cache; `composer phpstan` and `composer test` on PHP 8.6 with every Symfony component pinned to 7.4.* as CI does | exit 0; Symfony 7.4.27: PHPStan no errors, 44 tests OK |
