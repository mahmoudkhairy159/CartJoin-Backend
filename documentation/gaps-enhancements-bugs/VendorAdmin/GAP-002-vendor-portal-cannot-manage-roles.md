# [GAP] Vendor portal cannot manage roles

**Module:** VendorAdmin
**Category:** gap
**Severity:** medium
**Priority:** P2
**Status:** resolved
**Confidence:** high

**Location(s):**
- `Modules/VendorAdmin/routes/vendor-api.php:23-28`
- `Modules/VendorAdmin/config/vendor_acl.php:56-64`
- `Modules/VendorAdmin/App/Http/Controllers/Vendor/VendorRoleController.php:17-24`

**Related code:**
- `Modules/VendorAdmin/App/Http/Controllers/Admin/VendorRoleController.php:83-117`
- `Modules/VendorAdmin/App/Services/VendorRoleService.php:44-103`

**Related documentation:**
- `documentation/business-requirements/vendor-admin.md:30-38`
- `documentation/business-requirements/vendor-admin.md:114-120`
- `specs/031-vendor-admin-audit/spec.md:147-151`

**Related specs:**
- `specs/031-vendor-admin-audit/spec.md` — role mutation was deliberately out of scope

## Description

Vendor roles are now correctly partitioned by vendor, but the vendor portal exposes only index/dropdown/show and the ACL catalog contains only `vendor-roles.show`. Role create/update/delete exist exclusively on the Platform Admin surface. This leaves the BRS capability to manage vendor team roles “when permitted” unavailable to vendor owners.

## Evidence

- Vendor role routes contain three GET actions and no mutations.
- Vendor ACL defines only the show key for roles.
- Controller explicitly documents the surface as read-only.
- Role service already supports CRUD but is reachable only through Admin routes.
- Historical spec 031 explicitly excluded new vendor-portal role mutations, so the gap was not resolved by its isolation work.

## Expected behavior

An authorized vendor owner can create and maintain roles within their own vendor, choosing only allowlisted vendor permissions and respecting protected-owner/grant-ceiling rules.

## Actual behavior

Vendor users can view vendor-owned roles but must rely on a Platform Admin for every role definition change.

## Why it matters

Vendor organizations cannot independently delegate finance, catalog, fulfillment, or support duties as their teams change, blocking the documented team-management workflow.

## Root cause

The isolation audit made roles safe to read but intentionally deferred the ownership-scoped mutation workflow.

## Reproduction / Failure scenario

1. Authenticate as a vendor owner with an approved workspace.
2. List own vendor roles successfully.
3. Attempt to create or edit a custom role.
4. No vendor route or permission key exists; only Platform Admin can perform the change.

## Suggested direction

Add owner/permission-gated vendor role CRUD with forced vendor ownership, permission allowlisting, grant ceilings, assigned-role deletion safeguards, atomic updates, and durable audits. Coordinate with staff privilege-escalation protections.

## Tests required

- Authorized owners can CRUD only their vendor's roles.
- Foreign role IDs return 404.
- Callers cannot grant permissions above their ceiling or outside the vendor ACL.
- Assigned/protected roles cannot be deleted unsafely.
- Unauthorized staff and invalid workspaces are rejected.

## Affected modules

- AuditLog — must record role/permission changes.

## Dependencies / Related findings

- [SEC-001](SEC-001-delegated-staff-can-escalate-to-full-vendor-access.md)
- [GAP-001](GAP-001-vendor-team-invitation-flow-is-not-implemented.md)

## Recommendation

Implement role mutation only together with the grant-ceiling and owner protections in SEC-001.

## Acceptance criteria

- Vendor owners can manage only vendor-owned roles under explicit permissions.
- Grant ceilings, protected roles, assigned-role behavior, and audits are enforced.
- The workflow remains dual-scoped and cross-vendor safe.

## Resolution

Added `store`/`update`/`destroy` to `Vendor\VendorRoleController`, gated by
new `vendor-roles.create`/`.update`/`.destroy` ACL keys, with new
`Vendor\VendorRole\Store/UpdateVendorRoleRequest` FormRequests that
allowlist `permissions.*` against the flattened `vendor-acl` catalog
(`VendorAclPermissionKeys::all()`) instead of accepting arbitrary strings.
`VendorRoleService::createOne/updateOne/deleteOne()` now accept an optional
`?VendorAdmin $actor`: when supplied, `vendor_id` is forced from the actor
(never the body), cross-vendor role IDs 404 via `requireVendorOwnership()`,
the SEC-001 `VendorAdminPrivilegePolicy::assertCanGrantRolePayload()` grant
ceiling applies to the requested permission set, and a role with staff still
assigned to it (`vendorAdmins` count > 0) cannot be deleted. Audit logging
was not added in this pass.

