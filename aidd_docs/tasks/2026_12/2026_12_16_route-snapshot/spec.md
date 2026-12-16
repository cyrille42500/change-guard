---
status: draft
---

# Deterministic route snapshot

## Target

From the routes a Symfony application has registered, Change Guard produces a versioned JSON snapshot that is byte-identical for the same routes and holds only allowlisted metadata.

## Hard constraints

- The document declares its format name `change-guard.routes` and an integer schema version `1` at the top level.
- Each route records exactly its name, path, HTTP methods and controller identifier; no other route field appears.
- Routes are keyed by name and ordered by byte-wise name comparison, never by locale.
- Methods are upper-cased, deduplicated and sorted; a route with no method restriction is recorded as unrestricted, never as an empty list.
- A controller is recorded as `known` with a normalized `Class::method`, `Class::method`-style `service.id::method`, or bare `Class` / `service.id` (invokable) identifier only when the value matches that safe identifier shape; a missing value is recorded as `absent`, and any other value as `unsupported` with its kind (closure, object, array, scalar, malformed string), never its content.
- Route aliases record their name, their target name and whether that target is registered; nothing else.
- The collection's matching order (registration order adjusted by route priority), which decides precedence, is recorded as a separate ordered list of route names.
- The document lists the route fields it never captures (defaults, requirements, host, schemes, options, condition), so a reader sees what the snapshot does not cover.
- Route defaults, requirements, options, conditions, environment variables, credentials and service configuration never appear in the output, whatever their values.
- The output is UTF-8 JSON with a trailing newline, unescaped slashes, and runs unchanged on PHP 8.4 / Symfony 7.4 and PHP 8.6 / Symfony 8.2.

## Non-goals

- Reading a snapshot back, validating a baseline file or comparing snapshots (issue #3).
- Console commands and writing the snapshot to a file (issue #4).
- Implicit HEAD for GET routes: methods are recorded as declared; the GET/HEAD rule belongs to the comparator.
- Resolving alias chains or deprecation details of aliases.

## Done-when

- Capturing a real test kernel's routes twice, or from collections registered in different orders, gives byte-identical JSON apart from the precedence list.
- A route declared with `post`, `GET` and `get` is recorded with methods `GET`, `POST`.
- A route without methods is recorded as unrestricted.
- A route with a secret-looking default, requirement or option produces output that contains none of those values.
- A closure, an object or a malformed controller string is recorded as `unsupported` with its kind and without its value; a route without `_controller` is recorded as `absent`.
- An alias to a registered route records its target as registered; an alias to a missing route records it as not registered.
- A route name or path containing non-ASCII characters is serialized without failure.

## Context

- docs/mvp.md (v0.1 Route Contract Guard)
- https://github.com/cyrille42500/change-guard/issues/2
