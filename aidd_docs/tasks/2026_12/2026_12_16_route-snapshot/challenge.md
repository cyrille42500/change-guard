# Challenge: Deterministic route snapshot capture and JSON encoding (issue #2)

## Round 1

Aim: give the comparator (#3) and the commands (#4) a trustworthy, byte-stable baseline of the application's route contracts that never leaks route secrets.

### Deal breakers

- None

### To decide

- An alias that points to another alias (`old` → `old2` → `a`) records `target_registered: false`, although Symfony resolves alias chains when generating URLs, evidence `/tmp/chal/t.php` output `"old": {"target": "old2", "target_registered": false}` → should the comparator (#3) resolve chains from the captured `aliases` map, or should the snapshot record the target kind (`route`, `alias`, `missing`) before the v1 format is relied on?

### Suggestions

- The collector depends on the `router` service, which only FrameworkBundle provides and which is a dev dependency here, evidence `config/services.php` `service('router')` → when #4 wires the collector into a command, document or guard the FrameworkBundle routing requirement.
- `RouteSnapshotCaptureTest` copies the kernel and exception-handler teardown of `BundleBootTest`, evidence `tests/Functional/RouteSnapshotCaptureTest.php` → extract a shared test trait when a third functional test appears.

### Holds

- Secret-looking values placed in defaults, host, schemes, condition and an alias deprecation message never reach the JSON (`no leak` on the hostile collection in `/tmp/chal/t.php`).
- Malformed controller strings (`App\Ctrl::run::x`, `foo bar`, `App\\Ctrl`, `::run`, `App\Ctrl::`, a URL, a trailing newline, `App\Ctrl:run`, empty) are all `unsupported` with kind `string`, never echoed.
- A route registered later with priority 5 comes first in `precedence`, matching `RouteCollection::all()`, while the `routes` map stays name-sorted.
- `composer check` at fe1f9d4 exits 0 (validator run: 44 tests, 156 assertions, PHPStan max clean); Symfony 7.4.27 passes tests and PHPStan on PHP 8.6.
