# Run: Verify supported PHP and Symfony versions in CI

## Run 1

- Head: `4ce7757d338281014cc691aabb38c9c90469d0c1`
- Left: changes uncommitted by request; branch CI run pending, so PHP 8.4 jobs and PHP 8.5 on runners are unverified; local replays used Composer 2.8.12 (no `audit.block-insecure` setting, so the lowest-job config step was skipped) and a local clone of phpstan/phpstan 2.4.0 as a path repository (dist download refused)

| Task | Validation | Result |
| ---- | ---------- | ------ |
| 1.1 | matrix expansion: `yaml.safe_load` of `.github/workflows/ci.yml` with GitHub include semantics | 9 jobs: 6 highest pairs (CS on 8.4/7.4), 8.4/7.4 lowest, 8.4/8.0 lowest, 8.6/8.1 highest |
| 1.2 | replay of the CI install step, `composer audit --locked` (highest), `composer phpstan`, `composer test` on PHP 8.6 (7.4/8.1/8.2 highest) and 8.5 (7.4/8.2 highest, 8.0 and 7.4 lowest) | http-kernel v7.4.27, v8.1.15, v8.2.2 with PHPUnit 13.5.4; lowest v8.0.0 and v7.4.0 with PHPUnit 13.5.0; all pass |
| 2.1 | README table compared with the matrix | 9 rows, one per job; limits list Symfony 8.0 floor, lowest-job advisories, PHPUnit 13.5, PHP 8.4 CI only |
| 2.2 | `composer check` on PHP 8.6 | exit 0 |
