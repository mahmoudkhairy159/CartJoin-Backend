# [GAP] Vendor-team invitation flow is not implemented

**Module:** VendorAdmin
**Category:** gap
**Severity:** high
**Priority:** P1
**Status:** resolved
**Confidence:** high

**Location(s):**
- `Modules/VendorAdmin/Database/migrations/2026_06_20_303100_create_vendor_admin_invites_table.php:11-31`
- `Modules/VendorAdmin/App/Models/VendorAdminInvite.php:15-50`
- `Modules/VendorAdmin/routes/vendor-api.php:8-33`

**Related code:**
- `Modules/VendorAdmin/App/Http/Requests/Vendor/VendorAdmin/StoreVendorAdminRequest.php:29-37`
- `Modules/VendorAdmin/App/Http/Controllers/Vendor/VendorAdminController.php:128-139`

**Related documentation:**
- `documentation/business-requirements/vendor-admin.md:30-38`
- `documentation/business-requirements/vendor-admin.md:114-120`
- `documentation/modules/vendor-admin.md:433-437`

**Related specs:**
- `specs/031-vendor-admin-audit/spec.md`

## Description

The module contains an invitation table, model, and filter with hashed-token and expiry fields, but has no invitation service/contract, controller, route, notification, acceptance, cancellation, resend, or cleanup path. Team creation instead requires the managing vendor admin to choose and submit the new staff member's password.

## Evidence

- Schema/model represent token hash, expiry, acceptance, vendor, role, and inviter.
- The complete vendor route group has staff CRUD/import/export, role reads, and permission reads only.
- Repository search finds no operational consumer of `VendorAdminInvite` beyond its model/filter/migration.
- Direct staff Store requires a password selected by the caller.
- Canonical module documentation explicitly leaves invite acceptance unchecked.

## Expected behavior

Authorized managers invite an email to a vendor/role; the recipient receives an expiring, single-use link, verifies control of the address, chooses their own compliant password, and activates the account. Resend/revoke/expiry/duplicate behavior is auditable and scoped.

## Actual behavior

The dormant invitation data model is unreachable, and managers must directly provision credentials for active staff accounts.

## Why it matters

Managers learn or transmit employee passwords, onboarding has no proof of email control, stale invitations cannot be governed, and the documented team-invite workflow cannot be completed.

## Root cause

Invitation persistence was scaffolded without the application workflow and the direct-create path became the only onboarding mechanism.

## Reproduction / Failure scenario

1. Attempt to invite a vendor team member through the vendor API.
2. No invite endpoint exists.
3. Use staff Store instead; it requires the manager to submit the employee's password.
4. The account is created directly without recipient acceptance or one-time activation.

## Suggested direction

Implement a vendor-scoped invitation state machine with hashed tokens, short expiry, single use, resend/revoke, role ownership validation, recipient-set password, activation, notifications, rate limits, and durable audits. Keep direct creation Platform Admin-only if still required.

## Tests required

- Invite, resend, revoke, expiry, duplicate, and single-use acceptance behavior.
- Wrong-vendor/wrong-workspace requests return 404 and foreign roles are rejected.
- Tokens are stored only as hashes and never logged or returned after creation.
- Acceptance creates exactly one active staff account with a recipient-chosen compliant password.
- Concurrent acceptance is idempotent.

## Affected modules

- Auth — should own or integrate secure activation/password establishment.
- Notification — delivers invitations and lifecycle notices.
- AuditLog — records invite and role assignment events.

## Dependencies / Related findings

- [SEC-001](SEC-001-delegated-staff-can-escalate-to-full-vendor-access.md)
- [SEC-003](SEC-003-import-bypasses-the-staff-password-policy.md)

## Recommendation

Use invitation-based onboarding before exposing team creation to delegated vendor staff.

## Acceptance criteria

- Vendor team onboarding no longer requires a manager to know the recipient's password.
- Invitation tokens are scoped, hashed, expiring, single-use, rate-limited, and auditable.
- Acceptance validates vendor-owned role and creates one correctly scoped account.

## Resolution

Implemented the invitation workflow on top of the existing
`vendor_admin_invites` schema/model/filter: `VendorAdminInviteService`
(invite/resend/revoke/accept), `VendorAdminInviteController` (vendor-api
guard; `accept` is the only unauthenticated action), new
`vendor-staff/invites` routes, `VendorAdminInviteNotification` (mailed to the
invited address, never to a model), and `AcceptVendorAdminInviteRequest`
(recipient supplies name + a `VendorAdminPasswordRules`-compliant password —
never seen by the inviting manager). Tokens are 64-char random strings;
only `hash('sha256', $token)` is persisted (deterministic for lookup, never
reversible) and the plaintext token exists only in-memory for the one email
send. `expires_at` (7 days) / `accepted_at` / a newly added `revoked_at`
column drive pending/expired/accepted/revoked state; `accept()` uses
`lockForUpdate()` for idempotent concurrent acceptance. Invited roles go
through `VendorAdminPrivilegePolicy::assertCanAssignRole()` (SEC-001 grant
ceiling). Rate-limiting on the invite/resend endpoints was not added in this
pass.

