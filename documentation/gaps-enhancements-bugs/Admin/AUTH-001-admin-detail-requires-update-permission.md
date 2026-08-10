# [AUTH] Admin detail requires update permission

**Module:** Admin
**Category:** auth
**Severity:** medium
**Priority:** P1
**Status:** resolved
**Confidence:** high

**Location(s):**
- `Modules/Admin/App/Http/Controllers/AdminController.php:31-38`
- `Modules/Admin/App/Http/Controllers/AdminController.php:126-132`

**Related code:**
- `Modules/Admin/routes/admin-api.php:41-48`
- `Modules/Admin/config/acl.php:26-45`

**Related documentation:**
- `.specify/memory/constitution.md:73-84`
- `documentation/modules/admin.md:303-312`

**Related specs:**
- `specs/025-admin-audit/spec.md` — states every action has one permission entry but leaves this overlap live

## Description

The constructor applies `permission:admins.show` to `show`, then also applies `permission:admins.update` to the same method. Laravel executes both middleware checks, so a read-only administrator cannot fetch a detail record despite holding the catalog's show capability.

## Evidence

- The show middleware covers `index` and `show`.
- The update middleware covers `update` and `show`.
- The ACL catalog declares `admins.show` and `admins.update` as separate permissions.
- The detail method contains no mutation that would justify update permission.

## Expected behavior

`GET /admins/{id}` requires `admins.show`; `PUT /admins/{id}` requires `admins.update`. A role may be read-only without inheriting write authority.

## Actual behavior

The detail endpoint effectively requires both show and update.

## Why it matters

Least-privilege support/audit roles receive unexpected 403 responses and may be granted unnecessary update power as a workaround.

## Root cause

`show` was accidentally included in the update middleware's method list.

## Reproduction / Failure scenario

1. Create a custom role containing `admins.show` but not `admins.update`.
2. Authenticate as an admin with that role.
3. List admins successfully.
4. Request one admin's detail and receive 403.

## Suggested direction

Restrict update middleware to `update` and add route-level regression tests for show-only and update-only roles.

## Tests required

- `admins.show` alone permits index and detail.
- `admins.update` without show does not grant read access unless explicitly designed.
- Update still requires `admins.update`.

## Dependencies / Related findings

None identified.

## Recommendation

Fix before production — restore the declared least-privilege split.

## Acceptance criteria

- Detail requires exactly the documented read capability.
- Read-only roles never need write permission to inspect records.
- Middleware contract tests cover each Admin action independently.
