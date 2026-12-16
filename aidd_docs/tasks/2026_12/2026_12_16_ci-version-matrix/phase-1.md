---
status: pending
---

# Instruction: CI version matrix

## Architecture projection

```txt
.
└── .github/
    └── workflows/
        └── ci.yml ✏️
```

## Test Scope

| Scenario     | Action                  | Observable outcome   | Actor                           |
| ------------ | ----------------------- | -------------------- | ------------------------------- |
| Setup        | install PHP 8.5 and 8.6 locally from conda-forge | `/opt/php85/bin/php` and `/opt/php86/bin/php` run | cli |
| Happy path   | replay the CI install step locally for each PHP 8.5/8.6 job, then `composer phpstan` and `composer test` | each job resolves its Symfony line and passes | cli |
| Edge case    | replay the 8.0.* lowest install step on PHP 8.5 (no local PHP 8.4; its PHP 8.4 run rests on CI) | Symfony components resolve to 8.0.0, PHPUnit to its lowest 13.5 release, and tests pass | cli |
| Edge case    | push the branch | every GitHub Actions matrix job passes, none with `continue-on-error` | system |
| Teardown     | `git checkout composer.json` and remove `vendor/` | working tree clean | cli |

## Tasks to do

### `1)` Matrix

> Cover every supported PHP and Symfony pair where resolution permits.

1. Replace the `include`-only matrix with axes `php: ['8.4','8.5','8.6']`, `symfony: ['7.4.*','8.2.*']`, `dependencies: [highest]`.
2. Add includes: `coding-standard: true` on 8.4/7.4.* highest; 8.4/7.4.* lowest; 8.4/8.0.* lowest; 8.6/8.1.* highest.
3. Keep SHA-pinned actions, `permissions: contents: read`, push on main only, `fail-fast: false`, blocking audit on highest jobs; add `timeout-minutes` on the job.

### `2)` Local replay

> Prove the new jobs resolve before CI runs.

1. Replay the install, phpstan and test steps on PHP 8.5 and 8.6 for each new pair and for 8.0.* lowest.

## Test acceptance criteria

| Task | Acceptance criteria              |
| ---- | -------------------------------- |
| 1 | The workflow expands to 9 jobs: six highest pairs, two lowest floors, one 8.1 job |
| 2 | Each locally replayable job resolves its pinned Symfony line and passes phpstan and tests |
