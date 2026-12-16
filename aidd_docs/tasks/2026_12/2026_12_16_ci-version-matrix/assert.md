# Assert: Verify supported PHP and Symfony versions in CI

## Round 1

- Head: `4ce7757`
- Uncommitted changes: yes
- Verdict: PASS

| Check | Exit | Failure |
| --- | --- | --- |
| `composer validate --strict` | 0 | |
| `composer cs:check` | 0 | |
| `composer phpstan` | 0 | |
| `composer test` | 0 | |
| `composer check` | 0 | |
| `python3 -c "import yaml;yaml.safe_load(open('.github/workflows/ci.yml'))"` | 0 | |
