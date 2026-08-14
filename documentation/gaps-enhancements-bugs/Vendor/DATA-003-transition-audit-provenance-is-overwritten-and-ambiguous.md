# [DATA] Transition audit provenance is overwritten and ambiguous

**Module:** Vendor
**Category:** data
**Severity:** medium
**Priority:** P1
**Status:** fixed
**Confidence:** high

**Resolution:**
- New immutable columns on `tenant_vendors` (migration `2026_06_20_040400_create_tenant_vendors_table.php`): `first_approved_by_id`, `first_approved_by_type`, `first_approved_at` — written once by `TenantVendorService::transition()` on the first pending→approved transition and never touched by any later transition, so suspension/reactivation can no longer overwrite original approval provenance.
- New `approved_by_type` column (both on `tenant_vendors` and the new history table) backed by a new `TenantVendorActorType` int-backed enum (`platform_admin` / `tenant_admin` / `system`), resolved in the service from the guard the calling controller set as default — disambiguating actors that share a numeric ID across the `admins` and `tenant_admins` tables.
- New append-only `tenant_vendor_transitions` table + `TenantVendorTransition` model (migration `2026_06_20_040500_create_tenant_vendor_transitions_table.php`), populated via `TenantVendorRepository::recordTransition()` inside the same atomic transaction as the state change: every committed transition gets its own row with prior/new status, actor type/ID, and reason/notes — durable even after `tenant_vendors`' own mutable columns are overwritten by a subsequent transition.
- `TenantVendorResource` (Admin + Tenant) now exposes the new provenance fields.

Implemented together with [DATA-001](DATA-001-tenant-vendor-transitions-are-race-prone.md) so history rows only exist for transitions that actually committed.

**Location(s):**
- `Modules/Vendor/App/Services/TenantVendorService.php:96-113`
- `Modules/Vendor/Database/migrations/2026_06_20_040400_create_tenant_vendors_table.php:15-21`

**Related code:**
- `Modules/Vendor/App/Models/TenantVendor.php:22-36`
- `Modules/Vendor/App/Http/Controllers/Admin/TenantVendorController.php`
- `Modules/Vendor/App/Http/Controllers/Tenant/TenantVendorController.php`

**Related documentation:**
- `documentation/modules/vendor.md:146-159`
- `documentation/business-rules.md:30`

**Related specs:**
- `specs/030-vendor-audit/spec.md`

## Description

The tenant-vendor row has only `approved_by_id` and `approved_at`, but every transition rewrites both. Suspension records the suspension actor as the approver and replaces the original approval timestamp with the suspension time. Other transitions clear the timestamp. Because both platform admins and tenant admins can transition records, the untyped integer actor ID is also ambiguous across actor tables.

## Evidence

- Every transition writes `approved_by_id` from the current actor.
- `approved_at` is set to `now()` for both approved and suspended states.
- Pending/rejected transitions set it to null.
- The schema stores no actor type and no immutable status-transition history.
- The emitted event is transient and does not repair the persisted provenance loss.

## Expected behavior

Original approval provenance remains stable, each later transition records its own actor type/ID, timestamp, prior/new state, notes/reason, and tenant/vendor scope, and records are auditable after event/log retention changes.

## Actual behavior

The latest transition mutates or erases the only approval metadata, and identical actor IDs from different guards cannot be distinguished.

## Why it matters

Marketplace onboarding and suspension decisions become difficult to investigate or attribute, weakening operational accountability and dispute handling.

## Root cause

One mutable pair of approval columns is being used as a generic transition audit log.

## Reproduction / Failure scenario

1. Platform admin ID 7 approves a vendor at time A.
2. Tenant admin ID 7 suspends it at time B.
3. The row now says approver ID 7 and approval time B, with no way to identify the actor class or recover the original approval.

## Suggested direction

Keep immutable approval fields with explicit polymorphic actor identity, and append each state change to a dedicated transition/audit record. Do not rely solely on mutable row metadata or transient events.

## Tests required

- Suspension preserves original approval actor/time.
- Every transition appends prior/new status, actor type/ID, timestamp, scope, and reason.
- Platform-admin and tenant-admin actors with the same numeric ID remain distinguishable.
- Failed transitions append no history.

## Affected modules

- AuditLog — should consume or own durable transition records without duplicating mutable fields.

## Dependencies / Related findings

- [DATA-001](DATA-001-tenant-vendor-transitions-are-race-prone.md)

## Recommendation

Design the durable transition record together with the atomic state-machine fix so provenance matches committed order.

## Acceptance criteria

- Original approval provenance is never overwritten by suspension or rejection.
- Every committed transition has immutable, typed actor provenance.
- History ordering and contents remain correct under concurrent requests.

