# BaseModule — Audit

> **Status**: Draft
> **Spec Type**: AUDIT
> **Phase**: Finance (Tier 8, per `specs/SPEC-KIT-BACKLOG.md`) — placed here as the closest thematic slot per the tier grouping; BaseModule itself is infrastructure, not finance-domain
> **Feature ID**: 055
> **Module**: `Modules/BaseModule/`

## Overview

BaseModule is the abstract shared kernel every feature module extends — base
Service/Controller/FormRequest/Repository/Export classes that encode the
project's CRUD, validation-error-envelope, and file-upload conventions once,
so every other module inherits them for free. It has no models, routes, or
migrations of its own and is never deployed as a standalone feature.

## Problem / Current State

`Modules/BaseModule/` matches its own documentation closely: `BaseServiceInterface`/
`BaseService` (CRUD + import/export contract with fail-fast `BadMethodCallException`
guards for unoverridden methods), `BaseController` (`handle*()` CRUD bodies with
overridable hooks), `BaseFormRequest` (the mandatory `failedValidation()` → 422
envelope override, correctly implemented at the base level), `CustomBaseRepository`
(file-upload-aware CRUD extending Prettus `BaseRepository`), and `BaseExportFile`.
`LocaleEnum` is a fully compliant reference enum (all six standard helpers).
`strict_types=1` is declared in every file. This part of the module needed no
fixes.

**Confirmed defect — silent exception swallowing in the shared repository,
repo-wide blast radius.** `CustomBaseRepository::createOne()`, `updateOne()`,
and `deleteOne()` each wrap their transaction body in
`try { DB::beginTransaction(); ...; DB::commit(); } catch (\Throwable $th) {
DB::rollBack(); return false; }`. The caught `\Throwable` is never logged,
never reported, and never re-thrown — it is discarded entirely. Because the
exception is swallowed before it can reach Laravel's exception handler, it
never appears in logs, Sentry, or any other observability channel. `BaseService`
then converts the resulting `false` into a bare, untyped `new
\Exception(__('basemodule::app.create-failed'))` (equivalent for update/delete) —
a generic message with zero information about what actually failed: a unique
constraint violation, a foreign key violation, a completely unrelated
`TypeError` in an observer, or a genuine business-logic no-op all look
identical to the caller and leave zero trace anywhere. Since every module's
`Service`/`Repository` pair uses this base unless it explicitly overrides the
CRUD methods (the large majority do not), this is a single shared-kernel
defect with a repo-wide blast radius — directly analogous to the
`ResolvesTenantContext` shared-trait bug already fixed once, at the shared
level, in `047-shipping-audit`.

## Outcome

`CustomBaseRepository::createOne()`/`updateOne()`/`deleteOne()` log the
caught `\Throwable` (message, exception class, and stack trace) via Laravel's
standard `report()`/`Log::error()` mechanism before rolling back and returning
`false` — preserving the existing `false`-on-failure / generic-exception
contract every module already depends on (zero breaking change to any
consumer), but making every currently-silent failure observable for the first
time.

## Actors & Scopes

BaseModule has no HTTP surface, guards, or ACL of its own — it is consumed
internally by every other module's own Controller/Service/Repository layer.
No actor/scope table applies.

## User Stories

- As a **developer maintaining any feature module**, I want a failed create/update/delete to leave a traceable log entry, so that a silent `false` doesn't force me to add print-debugging just to find out what actually went wrong.
- As a **Platform Admin investigating a support ticket** ("my product update silently failed"), I want the underlying error to exist in logs somewhere, so that diagnosis doesn't require reproducing the bug locally with a debugger attached.

## Functional Requirements

### Observable Failure Logging

**REQ-055-001**: `CustomBaseRepository::createOne()`, `updateOne()`, and
`deleteOne()` log the caught `\Throwable`'s message, class, and file/line via
`report($th)` (Laravel's standard exception-reporting path, which routes to
every configured log channel) before rolling back the transaction and
returning `false`.
- Acceptance: Deliberately triggering a DB-level failure (e.g. a duplicate
  unique-key insert) during `createOne()` results in the transaction rolling
  back, the method returning `false` exactly as before, **and** a log entry
  containing the real exception detail existing in `storage/logs/laravel.log`
  (or the configured channel).

**REQ-055-002**: The existing `false`-return / generic-exception contract
(`BaseService` throwing `basemodule::app.{create,update,delete}-failed` when
the repository returns `false`) is unchanged — this is a pure additive
observability fix, not a behavior or API contract change.
- Acceptance: Every existing module consuming `BaseService`'s default CRUD
  methods continues to receive the exact same return values and exception
  messages as before; only the presence of a log entry is new.

## Compliance Gaps

| Gap | Source | Severity |
|---|---|---|
| `CustomBaseRepository::createOne()`/`updateOne()`/`deleteOne()` catch `\Throwable` and discard it with no logging — repo-wide, since nearly every module's create/update/delete flows through this shared base unless overridden | Constitution Principle VII (Observability & Testability) | **High** |

## Success Criteria

- A failed create/update/delete operation anywhere in the codebase that
  routes through the shared base repository leaves a diagnosable log trace.
- No existing module's create/update/delete return values, thrown exception
  types, or HTTP response shapes change as a result of this fix.

## Tenant Isolation Rules

N/A — BaseModule has no tenant-scoped data of its own; it is a shared code
kernel, not a data-owning module.

## Key Entities

BaseModule owns no models/tables. Not applicable.

## Reference Modules

- `Shipping` (`047-shipping-audit`) — precedent for fixing a shared,
  repo-wide-consumed piece of code (`ResolvesTenantContext`) at its single
  source rather than patching every individual consumer.

## Documentation Sources

- `documentation/modules/base-module.md`
- `.specify/memory/constitution.md` (Principle VII)
- `Modules/BaseModule/App/Repositories/CustomBaseRepository.php` (actual code — source of the confirmed defect; the doc does not mention this failure-handling behavior at all)

## Edge Cases

- A transient/expected failure (e.g. `findOrFail()` throwing
  `ModelNotFoundException` inside `updateOne()`/`deleteOne()` for an ID that
  genuinely doesn't exist) — still logged like any other caught `\Throwable`;
  this is an intentional trade-off (log noise for genuinely-missing records)
  in favor of never silently losing a real bug. No filtering by exception
  type is introduced, since distinguishing "expected" from "unexpected"
  failures reliably would require a broader design decision out of scope for
  this defect fix.
- A module that already overrides `createOne()`/`updateOne()`/`deleteOne()`
  entirely (bypassing `CustomBaseRepository`'s default implementation) is
  unaffected by this fix — the fix only touches the shared base's own method
  bodies.

## Assumptions

- Logging via `report($th)` (rather than a custom logging call) is the
  correct mechanism, since it automatically respects the app's already-
  configured log channels/handlers (e.g. Sentry integration if present)
  without this module needing to know about them.
- Distinguishing "expected" (e.g. not-found) from "unexpected" failures for
  differentiated log severity is explicitly out of scope — see Edge Cases;
  logging every caught `\Throwable` uniformly is the smallest correct fix.

## Dependencies

- **Requires**: None.
- **Enables**: Every future and existing module benefits automatically —
  no other module needs its own code changed for this fix to take effect,
  since none override `CustomBaseRepository`'s CRUD bodies in a way that
  would bypass the new logging (confirmed no module needs a corresponding
  fix, unlike `047`'s trait fix which had per-module non-code implications
  for Vendor-guard resolution).

## Out of Scope

- Adding severity-based log filtering (e.g. `warning` for not-found,
  `error` for everything else) — a single uniform `report()` call is the
  smallest correct fix (see Assumptions).
- Any change to `BaseService`, `BaseController`, `BaseFormRequest`, or
  `BaseExportFile` — all confirmed correct as-is.
- Adding logging to modules that already bypass `CustomBaseRepository`'s
  default CRUD methods — not affected by, and not in scope for, this fix.

## Clarifications

_(none — the fix is a single, unambiguous additive logging call; no open
decision required a `/speckit.clarify` question)_
