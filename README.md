# Change Guard

Application contract drift detection for Symfony.

Change Guard is an independent open-source developer tool designed to identify potentially breaking changes between versions of a Symfony application. It complements static analysis and functional tests; it does not prove runtime or business compatibility.

## Status

Early development. The bundle provides two console commands: `change-guard:snapshot` records the application's routes as a snapshot file, and `change-guard:check` compares a baseline snapshot with the current routes (see [Commands](#commands)). No release exists yet.

## v0.1 scope

- Capture a deterministic JSON snapshot of registered routes.
- Compare the current application with a trusted baseline.
- Report additions, removed route names and HTTP methods, changed paths and controller references.
- Expose stable exit codes suitable for CI.

Usage:

```sh
APP_ENV=prod php bin/console change-guard:snapshot routes-baseline.json
APP_ENV=prod php bin/console change-guard:check routes-baseline.json
```

Target compatibility: PHP 8.4–8.6, Symfony 7.4 LTS and 8.x (8.0 at its floor, 8.1 and 8.2). Development targets PHP 8.6 and Symfony 8.2.

Tested combinations, each verified by a job of the [CI matrix](.github/workflows/ci.yml) (tests and static analysis; the highest jobs also run a blocking `composer audit`, the lowest jobs are compatibility checks only):

| PHP | Symfony | Dependencies |
| --- | --- | --- |
| 8.4 | 7.4.* | lowest |
| 8.4 | 7.4.* | highest (also coding standard) |
| 8.4 | 8.0.* | lowest |
| 8.4 | 8.2.* | highest |
| 8.5 | 7.4.* | highest |
| 8.5 | 8.2.* | highest |
| 8.6 | 7.4.* | highest |
| 8.6 | 8.1.* | highest |
| 8.6 | 8.2.* | highest |

A `Locked dependencies (PHP 8.4)` job installs the committed `composer.lock` as is, runs a blocking `composer audit`, static analysis and the tests, so the versions contributors install are verified on the lowest supported PHP. A separate `Coverage (PHP 8.6 / Symfony 8.2)` job runs the tests with pcov on the highest dependencies of the Symfony 8.2 line, after a blocking `composer audit`, and adds the coverage summary to the job summary. A test that runs source code not listed in its `CoversClass` or `UsesClass` attributes fails that job; `composer test:coverage` runs the same locally with pcov or Xdebug.

Other combinations allowed by `composer.json` are not verified.

Known compatibility limits:

- Symfony 8.0 is tested only at its dependency floor (8.0.0): the line is no longer maintained, so no highest job covers its later releases.
- The lowest jobs check compatibility only: their dependency sets may contain releases with known security advisories, which they report without failing. Security is checked by the blocking `composer audit` of the highest jobs.
- PHPUnit `^13.5` (PHP 8.4.1 and newer) runs on every runtime; no per-runtime PHPUnit version is needed.

The initial version does not analyze security policies, route matching equivalence, OpenAPI schemas, Messenger contracts or runtime behavior. It performs local analysis without calling a network service or an AI dependency.

## Commands

The bundle requires FrameworkBundle with routing enabled: the commands read the application's `router` service. Without a `router` service or alias, the container fails to compile with a message naming that requirement.

### Example

```sh
# On the target branch:
APP_ENV=prod php bin/console change-guard:snapshot routes-baseline.json
# On the change under review, in the same environment:
APP_ENV=prod php bin/console change-guard:check routes-baseline.json
```

For a baseline with routes `product_show` (`GET /products/{id}`, aliased as `product_view`) and `product_delete` (`DELETE /products/{id}`), and a change that moves `product_show` to `/items/{id}`, removes `product_delete` and adds `product_create` (`POST /items`), the snapshot command prints:

```text
Route snapshot written to "routes-baseline.json": 2 routes, 1 alias.
```

and the check command prints, then exits 1:

```text
Route contract check of baseline "routes-baseline.json" against environment "prod"

Findings:
  [INFO] ROUTE_001 "product_create": Route added.
      after: "/items"
  [BREAKING] ROUTE_002 "product_delete": Name no longer resolves to a route.
      before: "product_delete"
  [WARNING] ROUTE_003 "product_show": Path changed.
      before: "/products/{id}"
      after: "/items/{id}"

Limitations (not verified):
  - Route precedence and shadowing are not compared.
  - Host, schemes, requirements, condition, defaults and options are not compared.
  - GET and HEAD are compared with the semantics of Symfony's default URL matchers; a custom matcher may differ.
  - Findings describe changes between recorded route contracts, not runtime or matching equivalence.

Summary: 1 breaking, 1 warning, 1 info, 0 notices.
```

Findings are listed in report order (see [Route comparison](#route-comparison)), each with its severity, rule, name and message, and its before and after values when it has them. Notices are grouped by code, with their count. The limitations and the summary are always printed. The same baseline and routes always give the same output.

### Exit codes

| Code | `change-guard:snapshot` | `change-guard:check` |
| --- | --- | --- |
| 0 | The snapshot file is written. | No finding is BREAKING (INFO, WARNING and notices are allowed). |
| 1 | Not used. | At least one finding is BREAKING. |
| 2 | An argument or option is missing, unknown or extra, the routes cannot be collected or encoded (for example a path that is not valid UTF-8), the encoded snapshot is larger than the 16 MiB baseline limit, or the file cannot be written (for example a missing directory, a path that is a directory, a FIFO, socket or device, or a non-local path), or the confirmation cannot be printed to standard output (the file is then already written, and standard error says so). | An argument or option is missing, unknown or extra, the baseline is missing, not a regular file, empty, larger than 16 MiB, not a local path, or refused by the decoder (invalid JSON, another format or version, unexpected shape), the current routes cannot be collected, or the report cannot be produced or written. |

Errors are written to standard error, also under `--quiet`. An error about a refused baseline names the offending location and the reason, never a value read from the file.

On exit 2, the check distinguishes two cases. An error while preparing the report (reading the baseline, collecting the routes, comparing or rendering) prints nothing on standard output: the report is rendered in memory first. An error while publishing it (writing the rendered report to standard output, for example a closed pipe or a full disk) can leave a partial report on standard output, which cannot be taken back; the error then goes to standard error when it is a separate stream.

An invalid argument or option prints the error and the usage, such as `Usage: change-guard:check <file>`, to standard error. An error raised before the command runs, such as an unknown command name, a kernel that fails to boot or a container that cannot be compiled (for example without a `router` service), exits with the console's own code, usually 1. So exit 1 means breaking only when the check printed its complete report: in CI, treat 1 as breaking only when standard output starts with `Route contract check` and ends with its `Summary:` line, and any other non-zero exit as an error.

Do not run the CI gate with `--quiet` (or `--silent`): following Symfony's console, `--quiet` suppresses the report, which is the evidence that an exit 1 is breaking. Errors are still written under `--quiet`; `--silent` suppresses them too.

### Files

- Both commands accept only plain file paths, relative or absolute (a Windows drive letter such as `C:\` included). A path that starts with a scheme of two characters or more followed by `:`, such as `http://`, `phar://`, `php://` or `data:`, is refused, so the commands never open a PHP stream wrapper such as an HTTP or archive stream, and they make no network call themselves. A plain path is used as given, though: a path on a mounted network file system (NFS, SMB, a UNC path such as `\\server\share` on Windows) is an ordinary path to PHP, and its reads and writes go over the network; the bundle does not detect or control that. A relative path whose first segment looks like a scheme, such as `release:v1.json`, is refused too: write it `./release:v1.json`.
- The snapshot is written to a temporary file in the target directory, then renamed onto the target: on POSIX file systems a reader sees either the previous file or the complete new one. On any failure the temporary file is removed and a previous file at the path is left unchanged. The temporary file is created readable and writable by its owner only (0600), before any content is written; its final permissions are set once the content is written, just before the rename. An existing regular file keeps its read, write and execute permission bits (owner and group become those of the writing user); a new file gets 0666 less the process umask (0644 under the usual umask 0022), the default of a new file. On a file system that refuses to set the permissions, the snapshot fails with exit 2 and the previous file is kept. The path is examined without following a symbolic link: a symbolic link at the path is itself replaced by a regular file, whatever it points to (a file, a directory, or nothing), and its target is left unchanged; any other entry that is not a regular file (a directory, FIFO, socket or device) is refused and left as is. These guarantees assume a trusted directory that no hostile process changes at the same time: the path is examined, then the temporary file is renamed onto it, so a concurrent change between those steps is not prevented (no time-of-check to time-of-use protection).
- A baseline holds at most 16 MiB (`BaselineFileReader::MAX_BYTES`): the check reads a baseline up to that size and refuses a larger file without reading further, and the snapshot refuses, with exit 2 and the previous file untouched, to write an encoded snapshot larger than that, which the check would refuse. A baseline that is not a regular file, such as a FIFO, is refused without being opened. The limit bounds the file read or written, not the memory used: decoding a baseline, collecting the routes and building and printing the report can take a multiple of the file size, and the size of the report is not limited.

### Same environment

Routes can differ between environments (for example routes loaded only in `dev`). Run both commands with the same explicitly set `APP_ENV` (and the same configuration): a route registered only in the baseline's environment is reported as removed (`ROUTE_002`). The snapshot does not record the environment; the check prints the environment it runs in on its first line.

### Trusted baseline in CI

The check is only as trustworthy as its baseline. In CI, produce the baseline from the target branch (for example a checkout of `main` in the pipeline), never from a file that the change under review can add or modify: a change that edits its own baseline can hide its breaking changes. Do not run `change-guard:snapshot` on the change under review to make the baseline.

### Output

Route and alias names, paths, methods, controller identifiers, the file path and the environment are printed. Names, paths, before and after values, the file path and the environment are quoted like JSON strings, with a quote or backslash escaped. In them and in messages (such as `Method DELETE is no longer accepted.` or an error), control characters (C0, DEL, C1), Unicode format characters (such as bidirectional overrides) and line separators are printed as `\uXXXX`, and bytes that are not valid UTF-8 as `\xHH`. Console formatting tags are never interpreted, so every finding stays on its line. The output contains route names and paths, which may be internal (see the confidentiality note below): treat CI logs that hold it accordingly.

HTTP method names are normalized (upper-cased, deduplicated and sorted) but not validated as HTTP tokens: any declared method string is recorded and compared as declared.

## Route snapshot

The bundle registers private services in the `ChangeGuard\Routing\Snapshot` namespace: `RouteSnapshotCollector::collect()` reads the routes registered in the application's `router` service, and `RouteSnapshotJsonEncoder::encode()` turns the result into JSON. The `change-guard:snapshot` command writes that JSON to a file.

Example for one route with an alias:

```json
{
    "format": "change-guard.routes",
    "version": 1,
    "not_captured": [
        "condition",
        "defaults",
        "host",
        "options",
        "requirements",
        "schemes"
    ],
    "routes": {
        "product_show": {
            "path": "/products/{id}",
            "methods": {
                "restricted": true,
                "allowed": [
                    "GET"
                ]
            },
            "controller": {
                "status": "known",
                "identifier": "App\\Controller\\ProductController::show"
            }
        }
    },
    "aliases": {
        "product_view": {
            "target": "product_show",
            "target_registered": true
        }
    },
    "precedence": [
        "product_show"
    ]
}
```

Format (`change-guard.routes`, version `1`):

- `routes` is keyed by route name, sorted byte-wise. Each route records only its path, HTTP methods and controller.
- `methods` is `{"restricted": false}` for a route that accepts any method; otherwise `allowed` lists the declared methods upper-cased, deduplicated and sorted. HEAD is not added to GET routes; the comparator accounts for it (see [GET and HEAD](#get-and-head)).
- `controller` is `known` with a normalized identifier (`Class::method`, `Class`, `service.id::method` or `service.id`, without a leading backslash), `absent` when the route has no `_controller`, or `unsupported` with only the value's kind (`closure`, `object`, `array`, `scalar` or `string` for a malformed string), never the value itself.
- `aliases` is keyed by alias name, sorted byte-wise, with the target name and whether a route with that name is registered. Aliases are recorded as declared: an alias to another alias has `target_registered: false`, and the comparator resolves chains (see [Aliases](#aliases)).
- `precedence` lists route names in matching order (registration order adjusted by route priority).
- `not_captured` lists the route fields the snapshot never records: route defaults other than the controller, requirements, options, host, schemes and condition are never read, so they are not exported.

The output is UTF-8 JSON with unescaped slashes and a trailing newline; the same routes give the same bytes.

**Confidentiality.** The allowlist limits which fields are exported; it is not a secret scanner. Every captured field (route and alias names, paths, alias targets and controller identifiers) is normalized where applicable (methods upper-cased, controller identifiers without a leading backslash) but otherwise recorded as declared, and may contain internal or sensitive information, such as admin or debug endpoints, internal identifiers, or a literal value shaped like a class or service identifier. Treat snapshots as internal documents and review them before sharing or committing them.

## Route comparison

`RouteSnapshotJsonDecoder::decode()` reads a baseline snapshot and `RouteSnapshotComparator::compare()` compares it with the current snapshot. Both are private services in the bundle; the `change-guard:check` command uses them. The result is a `RouteComparisonReport` (namespace `ChangeGuard\Routing\Comparison`) with findings, notices and the limits of the comparison.

**Strict baseline.** The decoder accepts only format `change-guard.routes` version `1` (an integer) with exactly the shape the encoder writes. A member name repeated in the same object (compared after JSON unescaping, so `"a"` and `"\u0061"` are the same name), a missing or unexpected field, a wrong type, a JSON list where an object is expected, a `not_captured` list other than version 1's, a method list that is empty, not upper-cased, unsorted or duplicated, a controller status other than the exact strings `known`, `absent` and `unsupported`, an unknown unsupported kind, an unsafe controller identifier, a name recorded as both a route and an alias, a `target_registered` that disagrees with the routes, or a precedence list that is not exactly the route names is refused with an `InvalidRouteSnapshotException`. Its message names the offending location and the reason, never the value. Route and alias names, and unexpected keys, appear in the location as JSON strings (such as `routes."product_show".methods.allowed`), so quotes and control characters cannot distort the message. A duplicate member is reported first, at the first repeated name in document order; another format or version is then reported at `format` or `version` before the rest of the shape is checked. No comparison runs on a refused baseline.

| Rule | Severity | Reported when |
| --- | --- | --- |
| `ROUTE_001` | INFO | A route name that is neither a route nor an alias in the baseline appears as a route. |
| `ROUTE_002` | BREAKING | A baseline name, route or alias, that resolved to a route no longer resolves to any route. |
| `ROUTE_003` | WARNING | The path a name resolves to changed. |
| `ROUTE_004` | BREAKING | An HTTP method accepted in the baseline is no longer accepted, one finding per method; a route that accepted any method and becomes restricted gives one finding. |
| `ROUTE_005` | WARNING | A known controller identifier changed to another identifier or disappeared. |

Added aliases, added methods, a route that becomes unrestricted and a controller that becomes known give no finding. Findings and notices are sorted by name (byte order), then rule or code, then detail, so the same two snapshots always give the same report whatever the order of their entries. Numeric names such as `0` compare as names.

### Aliases

A name resolves by following alias targets until a route is reached; a missing target or a cycle makes it unresolvable. `target_registered: false` alone never gives a finding. A name that still resolves keeps name compatibility, even when it moved from route to alias or its alias now points to another route: the baseline and current target routes are then compared for `ROUTE_003` to `ROUTE_005`. Each pair of target routes is compared once: under the route's own name when it is still the same route, otherwise under a name that was a route in the baseline, otherwise under the first alias name in byte order.

### GET and HEAD

Methods follow the semantics of Symfony's default URL matchers: a route that accepts GET also accepts HEAD. Dropping HEAD while GET stays is not a removal; dropping GET while HEAD stays removes GET. An unrestricted route accepts every method; method order and case never matter.

### Notices

Changes the comparator cannot verify are reported as notices, never treated as compatible:

| Code | Reported when |
| --- | --- |
| `BASELINE_ALIAS_UNRESOLVED` | A baseline alias does not resolve in the baseline itself; it is not compared. |
| `CURRENT_ALIAS_UNRESOLVED` | An alias in the current snapshot does not resolve (missing target or cycle), once per alias, whether or not the baseline knew the name. A baseline name that resolved also gets its `ROUTE_002`; an alias that is new or already unresolved in the baseline gets no finding. |
| `CONTROLLER_UNVERIFIABLE` | A controller is recorded as `unsupported` on either side. |

### Known limits

Listed by `RouteComparisonReport::limitations()`: route precedence and shadowing, host, schemes, requirements, condition, defaults and options are not compared; GET/HEAD handling assumes Symfony's default matchers, so a custom matcher may differ; findings describe changes between recorded route contracts, not runtime or matching equivalence.

See the [v0.1 specification](docs/mvp.md) and [contribution guide](CONTRIBUTING.md).

Change Guard is not affiliated with or endorsed by Symfony.
