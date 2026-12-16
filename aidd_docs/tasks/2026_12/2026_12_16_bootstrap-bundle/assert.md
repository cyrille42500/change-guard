# Assert: Bootstrap the Symfony bundle and quality tooling

## Round 1

- Head: `9a8af78`
- Uncommitted changes: yes
- Verdict: PASS

| Check | Exit | Failure |
| --- | --- | --- |
| `composer validate --strict` | 0 | |
| `composer cs:check` | 0 | |
| `composer phpstan` | 0 | |
| `composer test` | 0 | |
| `composer check` | 0 | |
