# Phase 0 Research: Settings Module — Implementation Spec

No `NEEDS CLARIFICATION` markers remain (resolved in Clarifications). This document records the pattern research behind each design choice.

## Decision: `PlatformSetting` mirrors `Modules/Core`'s `CoreConfig` shape (`type`, `key`, `value`, `section`), plus `is_encrypted`

- **Rationale**: `CoreConfig` (`specs/022-core-audit`, already audited and compliant) is the exact existing pattern for a typed key/value/type registry in this codebase — reusing its shape (rather than inventing a new one) satisfies Convention Over Invention directly. The one addition, `is_encrypted`, is new to this spec's scope (Core has no encrypted-value concept) and is added as a boolean flag controlling whether the `value` column uses Laravel's `encrypted` cast.
- **Alternatives considered**: Design `PlatformSetting` from scratch with a different shape (rejected — no reason to diverge from an already-proven, already-audited sibling pattern).

## Decision: `TenantSetting` provisioning hook via a `Tenant` model event listener, not a new Observer on `Tenant` itself

- **Rationale**: `Modules/Tenant`'s `TenantObserver` (per `specs/027-tenant-audit`'s findings) already handles `Tenant`-model lifecycle concerns owned by the Tenant module. Adding Settings-specific provisioning logic directly into `TenantObserver` would violate module boundaries (Tenant shouldn't know about Settings' internals). Instead, `Modules/Settings` registers its own listener on the `Tenant` `created` event (Laravel's standard model-event listening from a different module, via `Event::listen` in `Settings`'s own `EventServiceProvider`), creating the `TenantSetting` row with platform defaults.
- **Alternatives considered**: Modify `Modules/Tenant`'s own code to create a `TenantSetting` row inline in `TenantService::createOne()` (rejected — this is exactly the kind of module-boundary violation the constitution's module-first architecture principle guards against; Settings should own its own provisioning trigger, not require Tenant to know Settings exists).

## Decision: Vendor-tenant settings read reuses `specs/030-vendor-audit`'s `ResolveVendorTenantMiddleware` directly

- **Rationale**: The dual-scope rule this endpoint needs (`vendor_id = auth.vendor_id AND tenant_id = active, approved workspace`) is identical to the rule that middleware already enforces — reusing it is the direct Convention Over Invention choice, avoiding a third implementation of the same rule in this rollout (after `Modules/Vendor` and `Modules/VendorAdmin`).
- **Alternatives considered**: None — this is a direct, mechanical reuse.

## Decision: Cache invalidation via synchronous `Cache::forget()` on write, no cache tags/versioned keys

- **Rationale**: Per Clarifications' Edge Cases resolution, multi-instance cache-race handling is explicitly out of scope for v1 — the standard Laravel `Cache::forget($key)` immediately after a successful write, before the response returns, satisfies REQ-032-006's "no stale-cache window within the same or subsequent request" requirement for the documented MVP scope without introducing cache-tagging infrastructure.
- **Alternatives considered**: Cache tags (rejected — adds infrastructure complexity flagged as an explicit future risk in the source doc, not needed for MVP); TTL-only expiry (rejected — the source doc explicitly requires "no TTL-only expiry for correctness-critical settings").

## Decision: Audit via existing polymorphic `created_by`/`updated_by` columns on each settings table

- Per Clarifications: not blocked on the not-yet-built `Modules/AuditLog`. Each settings table gets the standard `nullableMorphs('created_by')`/`nullableMorphs('updated_by')` columns already used platform-wide, populated by the existing `TracksUserActionsTrait` (already used by `Modules/Admin`, confirmed in `specs/025-admin-audit`). Old/new value tracking for REQ-032-007 is achieved by the Service layer reading the pre-update value before calling the Repository's update, and returning both in the response/log — full old/new value history storage is deferred to whenever `Modules/AuditLog` is actually implemented, at which point Settings' writes can start dispatching to it as an additive change, not a redesign.
- **Alternatives considered**: Build a lightweight settings-specific audit table now (rejected — this would create competing audit infrastructure right before a dedicated `AuditLog` module is built later in the rollout, wasted work and a migration path to reconcile later; the polymorphic actor columns already satisfy "who changed this," which is the MVP-critical half of auditing).

## Confirmed non-issues / already-resolved by Clarifications

- **Core `core_configs` migration** — explicitly deferred, separate registry chosen.
- **Encryption mechanism** — Laravel `encrypted` cast, no secrets manager.
- **Feature flag rollout granularity** — boolean only in v1.
