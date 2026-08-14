# [BUG] Update endpoints report success after persistence failure

**Module:** User
**Category:** bug
**Severity:** medium
**Priority:** P1
**Status:** fixed (resolved differently than proposed)
**Confidence:** high

**Location(s):**
- `Modules/User/App/Services/UserService.php:67-70`
- `Modules/User/App/Http/Controllers/User/UserController.php:125-145`
- `Modules/User/App/Http/Controllers/Admin/UserController.php:150-161`
- `Modules/BaseModule/App/Http/Controllers/BaseController.php:168-176`

**Related code:**
- `Modules/BaseModule/App/Repositories/CustomBaseRepository.php:103-128`
- `Modules/User/App/Http/Controllers/Tenant/UserController.php:217-225`
- `Modules/User/App/Observers/UserObserver.php:26-42`

**Related documentation:**
- `documentation/workflows/customer-management.md:26-35`
- `documentation/modules/user.md:182-189`

**Related specs:**
- `specs/029-user-audit/spec.md`

## Description

The repository converts any update exception—including database constraint and storage failures—into `false`, and `UserService::updateOne()` preserves that result. Customer, Admin, and inherited Tenant update handlers ignore it and return success. The customer path then reloads the unchanged row and wraps it in a 200 response.

## Evidence

- `CustomBaseRepository::updateOne()` rolls back and returns `false` on `Throwable`.
- `UserService::updateOne()` returns that boolean without translating failure.
- The self-service and Admin controllers do not inspect the return value.
- Tenant update delegates to `BaseController::handleUpdate()`, which also ignores the result.
- A normalized-phone composite unique collision is one concrete repository exception that validation can miss because normalization occurs after raw phone validation.

## Expected behavior

An update response is successful only after persistence commits. Known conflicts return a stable 422/409-style project envelope; unexpected failures return 500 and remain observable.

## Actual behavior

The API can return 200 and a success message while the repository has rolled back and reported the exception internally.

## Why it matters

Clients discard edits or display false confirmation, retries become unpredictable, and operational errors are hidden behind successful API metrics.

## Root cause

Repository/service/controller failure contracts disagree: the repository uses a boolean sentinel, while callers assume failure will throw.

## Reproduction / Failure scenario

1. Arrange an update that violates a database constraint after request validation (for example, a phone value that normalizes to an existing tenant phone).
2. The repository catches the database exception, rolls back, and returns `false`.
3. The controller ignores `false` and returns HTTP 200/success.
4. Reload the row and observe that the submitted change was not stored.

## Suggested direction

Adopt one failure contract: throw typed domain/conflict exceptions or require every caller to handle a result object. Map known uniqueness failures to the validation envelope and never emit success before confirming commit.

## Tests required

- Customer, Admin, and Tenant update responses fail when repository persistence fails.
- Normalized identity conflicts return a stable non-success envelope.
- No success message/resource is emitted after rollback.
- Unexpected failures remain logged and return 500 without leaking internal details.

## Affected modules

- BaseModule supplies the inherited update helper and repository behavior.

## Dependencies / Related findings

- [DATA-003](DATA-003-avatar-replacement-is-not-transactional-with-storage.md)

## Recommendation

Fix before production — API success must be coupled to committed persistence.

## Acceptance criteria

- All three User update surfaces share an explicit failure contract.
- Repository rollback cannot produce a 2xx success response.
- Known conflicts receive deterministic client-actionable errors.
- Regression tests force and assert representative persistence failures.

## Review status update

Fixed on 2026-08-14, resolved differently than proposed (fixed at the User-module service boundary rather than redesigning `CustomBaseRepository`'s shared boolean-sentinel contract, which is used project-wide beyond this module). `UserService::updateOne()` (`Modules/User/App/Services/UserService.php`) now throws when `UserRepository::updateOne()` returns `false`, instead of returning that `false` silently. All three update surfaces already wrap their call in `try/catch (Exception $e)` — self-service `UserController::update()`, Admin `UserController::update()`, and Tenant's inherited `BaseController::handleUpdate()` — so the thrown exception now reaches those existing handlers and produces a non-success response (404 via `ModelNotFoundException`/"not found" messages, 500 otherwise) instead of a false 200. The underlying `CustomBaseRepository::updateOne()` boolean-sentinel-on-exception behavior is unchanged for other modules — a full failure-contract redesign there was out of scope for this module-level fix.
