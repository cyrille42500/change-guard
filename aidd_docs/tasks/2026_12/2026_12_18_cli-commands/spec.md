---
status: draft
---

# Route snapshot and check console commands

## Target

From a Symfony application's console, `change-guard:snapshot <file>` records the current routes as a version 1 route snapshot file, and `change-guard:check <file>` compares a trusted baseline file with the current routes and reports each finding, notice and limit, ending with exit code 0 (no breaking finding), 1 (at least one breaking finding) or 2 (invalid, missing or unsupported input, or operational error).

## Hard constraints

- `change-guard:snapshot <file>` writes exactly the bytes of the existing v1 encoder for the routes registered in the running kernel, and exits 0 only when the complete file is in place.
- A snapshot that cannot be collected, encoded or written (unwritable or missing directory, path that is a directory, encoding failure, collection failure) exits 2 with an explicit error, leaves no partial or temporary file, and leaves any file previously at that path unchanged.
- A successful snapshot replaces the file at that path in one step: a reader never sees a half-written file.
- `change-guard:check <file>` reads the baseline, captures the current routes from the running kernel, and compares them with the existing v1 decoder and comparator, with no change to the snapshot format or the rules.
- Check exits 0 when no finding is BREAKING (INFO, WARNING and notices allowed), 1 when at least one finding is BREAKING, 2 when the baseline is missing, unreadable, not a regular file, larger than a documented size cap, not valid JSON, of another format or version, or otherwise refused by the decoder, or when the current routes cannot be collected. No comparison output is printed on exit 2, except a report cut short when writing it to standard output fails part way (documented in the README).
- Each finding is reported with its rule ID, severity, route or alias name and message, and with its before and after values when it has them; each notice with its code, name and message; the report's limitations are always printed; a summary gives the count per severity and of notices.
- Repeated notices of the same code are grouped under that code, so they do not drown the findings.
- Every name and value printed from a snapshot is rendered so that it cannot inject console formatting tags, control characters, ANSI sequences or line breaks into the output.
- An error about an invalid baseline names the offending location and reason, never a value read from the file.
- The same baseline and routes always give byte-identical command output (with decoration disabled).
- The commands make no network call.
- Neither command succeeds silently: every failure path prints an error and exits non-zero.
- Both commands run unchanged on PHP 8.4 / Symfony 7.4 and PHP 8.6 / Symfony 8.2.

## Non-goals

- A new snapshot format version, new fields (such as the kernel environment) or new rule types.
- Machine-readable report formats (JSON, JUnit, SARIF), options to change severities or to fail on warnings.
- Validating HTTP method names as RFC tokens: methods stay normalized but not validated, and the README says so.
- Fetching a baseline from a remote location or a git reference.

## Done-when

- `change-guard:snapshot` on the test kernel exits 0 and writes a file the decoder accepts, byte-identical to the encoder's output.
- `change-guard:snapshot` into a missing directory, or onto a path that is a directory, exits 2 with an error, and no file or temporary file is left; an existing file at the target stays byte-identical after a failed write.
- `change-guard:check` against a baseline taken from the same kernel exits 0 and reports no finding.
- A baseline differing only by a path change or a new route exits 0 and shows the WARNING or INFO finding; a baseline whose route was removed from the application or lost a method exits 1 and shows the BREAKING finding with rule ID, name and severity.
- `change-guard:check` with a missing file, a directory, an empty file, invalid JSON, version 2, a file over the size cap, or a baseline with an unexpected field exits 2, prints an error naming the problem (and, for a refused snapshot, its location), and prints no finding.
- A route or alias name containing a console tag such as `<error>`, a newline or an ANSI escape is printed literally escaped on one line, never interpreted.
- Running check twice on the same inputs gives identical output.
- The README documents both commands with a reproducible example, the exit codes, that snapshot and check must run in the same explicitly set environment (`APP_ENV`), how to keep the baseline trusted in CI (taken from the target branch, never from the change under review), that the commands require FrameworkBundle's `router` service, and that output contains route names and paths.

## Open Questions

- TBD: Should `change-guard:snapshot` refuse to overwrite an existing file unless asked (for example with `--force`), instead of replacing it? Assumed: it replaces it, since regenerating a baseline is the common case.

## Stakeholders

- Decider: Cyrille
- Owner: Cyrille
- Consumer: CI pipelines of Symfony applications

## Context

- https://github.com/cyrille42500/change-guard/issues/4
- docs/mvp.md (v0.1 Route Contract Guard: scope, exit codes, trusted baseline)
- aidd_docs/tasks/2026_12/2026_12_16_route-comparator/spec.md and challenge.md (environment-only routes reported as removed; grouping repeated notices)
- PR 10 review decisions: same explicit APP_ENV for snapshot and check with no schema change in v0.1; document trusted baseline provenance; sanitize dynamic output; do not leak snapshot data in errors; atomic writes; exit 2 on invalid input; cap baseline file size; no new rule types.
