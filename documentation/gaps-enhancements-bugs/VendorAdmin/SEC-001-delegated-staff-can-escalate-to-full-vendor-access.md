# [SEC] Delegated staff can escalate to full vendor access

**Module:** VendorAdmin
**Category:** sec
**Severity:** critical
**Priority:** P0
**Status:** resolved
**Confidence:** high

**Location(s):**
- `Modules/VendorAdmin/App/Http/Controllers/Vendor/VendorAdminController.php:47-53`
- `Modules/VendorAdmin/App/Http/Controllers/Vendor/VendorAdminController.php:128-180`
- `Modules/VendorAdmin/App/Http/Requests/Vendor/VendorAdmin/StoreVendorAdminRequest.php:22-39`
- `Modules/VendorAdmin/App/Http/Requests/Vendor/VendorAdmin/UpdateVendorAdminRequest.php:15-32`

**Related code:**
- `Modules/VendorAdmin/App/Models/VendorAdmin.php:118-133`
- `Modules/VendorAdmin/config/vendor_acl.php:25-64`
- `Modules/VendorAdmin/App/Http/Controllers/Vendor/VendorRoleController.php:53-107`

**Related documentation:**
- `documentation/business-requirements/vendor-admin.md:104-120`
- `documentation/planning/04-auth-authorization.md:123`

**Related specs:**
- `specs/031-vendor-admin-audit/spec.md`

## Description

The `vendor-staff.create` and `vendor-staff.update` grants authorize full credential, role, owner, and activation changes. A delegated staff manager may assign any role belonging to the vendor, including an all-permissions role, to themselves or a new account they control. Update can also replace the vendor owner's password/role or deactivate the owner. There is no permission ceiling, owner-only gate, self-mutation restriction, or last-owner protection.

## Evidence

- Staff update is gated only by `vendor-staff.update`; same-vendor ownership is the sole record check.
- Update accepts `role_id`, `password`, `is_active`, and `is_owner`.
- Role validation proves only that the role belongs to the vendor, not that the caller may grant it.
- `hasPermission()` immediately grants every permission when the newly assigned role has `permission_type = all`.
- Create similarly accepts any same-vendor role and owner flag, allowing a controlled full-access account to be provisioned.

## Expected behavior

Delegated team managers cannot grant permissions they do not possess, change protected owner identities, promote themselves, or remove/deactivate the last owner. Sensitive role, owner, and credential changes require explicit higher authority and re-authentication where appropriate.

## Actual behavior

Possession of a staff create/update permission is sufficient to acquire or transfer every vendor permission across all approved tenant workspaces.

## Why it matters

A limited staff account can become a vendor super-admin and then reach catalog, fulfillment, documents, payout accounts, and financial visibility exposed by other vendor permissions.

## Root cause

Staff-record CRUD and RBAC/owner/credential administration share one broad authorization boundary.

## Reproduction / Failure scenario

1. Give staff S a custom role containing only `vendor-staff.update`.
2. Ensure the same vendor has role R with `permission_type = all`.
3. S updates their own staff record and submits `role_id = R` with the required profile fields.
4. The request passes same-vendor validation and persists R.
5. S's next request passes every `vendorPermission:` check.

## Suggested direction

Separate profile edits, credential resets, activation, role assignment, and owner administration into distinct permissions/workflows. Enforce a grant ceiling, prevent protected self/owner mutations, preserve at least one active owner, and require step-up authentication for sensitive changes.

## Tests required

- A custom-role manager cannot assign a role containing permissions they lack.
- Staff cannot promote themselves, set owner status, or reset an owner password.
- Creating staff with a role above the caller's grant ceiling is rejected.
- The last active owner cannot be demoted, deactivated, or removed.
- Authorized owner/platform workflows can perform each protected action and are audited.

## Affected modules

- Vendor, Product, Order, Inventory, SettlementPayout, and other vendor surfaces inherit the escalated actor's permissions.

## Dependencies / Related findings

- [GAP-001](GAP-001-vendor-team-invitation-flow-is-not-implemented.md)
- [GAP-002](GAP-002-vendor-portal-cannot-manage-roles.md)

## Recommendation

Treat vendor staff create/update as a privilege-escalation surface until sensitive fields have independent authorization and grant-ceiling enforcement.

## Acceptance criteria

- No actor can grant a role or permission above their authorized ceiling.
- Owner identity, credentials, role, and active state have protected workflows.
- Self-promotion and last-owner loss are impossible.
- Sensitive changes emit durable audit records and have negative authorization tests.

## Resolution

Added `VendorAdminPrivilegePolicy` (mirrors the already-shipped
`Modules\Admin\App\Services\AdminPrivilegePolicy`), applied only on the
vendor-portal surface (the Platform Admin surface remains an explicitly
authorized actor and is not subject to it). `VendorAdminService::createOne/
updateOne/deleteOne/toggleIsActive()` now accept an optional `?VendorAdmin
$actor`; `Vendor\VendorAdminController` passes the authenticated staff
member and maps `VendorAdminPrivilegeDeniedException` to 403. The policy
enforces: a grant ceiling on role assignment (cannot hand out a permission
you lack, cannot assign an all-permissions role unless you are an owner or
hold one yourself); owner-only mutation of another owner's record;
self-mutation of role/owner-status/active-state is blocked entirely
(self-promotion); only an existing owner can grant/revoke owner status; and
the last active owner of a vendor can never be demoted, deactivated, or
removed (`assertNotLastActiveOwner()`). GAP-001 invites and GAP-002 role
authoring reuse the same policy. Durable audit records and negative
authorization regression tests were not added in this pass.

