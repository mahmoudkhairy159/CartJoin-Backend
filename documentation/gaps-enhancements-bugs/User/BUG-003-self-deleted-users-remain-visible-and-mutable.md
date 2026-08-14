# [BUG] Self-deleted users remain visible and mutable

**Module:** User
**Category:** bug
**Severity:** medium
**Priority:** P1
**Status:** fixed
**Confidence:** high

**Location(s):**
- `Modules/User/App/Services/UserService.php:124-139`
- `Modules/User/App/Filters/UserFilter.php:98-106`
- `Modules/User/App/Repositories/UserRepository.php:55-64`
- `Modules/User/App/Http/Controllers/Tenant/UserController.php:81-89`

**Related code:**
- `Modules/User/App/Http/Controllers/Tenant/UserController.php:206-249`
- `Modules/Auth/App/Services/User/AuthService.php:220-244`
- `Modules/User/App/resources/Tenant/User/UserResource.php:16-36`

**Related documentation:**
- `documentation/workflows/user-management.md:81-92`
- `documentation/modules/user.md:310-318`

**Related specs:**
- `specs/029-user-audit/spec.md`

## Description

Self-delete only stamps `deleted_by_user_at`. That marker is an optional filter rather than a default lifecycle scope, and the Tenant controller does not even expose it in its filter allowlist. Normal list/show/update/toggle paths therefore continue to find the account. Tenant or platform operators can mutate it or toggle `is_active`, but Auth still rejects it because the deletion marker remains, producing a visible active-but-deleted “zombie” record.

## Evidence

- Self-delete leaves every other status field unchanged.
- `UserFilter::deletedByUser()` applies only when a caller explicitly supplies it.
- Tenant list filters omit `deletedByUser`; ownership/show/update/toggle queries add no deletion predicate.
- `toggleIsActive()` blindly flips the active flag on the found row.
- Auth independently rejects any non-null `deleted_by_user_at`, regardless of `is_active`.

## Expected behavior

Normal management queries exclude self-deleted users, or expose them only through an explicit restoration/retention view. Ordinary update/toggle operations cannot mutate a deleted account; platform restore is the single path that returns it to normal lifecycle state.

## Actual behavior

Deleted accounts remain in ordinary lists/details and accept status/profile writes that do not restore them, leaving contradictory lifecycle flags and confusing operators.

## Why it matters

Customer deletion intent is not represented consistently in operational surfaces. Tenant staff may act on retained PII, report successful activation that cannot permit login, or unknowingly modify a record awaiting restoration/privacy processing.

## Root cause

The custom deletion timestamp is treated as an optional reporting filter rather than a first-class lifecycle state enforced by repositories and mutation services.

## Reproduction / Failure scenario

1. A customer self-deletes; `deleted_by_user_at` is set while `is_active` remains 1.
2. A tenant admin lists or shows that customer and still receives the record.
3. The tenant admin toggles or updates it successfully.
4. Login remains rejected because Auth checks the deletion marker, despite the management surface reporting an active updated account.

## Suggested direction

Centralize an active-account lifecycle predicate for normal reads/writes, add a separately authorized deleted-account view, and make restore atomically re-establish all intended status/security fields. Define retention/anonymization separately from operational visibility.

## Tests required

- Self-deleted users are absent from ordinary Admin/Tenant lists and dropdowns.
- Show/update/toggle on a deleted user fails through normal routes.
- An explicitly authorized restoration view can find the record.
- Restore returns the account to one internally consistent state.

## Affected modules

- Auth, Reports, AuditLog, and privacy/retention workflows.

## Dependencies / Related findings

None identified.

## Recommendation

Fix before production — deletion and activation currently express contradictory account states.

## Acceptance criteria

- One centralized lifecycle rule governs normal reads and writes.
- Deleted records are visible only through an explicit authorized workflow.
- Generic status/profile mutations cannot create active-but-deleted rows.
- Restore and retention/anonymization behavior are documented and tested.

## Review status update

Fixed on 2026-08-14. Added `App\Scopes\NotSelfDeletedScope` (`app/Scopes/NotSelfDeletedScope.php`), a global scope excluding `deleted_by_user_at IS NOT NULL`, registered unconditionally in `User::booted()` — it applies to every guard (Admin/Tenant/User), unlike `ActiveScope` which special-cases admin/tenant. This centralizes the lifecycle rule at the model layer so it covers list, show, update, and toggle uniformly without touching each repository method individually. `UserRepository::restoreUserAccount()` is the one deliberate bypass (`->withoutGlobalScope(NotSelfDeletedScope::class)`), matching "deleted records are visible only through an explicit authorized workflow." Retention/anonymization behavior beyond restore was not in scope and remains undefined, as before.
