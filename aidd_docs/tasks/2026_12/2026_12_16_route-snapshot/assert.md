# Assert: Capture and serialize deterministic route snapshots

## Round 1

- Head: `231627b`
- Uncommitted changes: yes
- Verdict: PASS

| Check | Exit | Failure |
| --- | --- | --- |
| `COMPOSER_ALLOW_SUPERUSER=1 COMPOSER_HOME=/tmp/composer-home /opt/php86/bin/php /usr/local/bin/composer validate --strict` | 0 | |
| `COMPOSER_ALLOW_SUPERUSER=1 COMPOSER_HOME=/tmp/composer-home /opt/php86/bin/php /usr/local/bin/composer cs:check` | 0 | |
| `COMPOSER_ALLOW_SUPERUSER=1 COMPOSER_HOME=/tmp/composer-home /opt/php86/bin/php /usr/local/bin/composer phpstan` | 0 | |
| `COMPOSER_ALLOW_SUPERUSER=1 COMPOSER_HOME=/tmp/composer-home /opt/php86/bin/php /usr/local/bin/composer test` | 0 | |
| `COMPOSER_ALLOW_SUPERUSER=1 COMPOSER_HOME=/tmp/composer-home /opt/php86/bin/php /usr/local/bin/composer check` | 0 | |
