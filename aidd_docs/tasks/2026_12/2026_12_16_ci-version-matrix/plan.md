---
objective: "GitHub Actions verifies every PHP 8.4–8.6 × Symfony 7.4/8.2 pair, the lowest dependency floors of both Symfony majors and the maintained intermediate Symfony 8.1, and the README lists exactly those combinations and the limits left."
status: implemented
---

# Plan: Verify supported PHP and Symfony versions in CI

Source: GitHub issue #5 of cyrille42500/change-guard

## Phases

| #   | Phase        | File                         | Depends on |
| --- | ------------ | ---------------------------- | ---------- |
| 1   | CI version matrix | [`phase-1.md`](./phase-1.md) | none |
| 2   | Compatibility documentation | [`phase-2.md`](./phase-2.md) | 1 |

## External sources

| URL   | What it settled   |
| ----- | ----------------- |
| https://repo.packagist.org/p2/symfony/http-kernel.json | Latest releases: 7.4.27 (PHP >=8.2), 8.0.15 (last release 2026-07-29, line ended), 8.1.15 and 8.2.2 (PHP >=8.4.1); every pair of PHP 8.4–8.6 and Symfony 7.4/8.x resolves on PHP requirements |
| https://repo.packagist.org/p2/phpunit/phpunit.json | PHPUnit 13.5 requires PHP >=8.4.1, so the `^13.5` constraint is compatible with every supported runtime; no per-runtime PHPUnit switch is needed |
| https://conda.anaconda.org/conda-forge/linux-64/repodata.json | PHP 8.5.13 and 8.6.0 are installable locally; PHP 8.4 is not, so PHP 8.4 jobs are verified only by GitHub Actions |

## Impact

| Category                                           | Verdict and evidence | Handled in         |
| -------------------------------------------------- | -------------------- | ------------------ |
| runtime | GitHub-hosted runners with `shivammathur/setup-php` provide PHP 8.4 and 8.6 (observed: CI run 49817994799 of PR 7); PHP 8.5 on runners is unverified until the branch CI runs | 1 |
| regression | low: only `.github/workflows/ci.yml` changes; the three existing jobs keep their PHP, Symfony and dependency settings (`git show HEAD:.github/workflows/ci.yml`) | 1 |
| documentation | needs update: README "Tested combinations" table lists two pairs and says other combinations are not verified; INSTALL.md mentions CS on PHP 8.4 only | 2 |

## Rules

| Rule   | Why it applies |
| ------ | -------------- |
| docs/mvp.md Compatibility: test low and high ends, do not advertise unverified combinations | README must list only jobs that exist in the matrix |
| Memory: actions pinned by SHA, blocking `composer audit` on highest jobs, read-only permissions, push only on main | Reviewer expectations for any workflow change |
| CONTRIBUTING: `composer check` before a PR, conventional commits | Contributor check and commit format |

## Decisions

| Decision   | Why   |
| ---------- | ----- |
| Matrix = full product PHP {8.4, 8.5, 8.6} × Symfony {7.4.*, 8.2.*} on highest dependencies, plus includes: 8.4/7.4.* lowest (CS job stays 8.4/7.4 highest), 8.4/8.0.* lowest, 8.6/8.1.* highest | Cross-version pairs where resolution permits; the 8.0 lowest job verifies the floor of the `^8.0` constraint without narrowing what composer.json promises; 8.1 is still maintained |
| No Symfony 8.0 highest job | 8.0 is no longer maintained, its last release may carry advisories that would fail the blocking audit; the floor job is a compatibility check only, documented as such |
| Keep one PHPUnit major (`^13.5`) | It supports PHP >=8.4.1, the whole runtime range |
