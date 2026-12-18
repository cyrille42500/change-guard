# Assert: Compare route snapshots and classify contract changes

## Round 1

- Head: `dd2d2c9`
- Uncommitted changes: yes
- Verdict: PASS

| Check | Exit | Failure |
| --- | --- | --- |
| `COMPOSER_HOME=/opt/chome COMPOSER_ALLOW_SUPERUSER=1 /opt/php86/bin/php /usr/local/bin/composer validate --strict` | 0 | |
| `COMPOSER_HOME=/opt/chome COMPOSER_ALLOW_SUPERUSER=1 /opt/php86/bin/php /usr/local/bin/composer cs:check` | 0 | |
| `COMPOSER_HOME=/opt/chome COMPOSER_ALLOW_SUPERUSER=1 /opt/php86/bin/php /usr/local/bin/composer phpstan` | 0 | |
| `COMPOSER_HOME=/opt/chome COMPOSER_ALLOW_SUPERUSER=1 /opt/php86/bin/php /usr/local/bin/composer test` | 0 | |
| `COMPOSER_HOME=/opt/chome COMPOSER_ALLOW_SUPERUSER=1 /opt/php86/bin/php /usr/local/bin/composer check` | 0 | |

## Round 2

- Head: `8d4df16`
- Uncommitted changes: yes
- Verdict: PASS

| Check | Exit | Failure |
| --- | --- | --- |
| `COMPOSER_HOME=/opt/chome COMPOSER_ALLOW_SUPERUSER=1 /opt/php86/bin/php /usr/local/bin/composer validate --strict` | 0 | |
| `COMPOSER_HOME=/opt/chome COMPOSER_ALLOW_SUPERUSER=1 /opt/php86/bin/php /usr/local/bin/composer cs:check` | 0 | |
| `COMPOSER_HOME=/opt/chome COMPOSER_ALLOW_SUPERUSER=1 /opt/php86/bin/php /usr/local/bin/composer phpstan` | 0 | |
| `COMPOSER_HOME=/opt/chome COMPOSER_ALLOW_SUPERUSER=1 /opt/php86/bin/php /usr/local/bin/composer test` | 0 | |
| `COMPOSER_HOME=/opt/chome COMPOSER_ALLOW_SUPERUSER=1 /opt/php86/bin/php /usr/local/bin/composer check` | 0 | |

## Round 3

- Head: `e5b2157`
- Uncommitted changes: yes
- Verdict: PASS

| Check | Exit | Failure |
| --- | --- | --- |
| `COMPOSER_HOME=/opt/chome COMPOSER_ALLOW_SUPERUSER=1 /opt/php86/bin/php /usr/local/bin/composer validate --strict` | 0 | |
| `COMPOSER_HOME=/opt/chome COMPOSER_ALLOW_SUPERUSER=1 /opt/php86/bin/php /usr/local/bin/composer cs:check` | 0 | |
| `COMPOSER_HOME=/opt/chome COMPOSER_ALLOW_SUPERUSER=1 /opt/php86/bin/php /usr/local/bin/composer phpstan` | 0 | |
| `COMPOSER_HOME=/opt/chome COMPOSER_ALLOW_SUPERUSER=1 /opt/php86/bin/php /usr/local/bin/composer test` | 0 | |
| `COMPOSER_HOME=/opt/chome COMPOSER_ALLOW_SUPERUSER=1 /opt/php86/bin/php /usr/local/bin/composer check` | 0 | |
