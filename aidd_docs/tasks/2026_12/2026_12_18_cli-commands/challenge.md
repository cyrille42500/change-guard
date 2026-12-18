# Challenge: change-guard:snapshot and change-guard:check console commands (issue #4)

## Round 1

Aim: let developers and CI record a trusted route baseline and gate a change on exit codes they can rely on: 0 compatible, 1 breaking, 2 input or operational error.

### Deal breakers

- A usage error exits 1, which CI reads as a breaking change: `change-guard:check` without its file argument, or with an unknown option, exits 1 through Symfony's console application, evidence `/tmp/chal4/t.php` cases 1 and 2: `{"command":"change-guard:check"} -> exit 1 Not enough arguments (missing: "file")` and `--bogus -> exit 1` → map console input errors raised while binding the command's input (Symfony Console `ExceptionInterface`) to exit 2 in both commands, with a test.

### To decide

- An error raised before the command runs (the kernel fails to boot, the container cannot be compiled, such as the `router` guard) still exits 1 through `bin/console`, which the command cannot intercept, evidence Symfony `Application::run()` returns the exception code or 1 for an uncaught throwable before `execute()` → accept and document that exit 1 means breaking only when the check printed its report (stdout starts with `Route contract check`), and that CI should treat any other non-zero exit as an error?

### Suggestions

- A relative path whose first segment looks like a scheme (`release:v1.json`) is refused as non-local, evidence `/tmp/chal4/t.php` case 3: `exit 2 ... only local file paths are supported` → document in the README files section that such a path is written `./release:v1.json`.

### Holds

- A baseline taken in another environment (an extra `_wdt` route) is reported as `ROUTE_002 BREAKING` with the check header naming the current environment, so the mismatch is visible and documented (`/tmp/chal4/t.php` case 4).
- Fifty successive atomic writes to the same target leave only the target, no temporary file (`/tmp/chal4/t.php` case 5).
- A baseline of exactly 16 MiB is read; one byte more is refused (case 6, validator run with a file over 16 MiB).
- A named pipe given as the baseline is refused as not a regular file instead of blocking the CI job (`/tmp/chal4/t.php` case 7).
- A 2.6 MB route name under `memory_limit=128M` exits 1 with a 38 MB peak, and hostile names (`<error>`, ESC, newline, U+202E) stay escaped on one line (validator at `621b900`).
- An injected rendering failure exits 2 with an empty stdout, never 1 (validator `/tmp/cgv/rf.php`).
