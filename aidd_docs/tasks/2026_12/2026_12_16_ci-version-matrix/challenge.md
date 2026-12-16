# Challenge: CI matrix of supported PHP and Symfony versions (issue #5, PR #8)

## Round 1

Aim: every PHP/Symfony combination the README claims is proven by a CI job that would fail loudly, on PRs and main, without elevated access.

### Deal breakers

- None

### To decide

- None

### Suggestions

- Symfony lines are pinned (`7.4.*`, `8.1.*`, `8.2.*`) while `composer.json` allows `^8.0`, so when Symfony 8.3 ships (May 2027) users get it with no CI job until someone edits the matrix, evidence `.github/workflows/ci.yml` matrix `symfony` axis → add the new minor to the matrix when it is released, or an unpinned "latest" job once that churn is worth it.
- Job names embed the matrix values, so a future branch protection rule would have to list 9 names and be edited at every matrix change, evidence `gh api repos/cyrille42500/change-guard/branches/main --jq .protected` → `false` today → add a single gate job (`needs: checks`) when branch protection is turned on.

### Holds

- Include semantics: the `coding-standard` include merges into the existing 8.4/7.4 highest job instead of adding a 10th job; GitHub ran exactly 9 jobs on 62ab670, matching the 9 README rows.
- Lowest claim falsified? The 8.4/8.0 lowest job log shows http-kernel 8.0.0 and PHPUnit 13.5.0, so the floor of `^8.0` and of `^13.5` is really exercised, not silently lifted by advisory blocking.
- Silent skipping: no `continue-on-error`; the lowest-job audit is the only non-failing step and it emits a `::warning::` that the README documents.
- Elevated access: only `pull_request` (no `pull_request_target`), `contents: read`, `persist-credentials: false`, no secrets referenced.
