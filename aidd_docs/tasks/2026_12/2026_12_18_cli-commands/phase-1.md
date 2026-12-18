---
status: pending
---

# Instruction: Baseline reading and atomic snapshot writing

## Architecture projection

```txt
.
├── composer.json ✏️
├── src/
│   └── File/
│       ├── AtomicFileWriter.php ✅
│       ├── BaselineFileReader.php ✅
│       └── FileOperationException.php ✅
└── tests/
    └── Unit/
        └── File/
            ├── AtomicFileWriterTest.php ✅
            └── BaselineFileReaderTest.php ✅
```

## Test Scope

| Scenario     | Action                  | Observable outcome   | Actor                           |
| ------------ | ----------------------- | -------------------- | ------------------------------- |
| Setup        | Create a private temp directory per test | empty directory | system |
| Happy path   | Write content to a new file, then overwrite it; read a valid file | file holds exactly the new bytes, no temp file left; reader returns the bytes | system |
| Edge case    | Write into a missing directory, onto a directory, under a regular file | `FileOperationException`, nothing created, directory listing unchanged | system |
| Edge case    | Replace fails onto an existing file (injected rename that returns false) | previous content byte-identical, no temp file left | system |
| Edge case    | Read a missing path, a directory, an empty file, a file of cap + 1 bytes | `FileOperationException` naming the problem, no content returned | system |
| Edge case    | Write or read `http://`, `data:`, `phar://` paths | refused before any I/O | system |
| Teardown     | Remove the temp directory | nothing left in the system temp dir | system |

## Tasks to do

### `1)` Console dependency

> The commands need Symfony Console at runtime.

1. `composer.json`: require `symfony/console: ^7.4 || ^8.0`.

### `2)` Atomic writer

> A snapshot file is complete or untouched.

1. `FileOperationException` (RuntimeException) with a message naming the operation and the problem, never file content.
2. `AtomicFileWriter::write(string $path, string $content)`: refuse wrapper paths; require the parent directory to exist and be a directory and the target not to be a directory; create a uniquely named temp file in the same directory with exclusive create, write all bytes, flush, close, `rename()` onto the target; unlink the temp file on any failure; the rename step is an optional constructor callable defaulting to `rename(...)` so tests can make it fail; convert PHP warnings into the exception without emitting them.

### `3)` Baseline reader

> Bounded, local, explicit reading.

1. `BaselineFileReader::read(string $path): string`: refuse wrapper paths; refuse missing, non-regular, unreadable and empty files; read at most cap + 1 bytes and refuse beyond the 16 MiB cap (public constant); no PHP warning escapes.

## Test acceptance criteria

| Task | Acceptance criteria              |
| ---- | -------------------------------- |
| 1 | `composer validate --strict` passes; console classes autoload |
| 2 | New and overwritten files hold exactly the content; every refused case leaves the directory listing and any previous file byte-identical, with no temp file |
| 3 | Valid file returns its bytes; each refused case throws with a distinct message and emits no PHP warning |
