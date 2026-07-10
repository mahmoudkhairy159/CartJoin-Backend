# Research: BaseModule Audit

## R1 — Confirming the silent-swallow defect and its blast radius

**Decision**: Treat this as a confirmed, high-severity, repo-wide defect.

**Evidence**: `Modules/BaseModule/App/Repositories/CustomBaseRepository.php`
— `createOne()`, `updateOne()`, `deleteOne()` each catch `\Throwable $th`,
call `DB::rollBack()`, and `return false` with no logging call anywhere in
the `catch` block. `BaseService`'s corresponding methods
(`Modules/BaseModule/App/Services/BaseService.php`) throw a bare, untyped
`new \Exception(__('basemodule::app.{create,update,delete}-failed'))` when
the repository returns `false` — the original `\Throwable`'s message, class,
and stack trace are gone by this point; there is no way to recover them from
this exception.

Because `CustomBaseRepository` is the repository every module's own
`{Entity}Repository` extends unless it explicitly overrides `createOne()`/
`updateOne()`/`deleteOne()` (a minority of modules do, e.g. ones with complex
multi-table writes), this defect silently discards failure information across
the large majority of the codebase's create/update/delete operations.

**Rationale**: Laravel's default exception handling normally reports every
uncaught exception via `report()`, which routes to every configured log
channel (and any third-party integration like Sentry, if configured). By
catching and swallowing `\Throwable` before it ever escapes the repository
method, this code path bypasses that reporting entirely — the failure is not
merely handled gracefully, it is erased.

**Alternatives considered**: Re-throw the caught exception instead of
returning `false` — rejected; this would be a breaking behavior change for
every module currently relying on `BaseService`'s `false`→generic-exception
translation (different exception type, different message, callers currently
catching the generic `\Exception` would need updating). Logging and
preserving the existing `false` contract is the additive, zero-breaking-change
fix.

## R2 — Logging mechanism choice

**Decision**: Use Laravel's `report($th)` helper.

**Rationale**: `report()` is the same mechanism Laravel's own unhandled-
exception path uses — it automatically respects whatever log channels and
external integrations (e.g. Sentry) are already configured for the
application, without `CustomBaseRepository` needing to know about them
directly. This keeps BaseModule (a shared kernel with no business logic of
its own) decoupled from any specific logging/monitoring vendor.

**Alternatives considered**: A direct `Log::error($th->getMessage(), ['exception' => $th])`
call — rejected as strictly worse: it bypasses any exception-specific
reporting logic the app might configure (e.g. `Handler::register()`
custom reporting callbacks for certain exception types) and only appends a
message to the default log channel.

## R3 — Uniform logging vs. severity differentiation

**Decision**: Log every caught `\Throwable` uniformly via a single `report()`
call, with no attempt to distinguish "expected" (e.g. `ModelNotFoundException`
inside `updateOne()`/`deleteOne()` for a genuinely-missing ID) from
"unexpected" failures.

**Rationale**: Reliably distinguishing expected from unexpected failure
categories per-call-site would require either a broader design decision
(e.g. a whitelist of "safe to ignore" exception classes, which risks
re-introducing silent swallowing for the wrong cases) or per-module
overrides — both out of scope for a defect-closing audit. Uniform logging is
the smallest correct fix; a small amount of expected-failure log noise is an
acceptable trade-off against the alternative of an unbounded set of currently
silent unexpected failures.

**Alternatives considered**: Filter out `ModelNotFoundException` specifically
from logging — rejected for this pass; it would require this shared class
to import and special-case a specific exception type, adding coupling for a
minor log-noise reduction that isn't the actual problem being fixed.
