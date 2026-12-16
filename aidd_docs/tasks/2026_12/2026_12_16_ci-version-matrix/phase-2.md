---
status: done
---

# Instruction: Compatibility documentation

## Architecture projection

```txt
.
├── README.md ✏️
└── INSTALL.md ✏️
```

## Test Scope

| Scenario     | Action                  | Observable outcome   | Actor                           |
| ------------ | ----------------------- | -------------------- | ------------------------------- |
| Setup        | phase 1 matrix merged in the branch | workflow lists 9 jobs | system |
| Happy path   | compare README table with the workflow matrix | each README row maps to a job and each job to a row | cli |
| Edge case    | look for an unverified pair in README or INSTALL | none advertised; limits section names Symfony 8.0 end of life, lowest-job advisories and the PHPUnit range (local replay limits stay in run.md, not in user docs) | cli |

## Tasks to do

### `1)` README

> State exactly what CI verifies and what it leaves.

1. Rewrite the "Tested combinations" table to the 9 jobs, grouped by PHP version.
2. Add a "Known compatibility limits" list: Symfony 8.0 only at its floor (line ended), lowest jobs are compatibility checks not security checks, PHPUnit 13.5 on every runtime.

### `2)` Contributor checks

> Keep local instructions accurate.

1. Update INSTALL.md where it names CI runtimes.
2. Run `composer check` on PHP 8.6.

## Test acceptance criteria

| Task | Acceptance criteria              |
| ---- | -------------------------------- |
| 1 | README table rows equal the workflow jobs; limits are listed explicitly |
| 2 | `composer check` exits 0 |
