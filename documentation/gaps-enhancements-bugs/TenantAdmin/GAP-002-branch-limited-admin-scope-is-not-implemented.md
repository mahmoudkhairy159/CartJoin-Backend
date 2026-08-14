# [GAP] Branch-limited tenant-admin scope is not implemented

**Module:** TenantAdmin
**Category:** gap
**Severity:** medium
**Priority:** P2
**Status:** open — deferred to spec-kit pipeline (reviewed 2026-08-14; requires a new admin-to-branch assignment data model, a shared cross-module branch-scope contract, and downstream enforcement in Inventory/Order/Shipping/Reports — not a contained refactor)
**Confidence:** high

**Location(s):**
- `Modules/TenantAdmin/Database/migrations/2025_02_13_092951_create_tenant_admin_migration.php:14-45`
- `Modules/TenantAdmin/config/tenant_acl.php`
- `Modules/TenantAdmin/App/Models/TenantAdmin.php:36-61`

**Related code:**
- `Modules/Tenant/App/Models/TenantBranch.php`
- `Modules/Tenant/routes/tenant-api.php`
- `Modules/TenantAdmin/App/Http/Middleware/CheckPermission.php`

**Related documentation:**
- `documentation/business-requirements/tenant-admin.md:20-26`
- `documentation/business-requirements/tenant-admin.md:96-109`
- `documentation/business-requirements/warehouse-manager.md`
- `documentation/modules/inventory.md:294`

**Related specs:**
- `specs/028-tenant-admin-audit/spec.md` — does not model branch assignments
- `specs/049-inventory-audit/spec.md` — defers branch-level stock grants, but not the actor-scope requirement

## Description

The Tenant Admin BRS requires staff optionally limited to assigned branches and mandates that branch-limited staff manage only those branches and related fulfillment data. No TenantAdmin schema, relation, request, role attribute, context service, or middleware records an admin-to-branch assignment. Authorization stops at action-level ACL keys.

## Evidence

- `tenant_admins` contains tenant and role IDs but no branch assignment.
- The TenantAdmin model has tenant/role/profile/address/token relations and no branches relation.
- Repository-wide search found no tenant-admin-to-branch pivot, assignment service, or branch IDs on the staff actor.
- `CheckPermission` evaluates only string permission keys.
- The BRS explicitly scopes branches and inventory to assigned branches.
- Inventory documentation defers branch-level stock topology, but does not supply an alternative for the broader staff access rule.

## Expected behavior

A tenant can mark staff as all-branches or assign one/more branches. Downstream branch, fulfillment, inventory-location, order, and report operations consume one shared branch-scope contract and fail closed outside it.

## Actual behavior

Tenant staff are tenant-wide once they hold an action permission; the application cannot represent or enforce an assigned-branch boundary.

## Why it matters

Warehouse and operations roles receive visibility and mutation power across every branch in the tenant, preventing least-privilege deployment for multi-branch businesses.

## Root cause

RBAC models actions only. The branch dimension from actor requirements was never added to identity/context infrastructure.

## Reproduction / Failure scenario

1. Create a tenant with Cairo and Alexandria branches.
2. Create a warehouse manager intended for Cairo only.
3. There is no field or endpoint to assign Cairo.
4. Granting branch/inventory action permissions necessarily applies tenant-wide.

## Suggested direction

Define an explicit all-branches versus assigned-branches model owned by TenantAdmin, expose tenant-owner assignment APIs, and provide a reusable branch-scope resolver for downstream modules. Sequence stock-location enforcement with Inventory's planned branch phase while protecting existing branch operations immediately.

## Tests required

- Assigned staff can access their branch and receive 404 for another branch.
- All-branches staff retain tenant-wide access.
- Assignment IDs must belong to the current tenant.
- Downstream inventory/fulfillment/report filters consume the same contract.
- Jobs preserve actor/branch scope where actor-scoped work is queued.

## Affected modules

- Tenant — owns branches.
- Inventory, Order, Shipping, Reports, Dashboard — consume branch-scoped operational data.

## Dependencies / Related findings

- [GAP-001](GAP-001-tenant-owners-cannot-manage-roles.md)

## Recommendation

Plan before multi-branch tenant operations are released; action-only RBAC cannot satisfy the documented warehouse/branch boundary.

## Acceptance criteria

- TenantAdmin identity can represent all-branches or a validated assigned set.
- One shared contract exposes allowed branch IDs without trusting request input.
- Branch-scoped modules fail closed outside the assignment.
- Cross-tenant branch assignment is impossible at validation and database layers.

