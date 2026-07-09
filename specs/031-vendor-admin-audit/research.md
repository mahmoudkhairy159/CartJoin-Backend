# Phase 0 Research: VendorAdmin Module — Compliance Audit

No `NEEDS CLARIFICATION` markers remain (resolved in Clarifications). This document records the pattern research behind each fix.

## Decision: Consume `Modules/Vendor`'s `ResolveVendorTenantMiddleware` rather than building a second copy

- Per Clarifications: one resolution mechanism for one guard-wide rule (`vendor-api`'s dual-scope requirement applies identically to both modules). VendorAdmin's vendor-portal route group gets the same middleware applied.
- **Alternatives considered**: A second, VendorAdmin-owned middleware (rejected per Clarifications — duplicate logic for the same rule, violates Convention Over Invention).

## Decision: `vendor_roles` gains `vendor_id`, backfilled by duplicating each referenced role per vendor

- Per Clarifications: identical strategy to `specs/028-tenant-admin-audit`'s `tenant_roles` fix — add nullable `vendor_id`, duplicate per referencing vendor, repoint `VendorAdmin.role_id`, make non-nullable.
- **Alternatives considered**: None beyond what was already evaluated and rejected in `specs/028-tenant-admin-audit` (default-vendor assignment, nullable-indefinitely) — same reasoning applies here without needing to re-litigate.

## Decision: `CheckPermission` 401→403 fix

- **Rationale**: Direct replication of the exact fix already applied in `specs/025-admin-audit` (`Modules/Admin`) — same bug pattern, same fix.
- **Alternatives considered**: None.

## Decision: `VendorAdminService::deleteOne()`/`destroy()` route through the existing `deleteAccount()` soft-removal method

- **Rationale**: `VendorAdminRepository::deleteAccount()` already implements the constitution's preferred `deleted_by_user_at` pattern correctly — it's simply wired to the wrong caller (Auth's self-service endpoint only). Redirecting the admin/vendor-portal `destroy` action to use the same repository method is a mechanical fix requiring no new pattern.
- **Alternatives considered**: Add `SoftDeletes` trait instead (rejected — the codebase's established convention for actor records is the nullable `deleted_by_user_at` timestamp, not Laravel's built-in soft deletes, per constitution/CLAUDE.md; `deleteAccount()` already implements this correctly, just needs to be the single call path).

## Decision: `restoreVendorAdminAccount` calls the existing `VendorAdminRepository::restoreAccount()`

- **Rationale**: That method already correctly clears `deleted_by_user_at` — it's simply unused. Wiring the Service method to call it (instead of only setting `is_active`) is the direct, minimal fix.
- **Alternatives considered**: None.

## Decision: `vendor_acl.php` key additions coordinated with `specs/030-vendor-audit`

- **Rationale**: Both modules reference the same `vendor-documents.*`/`vendor-payout-accounts.*` keys; defining them twice would create a maintenance/consistency risk. Per the plan's Constraints, whichever spec's tasks land first defines the keys in its own module's config (per each module's ownership of the keys it actually gates on — `Modules/Vendor` owns `vendor-documents.*`/`vendor-payout-accounts.*` since its own controllers gate on them, not `VendorAdmin`'s).
- **Alternatives considered**: Duplicate the keys in both configs (rejected — a single permission key should have exactly one home registry entry, per how every other audited module in this rollout treats ACL config ownership).

## Confirmed non-issues (documented so they aren't re-flagged in a future audit)

- **`VendorAdmin`'s vendor-identity scoping (never trusting `vendor_id` from body, 404-not-403)** — confirmed already correct, no further research needed.
- **Vendor-portal role controller's read-only design** — confirmed intentional and correctly mitigates (does not eliminate) the Critical role-isolation gap; not changed by this plan beyond adding the missing scoping to what's already read-only.
- **Layering, Form Requests, filters, API Resources, password hashing, queued import/export, migrations' `down()`, route naming** — all confirmed compliant.
