# Core Module — Vendor Surface

> **Status**: Draft
> **Spec Type**: IMPLEMENT
> **Phase**: Cross-cutting (Marketplace Foundation, per `documentation/ecommerce-roadmap.md`)
> **Feature ID**: 062
> **Module**: `Modules/Core/`

## Overview

The Core module exposes shared reference data (colors, tags, platform config) and the presigned-upload utility used by every entity that stores files. Today this data is reachable from the `admin-api`, `tenant-api`, and `user-api` surfaces, but **not** from the `vendor-api` surface — Core's `vendor-api.php` route file is an empty stub and its `Vendor/` controller directory contains only `.gitkeep`. A vendor admin who is managing products on an approved tenant currently has no platform-blessed way to read the colors/tags they need to define product attributes, read the storefront config that renders their listings, or mint a presigned upload URL for their product images. This spec defines the read endpoints and the upload endpoint that close that gap, bringing Core into compliance with Constitution Principle IV (every surface ships a guard AND a permission check) and the platform's four-guard model.

## Problem / Current State

Core is fully implemented on three surfaces and was audited clean under feature `022-core-audit` (service-layer interfaces, `uploads.generate` permission, transaction discipline). The vendor surface is the one remaining gap:

- `Modules/Core/routes/vendor-api.php` — empty stub (no routes).
- `Modules/Core/App/Http/Controllers/Vendor/` — empty (`.gitkeep` only).
- `Modules/Core/config/vendor_acl.php` — does **not exist** (Principle IV requires it for any module exposing a vendor surface).
- The existing `presigned-upload` endpoints are wired on admin (`permission:uploads.generate`), tenant (`tenantPermission:uploads.generate`), and user (`auth:user-api`) surfaces — but there is no vendor equivalent.

Core's reference entities (`Color`, `Tag`, `CoreConfig`) are intentionally **platform-wide, not tenant-scoped** — this is correct and means vendor *reads* do not require tenant filtering. The presigned-upload utility, however, generates S3 object keys that today are not vendor-scoped, which is a separate concern flagged below.

## Outcome

A vendor admin authenticated against `vendor-api` can, within their authorized scope, read the Core reference data needed to manage catalog entries and generate presigned upload URLs for their own media. Every Core vendor endpoint carries the `vendor-api` guard and an explicit vendor permission, and Core ships a `config/vendor_acl.php`. No existing admin/tenant/user endpoint changes; no new database schema.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Vendor Admin | `vendor-api` | Read colors, read tags, read storefront config sections relevant to vendors; generate presigned upload URLs | Reads are platform-wide reference data (Color/Tag/CoreConfig are not tenant-scoped). Uploads are keyed to the vendor's own scope. |

## User Stories

- As a **Vendor Admin**, I want to **list and look up colors** so that I can assign accurate color swatches to my product variants.
- As a **Vendor Admin**, I want to **list tags** so that I can tag my products consistently with the platform's taxonomy.
- As a **Vendor Admin**, I want to **read the storefront configuration that affects how my listings render** so that my product pages match the tenant's storefront.
- As a **Vendor Admin**, I want to **generate a presigned upload URL** so that I can upload product images without the platform handling my media.
- As a **platform maintainer**, I want **every Core vendor endpoint to require a guard and a permission** so that Core complies with the four-guard RBAC model like every other module with a vendor surface.

## Functional Requirements

### Reference Data Reads

**REQ-062-001**: The vendor surface exposes a paginated, filterable list of colors and a single-color lookup, returning the same payload shape the other surfaces already return.
- Acceptance: An authenticated vendor admin receives the colors list; an unauthenticated caller is rejected; the response matches the shape returned by the existing read surfaces.

**REQ-062-002**: The vendor surface exposes a paginated, filterable list of tags, returning the same payload shape the other surfaces return.
- Acceptance: An authenticated vendor admin receives the tags list; an unauthenticated caller is rejected.

**REQ-062-003**: The vendor surface exposes a read of the storefront configuration sections (the **general + contacts** allowlist — the same sections already exposed to storefront clients), returning the same payload shape.
- Acceptance: An authenticated vendor admin receives only the `general` and `contacts` sections; no `credentials`, `mobile`, `terms`, or other admin-only section is present in the response.

### Presigned Upload

**REQ-062-004**: The vendor surface exposes the presigned-upload generation endpoint (single and batch), gated behind a dedicated vendor permission, returning the same payload shape as the other surfaces.
- Acceptance: A vendor admin with the grant receives a usable presigned URL; one without the grant is denied; an unauthenticated caller is rejected.

### Authorization & RBAC

**REQ-062-005**: Core ships a `config/vendor_acl.php` declaring its vendor permission catalog (color/tag reads, config read, upload generation), following the established vendor ACL convention.
- Acceptance: The vendor ACL config exists and is merged into the platform's vendor permission registry; every Core vendor route maps to a key in it.

**REQ-062-006**: Every Core vendor route requires the `vendor-api` guard AND a `vendorPermission:<key>` check; no Core vendor endpoint is reachable without both.
- Acceptance: A route inventory shows each vendor route carries both layers; a vendor admin without a given permission is denied that action.

## Compliance Gaps

> This is an IMPLEMENT spec, but the gaps below (drawn from the constitution and the `022-core-audit` findings) are what this feature closes.

| Gap | Source | Severity |
|---|---|---|
| Core has no vendor surface despite the platform being a four-guard marketplace | constitution IV | High |
| Core ships no `config/vendor_acl.php` | constitution IV | High |
| A vendor admin has no way to mint a presigned upload URL for their own media | constitution IV / VII | High |
| Presigned upload keys are not vendor-scoped (generic per-model directory today) — deferred per Clarifications Q2 | constitution I (vendor dual-scope) | Medium (follow-up) |

## Success Criteria

- A vendor admin can complete the end-to-end flow of reading colors/tags, reading storefront config, and generating a presigned upload URL entirely through `vendor-api` endpoints, with no recourse to another surface.
- Every Core vendor endpoint enforces guard + permission; an unauthenticated request is rejected and an authenticated-but-unauthorized request is denied with the standard error envelope.
- No behavior change is observable on the existing admin/tenant/user surfaces — same routes, same payloads, same status codes.
- Core ships a `vendor_acl.php` consistent with the convention used by other vendor-capable modules.

## Tenant Isolation Rules

- Core's reference entities (`Color`, `Tag`, `CoreConfig`) are **platform-wide and not tenant-scoped** — vendor reads return the same platform-wide set every other surface sees. This is correct and unchanged.
- The presigned-upload utility reuses the existing generic (per-model-directory) S3 key shape for vendor uploads — vendor-key namespacing is a deferred follow-up (see Clarifications Q2), not a delivery of this feature.
- No `tenant_id` is taken from the request body for any Core vendor endpoint.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| Color | Platform-wide product color/swatch reference data | No |
| Tag | Polymorphic tag usable by Product, CMS, etc. | No |
| CoreConfig | Platform-wide settings (storefront name, maintenance mode, terms) | No |
| Presigned upload URL | Time-limited S3 PUT URL minted for a vendor's own media | Reuses the existing generic (per-model-directory) key shape for now; vendor-scoped namespacing deferred (see Clarifications Q2) |

## Reference Modules

> Modules whose patterns this feature should mirror. Read their code before planning.

- `Product` — canonical vendor surface: `Modules/Product/App/Http/Controllers/Vendor/ProductController.php` (guard + `vendorPermission` wiring, `resolvedVendorId()` pattern), `Modules/Product/config/vendor_acl.php` (grouped vendor ACL shape).
- `Brand`, `Shipping` — read-only/shared vendor surfaces and the grouped `vendor_acl.php` form.
- Core's own admin/tenant/user controllers (just refactored under `022-core-audit`) — the service interfaces (`ColorServiceInterface`, `TagServiceInterface`, `CoreConfigServiceInterface`, `PresignedUploadServiceInterface`) the vendor controllers must delegate to.

## Documentation Sources

> Read these before `/speckit.plan`. Constitution wins on engineering rules.

- `.specify/memory/constitution.md` — Principles I, II, IV (non-negotiable), VI, VII.
- `documentation/modules/core.md` — current surfaces, permission catalog, endpoints.
- `documentation/ecommerce-roadmap.md` — vendor marketplace phase, `ResolveVendorTenantMiddleware` intent.
- `.specify/memory/product.md` — vendor actor, dual-scoping invariant.
- `specs/022-core-audit/` — the just-closed audit that established the service interfaces this feature reuses.

## Edge Cases

- What happens when a vendor admin requests a presigned upload for a model they do not own (e.g. another vendor's product)? → Out of scope for the key-shape concern: this feature reuses the generic key shape (Q2), so model-level ownership is enforced by the `model` allowlist in the request validation, not by the S3 key path. A follow-up will add vendor-scoped keys.
- What happens if the vendor's relationship to the active tenant is not `approved`? → Out of scope for this feature: vendor endpoints require only `vendor-api` auth + permission (see Clarifications Q1). The approved-tenant–vendor check is platform infrastructure deferred to a separate spec that all vendor endpoints will inherit.
- What config sections are safe to expose to a vendor (i.e. must not leak `credentials` or other admin-only sections)? → Resolved (Clarifications Q3): only the storefront-facing `general` + `contacts` allowlist; never the full admin config set.

## Assumptions

- No new database migrations — Core's schema is complete; this feature only adds routes, controllers, a vendor ACL config, and (possibly) vendor-scoped S3 key logic.
- The vendor controllers delegate to the **already-bound** Core service interfaces (`ColorServiceInterface`, `TagServiceInterface`, `CoreConfigServiceInterface`, `PresignedUploadServiceInterface`) — no new service classes are needed for the read paths.
- Vendor read endpoints reuse the existing Admin/Tenant/User API Resources (or vendor-specific resources if the convention requires surface-specific resources — to be confirmed in planning).
- The platform-wide nature of Color/Tag/CoreConfig means vendor reads need **no tenant filtering** and no `tenant_id` resolution; only upload generation involves vendor identity.

## Dependencies

- **Requires**: `022-core-audit` (closed) — it produced the service interfaces (`CoreConfigServiceInterface`, `PresignedUploadServiceInterface`) and the `uploads.generate` permission model that this feature reuses. The `vendor-api` guard and `VendorAdmin` model must be operational (they are — Phase 1 complete).
- **Enables**: Vendor-facing product management flows that depend on Core reference data (Product image uploads, color/tag assignment). Also unblocks consistent vendor-surface onboarding for other modules.

## Out of Scope

- No new Core entities, migrations, or non-vendor endpoints.
- No changes to Color/Tag/CoreConfig business logic or to the existing admin/tenant/user surfaces.
- No tenant-scoping of Core's platform-wide reference data.
- The broader platform gap of a `ResolveVendorTenantMiddleware` / `tenant_id` on `VendorAdmin` is **platform infrastructure**, not a Core concern — it is called out here but not delivered by this spec (see Clarifications, Q1: deferred to a separate platform-infra spec that all vendor endpoints inherit).

## Clarifications

### Session 2026-07-22

- Q: Should the vendor presigned-upload endpoint require an approved tenant–vendor relationship, or just `vendor-api` authentication + permission? → A: Auth + vendor permission only (no tenant check for this feature). The platform-wide `ResolveVendorTenantMiddleware` / `VendorAdmin.tenant_id` gap is deferred to a separate platform-infra spec that all vendor endpoints inherit.
- Q: Should vendor-originated presigned uploads produce vendor-scoped S3 keys? → A: Reuse the existing generic key shape for now (no change to `PresignedUploadService` or `ModelRegistry`). The vendor upload endpoint is a thin route + permission addition. The vendor-key-namespacing improvement is recorded as a follow-up (see Compliance Gaps).
- Q: Which `CoreConfig` sections should the vendor read endpoint expose? → A: The storefront-facing allowlist (general + contacts) only — exactly what a storefront client sees. No admin-only section (credentials, mobile, internal settings) is ever exposed to a vendor.
