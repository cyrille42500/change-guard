---
status: pending
---

# Instruction: Safe console text and report rendering

## Architecture projection

```txt
.
├── src/
│   └── Console/
│       ├── ConsoleText.php ✅
│       └── RouteComparisonRenderer.php ✅
└── tests/
    └── Unit/
        └── Console/
            ├── ConsoleTextTest.php ✅
            └── RouteComparisonRendererTest.php ✅
```

## Test Scope

| Scenario     | Action                  | Observable outcome   | Actor                           |
| ------------ | ----------------------- | -------------------- | ------------------------------- |
| Setup        | Build reports from `Finding`, `Notice` and `RouteComparisonReport` objects | reports ready | system |
| Happy path   | Render a report with one finding per severity and before/after values into a `BufferedOutput` (decorated off) | lines with severity, rule ID, quoted name, message, before/after; limitations; summary counts | system |
| Edge case    | Render an empty report | "No route contract change detected" style line, limitations and zero summary | system |
| Edge case    | Render three `CONTROLLER_UNVERIFIABLE` notices and one alias notice | notices grouped per code with counts, names listed in report order | system |
| Edge case    | Names with `<error>`, `</>`, `\n`, `\r`, `\e[31m`, DEL, U+0085, U+202E, invalid UTF-8 | printed on one line, quoted and escaped, no tag interpreted, no raw control byte in the output | system |
| Edge case    | Render the same report twice | byte-identical output | system |

## Tasks to do

### `1)` Safe text

> Nothing from a snapshot can alter the console.

1. `ConsoleText::quote(string $value): string`: double-quoted, backslash and quote escaped, C0, DEL, C1 and Unicode format (bidi) characters as `\uXXXX`, invalid UTF-8 bytes as `\xHH`, then `OutputFormatter::escape()`.

### `2)` Renderer

> A readable, deterministic, grouped report.

1. `RouteComparisonRenderer::render(RouteComparisonReport $report, OutputInterface $output)`: findings in report order as `[SEVERITY] RULE "name": message` plus `before`/`after` when set; notices grouped by code (code order) with count and the quoted names and messages; the limitations; a summary of breaking, warning, info and notice counts.

## Test acceptance criteria

| Task | Acceptance criteria              |
| ---- | -------------------------------- |
| 1 | Every hostile input yields a single line with no raw control byte, no unescaped `<`, and round-trippable ASCII escapes |
| 2 | Output lists each finding with rule, severity, name and details, groups notices with counts, always ends with limitations and summary, and is identical across runs |
