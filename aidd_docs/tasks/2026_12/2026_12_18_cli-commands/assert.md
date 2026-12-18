# Assert: Route snapshot and check console commands

## Round 1

- Head: `6f4e699`
- Uncommitted changes: yes
- Verdict: FAIL

| Check | Exit | Failure |
| --- | --- | --- |
| `COMPOSER_HOME=/opt/ch/home COMPOSER_ALLOW_SUPERUSER=1 /opt/php86/bin/php /usr/local/bin/composer validate --strict` | 0 | |
| `COMPOSER_HOME=/opt/ch/home COMPOSER_ALLOW_SUPERUSER=1 /opt/php86/bin/php /usr/local/bin/composer cs:check` | 0 | |
| `COMPOSER_HOME=/opt/ch/home COMPOSER_ALLOW_SUPERUSER=1 /opt/php86/bin/php /usr/local/bin/composer phpstan` | 1 | src/Routing/Snapshot/JsonDuplicateMemberDetector.php:41 find() should return list<int\|string>\|null but returns non-empty-list<array<true>\|bool\|int\|string> |
| `COMPOSER_HOME=/opt/ch/home COMPOSER_ALLOW_SUPERUSER=1 /opt/php86/bin/php /usr/local/bin/composer test` | 0 | |
| `COMPOSER_HOME=/opt/ch/home COMPOSER_ALLOW_SUPERUSER=1 /opt/php86/bin/php /usr/local/bin/composer check` | 1 | the phpstan step above |

## Round 2

- Head: `6f4e699`
- Uncommitted changes: yes
- Verdict: PASS

| Check | Exit | Failure |
| --- | --- | --- |
| `COMPOSER_HOME=/opt/ch/home COMPOSER_ALLOW_SUPERUSER=1 /opt/php86/bin/php /usr/local/bin/composer validate --strict` | 0 | |
| `COMPOSER_HOME=/opt/ch/home COMPOSER_ALLOW_SUPERUSER=1 /opt/php86/bin/php /usr/local/bin/composer cs:check` | 0 | |
| `COMPOSER_HOME=/opt/ch/home COMPOSER_ALLOW_SUPERUSER=1 /opt/php86/bin/php /usr/local/bin/composer phpstan` | 0 | |
| `COMPOSER_HOME=/opt/ch/home COMPOSER_ALLOW_SUPERUSER=1 /opt/php86/bin/php /usr/local/bin/composer test` | 0 | |
| `COMPOSER_HOME=/opt/ch/home COMPOSER_ALLOW_SUPERUSER=1 /opt/php86/bin/php /usr/local/bin/composer check` | 0 | |

## Round 3

- Head: `869b69c`
- Uncommitted changes: yes
- Verdict: PASS

| Check | Exit | Failure |
| --- | --- | --- |
| `COMPOSER_HOME=/opt/ch/home COMPOSER_ALLOW_SUPERUSER=1 /opt/php86/bin/php /usr/local/bin/composer validate --strict` | 0 | |
| `COMPOSER_HOME=/opt/ch/home COMPOSER_ALLOW_SUPERUSER=1 /opt/php86/bin/php /usr/local/bin/composer cs:check` | 0 | |
| `COMPOSER_HOME=/opt/ch/home COMPOSER_ALLOW_SUPERUSER=1 /opt/php86/bin/php /usr/local/bin/composer phpstan` | 0 | |
| `COMPOSER_HOME=/opt/ch/home COMPOSER_ALLOW_SUPERUSER=1 /opt/php86/bin/php /usr/local/bin/composer test` | 0 | |
| `COMPOSER_HOME=/opt/ch/home COMPOSER_ALLOW_SUPERUSER=1 /opt/php86/bin/php /usr/local/bin/composer check` | 0 | |

## Round 4

- Head: `3afcaa5`
- Uncommitted changes: yes
- Verdict: PASS

| Check | Exit | Failure |
| --- | --- | --- |
| `COMPOSER_HOME=/opt/ch/home COMPOSER_ALLOW_SUPERUSER=1 /opt/php86/bin/php /usr/local/bin/composer validate --strict` | 0 | |
| `COMPOSER_HOME=/opt/ch/home COMPOSER_ALLOW_SUPERUSER=1 /opt/php86/bin/php /usr/local/bin/composer cs:check` | 0 | |
| `COMPOSER_HOME=/opt/ch/home COMPOSER_ALLOW_SUPERUSER=1 /opt/php86/bin/php /usr/local/bin/composer phpstan` | 0 | |
| `COMPOSER_HOME=/opt/ch/home COMPOSER_ALLOW_SUPERUSER=1 /opt/php86/bin/php /usr/local/bin/composer test` | 0 | |
| `COMPOSER_HOME=/opt/ch/home COMPOSER_ALLOW_SUPERUSER=1 /opt/php86/bin/php /usr/local/bin/composer check` | 0 | |

## Round 5

- Head: `e10a89e`
- Uncommitted changes: yes
- Verdict: PASS

| Check | Exit | Failure |
| --- | --- | --- |
| `COMPOSER_HOME=/opt/ch/home COMPOSER_ALLOW_SUPERUSER=1 /opt/php86/bin/php /usr/local/bin/composer validate --strict` | 0 | |
| `COMPOSER_HOME=/opt/ch/home COMPOSER_ALLOW_SUPERUSER=1 /opt/php86/bin/php /usr/local/bin/composer cs:check` | 0 | |
| `COMPOSER_HOME=/opt/ch/home COMPOSER_ALLOW_SUPERUSER=1 /opt/php86/bin/php /usr/local/bin/composer phpstan` | 0 | |
| `COMPOSER_HOME=/opt/ch/home COMPOSER_ALLOW_SUPERUSER=1 /opt/php86/bin/php /usr/local/bin/composer test` | 0 | |
| `COMPOSER_HOME=/opt/ch/home COMPOSER_ALLOW_SUPERUSER=1 /opt/php86/bin/php /usr/local/bin/composer check` | 0 | |
