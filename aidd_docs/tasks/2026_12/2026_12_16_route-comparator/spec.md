---
status: draft
---

# Route snapshot comparison

## Target

Given a trusted baseline route snapshot (format `change-guard.routes` version 1) and the current one, Change Guard returns a deterministic report that classifies each detected route contract change under ROUTE_001 to ROUTE_005 with its severity, and states explicitly what it could not verify.

## Hard constraints

- A baseline is accepted only when it is exactly format `change-guard.routes` version `1` with the v1 shape; any other format, version, missing or unexpected field, wrong type, unnormalized method list, unknown controller status or kind, name recorded as both a route and an alias, `target_registered` that disagrees with the routes, or precedence list that is not exactly the route names is refused with an error that names the offending location, and no comparison runs.
- ROUTE_001 (INFO): a route name absent from the baseline, as a route or an alias, appears as a route.
- ROUTE_002 (BREAKING): a baseline name, route or alias, that resolved to a route in the baseline no longer resolves to any route in the current snapshot.
- ROUTE_003 (WARNING): the path a name resolves to changes.
- ROUTE_004 (BREAKING): an HTTP method accepted in the baseline is no longer accepted, including a route that becomes restricted after accepting any method.
- ROUTE_005 (WARNING): a known controller identifier changes to another identifier or disappears.
- A name resolves by following alias targets until a route is reached; a missing target or a cycle makes it unresolvable. `target_registered: false` alone never makes a finding.
- A name that still resolves keeps name compatibility, even when it moved from route to alias or its alias now points elsewhere; the baseline and current target routes are then compared for ROUTE_003 to ROUTE_005 under that name, and a pair of target routes already compared under another name is not reported twice.
- Methods follow Symfony's matching semantics: an unrestricted route accepts every method, order and case never matter, and a route that accepts GET also accepts HEAD; dropping HEAD while GET stays is not a removal, dropping GET while HEAD stays is.
- A change the comparator cannot verify (a controller recorded as unsupported on either side, an alias that was already unresolvable in the baseline, an alias that is unresolvable in the current snapshot) is reported as a notice, never silently treated as compatible.
- The report lists the limits it never verifies: route precedence and shadowing, host, schemes, requirements, condition, defaults and options, and matchers that do not follow Symfony's default GET/HEAD semantics.
- The same two snapshots always give the same report, in a fixed order by name, rule and detail, whatever the order of their entries; numeric route names compare as names.
- The comparison is independent of console rendering and runs unchanged on PHP 8.4 / Symfony 7.4 and PHP 8.6 / Symfony 8.2.

## Non-goals

- Console commands, exit codes, file reading and report rendering (issue #4).
- Changing snapshot format v1.
- Rules on precedence, host, schemes, requirements or other fields the snapshot does not capture.
- A finding for added aliases, added methods, a route that becomes unrestricted, or a controller that becomes known.

## Done-when

- Two identical snapshots give an empty findings list.
- A new route gives one ROUTE_001 INFO; a removed route name with no alias gives one ROUTE_002 BREAKING; a removed route whose name is now an alias to an existing route gives no ROUTE_002, and differences between the old route and the alias target are reported under that name.
- A changed path gives ROUTE_003; a changed known controller gives ROUTE_005; a controller that becomes unsupported gives a notice, not ROUTE_005.
- Removing POST from `GET, POST` gives ROUTE_004; adding a method gives nothing; going from unrestricted to `GET` gives ROUTE_004; going from `GET, HEAD` to `GET` gives nothing; going from `GET` to `HEAD` gives ROUTE_004 for GET.
- A baseline alias reached through a multi-hop chain stays compatible while the chain resolves; a dangling or cyclic current chain gives ROUTE_002 and a notice; an alias already dangling in the baseline gives a notice only.
- Comparing snapshots whose entries were built in different orders gives byte-identical reports; numeric route names such as `0` are compared correctly.
- A baseline with version 2, an unknown field, a lower-case method, an empty method list, a precedence list missing a route, or invalid JSON is refused with an error naming the location.

## Context

- docs/mvp.md (v0.1 Route Contract Guard)
- https://github.com/cyrille42500/change-guard/issues/3
- PR 9 review decision: keep the v1 alias shape; the comparator resolves alias chains itself.
- Symfony `UrlMatcher` and `CompiledUrlMatcherTrait` treat a HEAD request as matching routes that accept GET.
