---
objective: "`change-guard:snapshot <file>` atomically writes the current v1 route snapshot and `change-guard:check <file>` compares a trusted baseline with the current routes, printing a sanitized deterministic report and exiting 0, 1 or 2, verified with CommandTester on a real test kernel."
status: implemented
---

# Plan: Route snapshot and check console commands

Source: GitHub issue #4 of cyrille42500/change-guard, contract in [`spec.md`](./spec.md)

## Phases

| #   | Phase        | File                         | Depends on |
| --- | ------------ | ---------------------------- | ---------- |
| 1   | Baseline reading and atomic snapshot writing | [`phase-1.md`](./phase-1.md) | none |
| 2   | Safe console text and report rendering | [`phase-2.md`](./phase-2.md) | none |
| 3   | Commands, wiring, kernel tests, documentation and contributor checks | [`phase-3.md`](./phase-3.md) | 1, 2 |

## External sources

| URL   | What it settled   |
| ----- | ----------------- |
| https://symfony.com/doc/7.4/console.html | `#[AsCommand]` on a class extending `Command` with `configure()`/`execute()` works on Symfony 7.4 and 8.x; autoconfigured services tagged `console.command` are registered by FrameworkBundle; `Command::SUCCESS`/`FAILURE`/`INVALID` are 0/1/2 |
| https://symfony.com/doc/7.4/console.html#testing-commands | `CommandTester` with `capture_stderr_separately` and `ApplicationTester`/`Application` from FrameworkBundle run commands against a booted kernel |
| https://github.com/symfony/console/blob/7.4/Formatter/OutputFormatter.php | `OutputFormatter::escape()` escapes `<` tags only; control characters, DEL, C1 controls and line breaks must be neutralized separately |
| https://www.php.net/manual/en/function.rename.php | `rename()` within one directory replaces the target atomically on POSIX file systems; a temp file in the target directory keeps the rename on the same file system |
| https://www.php.net/manual/en/wrappers.php | `file_get_contents()`/`fopen()` follow stream wrappers (`http://`, `ftp://`, `data:`, `phar://`), so non-local paths must be refused to guarantee no network call |

## Impact

| Category                                           | Verdict and evidence | Handled in         |
| -------------------------------------------------- | -------------------- | ------------------ |
| runtime | New runtime dependency `symfony/console: ^7.4 \|\| ^8.0`, added to the working tree by the Composer install (observed in composer.json, to commit in phase 1); PHP 8.6.0 at /opt/php86 and Composer install with the git-source workaround are running (observed); Symfony 7.4 re-resolved locally on PHP 8.6 as ci.yml does; PHP 8.4 is unverified locally (no PHP 8.4 build on conda-forge) and is settled by the CI matrix of the draft PR, checked before reporting | 1, 3 |
| regression | low (inferred): existing services and tests are unchanged except `config/services.php` (commands added), `TestKernel` (console wiring) and functional tests moving their kernel lifecycle into a shared trait; the 173 existing tests must stay green | 3 |
| architecture | observed in src/: adds `ChangeGuard\Command\` (two commands), `ChangeGuard\Console\` (sanitizer, renderer) and `ChangeGuard\File\` (atomic writer, baseline reader, exception); the comparison layer stays independent of the console; the bundle guards the `router` service requirement at container build time | 1, 2, 3 |
| documentation | observed in README.md: status and "Planned usage (not implemented yet)" become real usage; add command usage, sample output, exit codes, size cap, same `APP_ENV`, trusted baseline in CI, `router` requirement, method-name normalization without token validation, output confidentiality | 3 |

## Rules

| Rule   | Why it applies |
| ------ | -------------- |
| docs/mvp.md: exit 0/1/2, snapshot failures non-zero, deterministic readable reports, trusted baseline in CI, no network | Defines both commands |
| Project memory (PR 10 review): same explicit APP_ENV, no schema change in v0.1, document trusted baseline, sanitize dynamic output, no snapshot data leaked in errors, atomic writes, exit 2 on invalid input, cap baseline size, no new rule types | Hard constraints of the spec |
| Project memory: extract a shared functional kernel lifecycle trait when adding CLI tests; group repeated notices | Phase 3 tests and phase 2 renderer |
| Project memory: strict coverage metadata (`CoversClass`/`UsesClass`) checked by the pcov CI job | Every new test |
| CONTRIBUTING: unit and functional tests, `composer check` before PR, conventional commits, no unnecessary dependencies or network calls | Test scope and last task |

## Decisions

| Decision   | Why   |
| ---------- | ----- |
| Commands extend `Command` with `#[AsCommand]`, `configure()` and `execute()` rather than invokable attribute-based commands | Same API on Symfony 7.4 and 8.x, nothing deprecated on either |
| Snapshot exits 2 on any failure, like check's operational errors; errors go to stderr | One exit-code meaning for both commands; CI logs keep the report on stdout |
| Names and values from snapshots are printed as JSON-style quoted strings, with control, DEL, C1 and bidi format characters as `\uXXXX`, then formatter-escaped | Matches the decoder's quoted locations; nothing can inject tags, ANSI or line breaks |
| Baseline size cap 16 MiB, read with a length bound (cap + 1 bytes) | Bounded memory regardless of races between stat and read |
| Paths with a stream-wrapper scheme (`scheme://`, `data:`, `phar:`) are refused for both commands | Guarantees no network or archive access through PHP wrappers |
| The bundle registers a compiler pass in `build()` that fails container compilation with a clear message when no `router` service or alias exists | Runs after every extension loaded, unlike `loadExtension()`; clearer than Symfony's generic missing-service error |
| `AtomicFileWriter` takes an optional internal rename callable (default `rename(...)`) | The only reliable way, also as root in CI, to prove a failed replace leaves an existing file untouched |
| The check header prints the kernel environment through `ConsoleText` | Supports the same-`APP_ENV` rule (spec README constraint) and stays deterministic for a given kernel |
