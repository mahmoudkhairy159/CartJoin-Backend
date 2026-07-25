# MediaUpload Module — Implementation

> **Status**: Draft
> **Spec Type**: IMPLEMENT
> **Phase**: Operations & Platform (Tier 9, per `specs/SPEC-KIT-BACKLOG.md`)
> **Feature ID**: 066
> **Module**: `Modules/MediaUpload/`

## Overview

MediaUpload provides a central media registry — dedup, image variant
generation, per-tenant storage quotas, and morphs-to-owner linkage — built
on top of the presigned direct-upload infrastructure that already exists
and is real, live code in `Modules\Core`.

## Problem / Current State

`Modules/MediaUpload/` is a 100% scaffold: zero migrations, zero
Contracts/Services/Repositories, and only a default Laravel resource-stub
User controller.

**Severe doc-internal contradiction found and resolved.** The doc's main
"Models"/"Database Tables" section describes `UploadSession`, `ImportJob`,
`ImportRowError`, `ExportJob` tables. But
`documentation/modules/import-export.md` (the next module in this same
tier, 067) independently documents the **identical**
`ImportJob`/`ImportRowError`/`ExportJob` tables as *its own* models — a
genuine duplicate-ownership claim across two different module docs, not
merely overlapping wording. Meanwhile, MediaUpload's own separate
"Business Feature Brief" section describes an entirely different,
non-overlapping responsibility: a central media registry (dedup, variants
like thumb/medium/large, morphs to owner, per-tenant storage quotas) built
on top of presigned direct uploads — and explicitly notes "presigned direct
uploads (endpoint already live in Core)." This is confirmed true: `Modules\
Core\App\Services\PresignedUpload\PresignedUploadService` is real, live
code — it generates real S3 presigned URLs via a `ModelRegistry`
directory mapping — but has zero registry, dedup, variant, or quota
tracking of its own.

This spec treats the Business Feature Brief as authoritative for
MediaUpload's real scope; the main section's `UploadSession`/`ImportJob`/
`ImportRowError`/`ExportJob` content is a documentation error (almost
certainly copy-paste bleed from ImportExport's own planning doc) — those
tables belong to ImportExport (067), not MediaUpload, and are not built
here.

## Outcome

`Modules/MediaUpload` gains a `media` registry table + model
(dedup-capable, morphs to any owning entity, `tenant_id`/nullable
`vendor_id`, variants json, status lifecycle), a Contract/Service layer
consuming Core's existing `PresignedUploadService` rather than duplicating
it, server-side MIME sniffing (never trusting the client-supplied file
extension), EXIF stripping, queued variant generation (thumb/medium/large),
per-tenant storage quota enforcement at presign time, and an orphan-sweeper
scheduled job.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Tenant Admin | `tenant-api` | Library view, replace/delete, quota visibility | Own tenant |
| Vendor Admin | `vendor-api` | Upload/manage media on own entities | Own vendor + active (approved) tenant workspace |
| Platform Admin | `admin-api` | Quota config, abuse takedown | All tenants |

## User Stories

- As a **Vendor Admin**, I want my product image upload to reliably become a usable, correctly-sized asset, so that I don't have to manually generate thumbnails myself.
- As a **Tenant Admin**, I want to see how much storage my tenant is using, so that I know when I'm approaching a quota limit.
- As a **Platform Admin**, I want a malicious file (e.g. a renamed executable) to be rejected regardless of what extension it claims, so that the platform isn't a vector for hosting harmful content.

## Functional Requirements

### Media Registration on Upload

**REQ-066-001**: `MediaServiceInterface::registerUpload(string $s3Key, string $modelName, $owner, int $tenantId, ?int $vendorId): Media` creates a `pending` `Media` row after a client confirms a presigned upload completed (via Core's existing `PresignedUploadService` flow), sniffing the actual file's MIME type server-side (never trusting the client-declared type or file extension) and rejecting a mismatch.
- Acceptance: A file uploaded with a `.jpg` extension but actual PDF content is rejected at registration time, not accepted based on its name.

### Variant Generation

**REQ-066-002**: A queued job strips EXIF metadata and generates `thumb`/`medium`/`large` variants for image-type media, updating the `Media` row's `variants` json and transitioning `status` from `pending` to `ready` on success (or `failed` on error, never left silently `pending` forever).
- Acceptance: A successfully processed image has all three variant URLs populated and no EXIF/GPS metadata remaining in any stored variant.

### Per-Tenant Quota Enforcement

**REQ-066-003**: `MediaServiceInterface::checkQuota(int $tenantId, int $incomingBytes): void` is called before a presigned URL is even issued (not just at registration), rejecting the request with a specific "quota exceeded" reason if the tenant's cumulative stored size plus the incoming file would exceed its configured limit.
- Acceptance: A tenant at 99% of quota is rejected for a file that would push it over 100%, before any presigned URL is generated — never after the client has already uploaded the file.

### Orphan Sweeping

**REQ-066-004**: `SweepOrphanedMediaJob` (scheduled) deletes any `Media` row still `pending` (never confirmed/attached to an owner) past a configurable TTL, along with its underlying stored file.
- Acceptance: A `pending` row past its TTL with no owner attached is removed by the sweeper; an attached, `ready` row is never touched by it.

### Vendor Dual Scoping

**REQ-066-005**: A Vendor Admin's media operations (upload, replace, delete) are dual-scoped by `vendor_id` (from the authenticated Vendor Admin) and the resolved, `tenant_vendors`-approved `tenant_id`.
- Acceptance: A Vendor Admin's request for another vendor's media returns 404, not 403.

## Compliance Gaps

| Gap | Source | Severity |
|---|---|---|
| Doc's main "Models"/"Database Tables" section claims ownership of `UploadSession`/`ImportJob`/`ImportRowError`/`ExportJob` — tables `documentation/modules/import-export.md` independently and identically claims as its own | Documentation drift (duplicate-ownership conflict across two module docs) | Resolved — Business Feature Brief treated as authoritative; those tables belong to ImportExport (067) |
| No `MediaStatus` backed enum exists (the doc's own TODO explicitly requests one: "Add media lifecycle states: uploaded, scanned, attached, quarantined, deleted") | Constitution Principle III | Medium |

## Success Criteria

- A file's actual content type is always verified server-side, regardless of its name or client-declared type.
- A tenant can never exceed its configured storage quota via a new upload.
- An abandoned (never-attached) upload is eventually cleaned up automatically.
- A Vendor Admin's media operations never cross vendor or tenant boundaries.

## Tenant Isolation Rules

- `media.tenant_id` is always resolved from context, never the request body.
- `media.vendor_id` is nullable — set only for vendor-owned media, dual-scoped per REQ-066-005.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| `Media` | A registered, uploaded file with variant metadata and owner linkage | Yes (dual with vendor when vendor-owned) |

## Reference Modules

- `Core` (`PresignedUploadService`) — the real, already-live presigned-upload mechanism this spec builds a registry layer on top of, never duplicating.
- `ImportExport` (067, next in this tier) — the module that actually owns the `UploadSession`/`ImportJob`/`ImportRowError`/`ExportJob` concept this spec's own doc mistakenly also claimed.

## Documentation Sources

- `documentation/modules/media-upload.md`
- `documentation/modules/import-export.md` (confirms the duplicate-ownership conflict)
- `.specify/memory/constitution.md`
- `Modules/Core/App/Services/PresignedUpload/PresignedUploadService.php` (the real, existing infrastructure this spec builds on)

## Edge Cases

- A non-image file (e.g. a vendor PDF document) — skips variant generation entirely (REQ-066-002 applies only to image-type media); transitions directly to `ready` after MIME validation passes.
- A vendor suspended after uploading media — per the doc's own "Marketplace scenarios" note, media is never deleted on vendor suspension; only the owning product/entity is hidden, not the underlying `Media` row.

## Assumptions

- Per the doc's own open decision ("local disk vs. S3-compatible as default?"), this spec follows whatever Core's existing `PresignedUploadService` already targets (S3, per its actual implementation) rather than introducing a second storage backend decision.
- Per the doc's own open decision ("WebP/AVIF conversion in MVP?"), this MVP generates variants in the source image's own format (typically JPEG/PNG) — next-gen format conversion is deferred.
- CDN invalidation strategy (doc's own listed TODO) is out of scope — a future refinement once a CDN is actually configured in front of the storage backend.

## Dependencies

- **Requires**: `Core` (already real, supplies `PresignedUploadService`), `Vendor` (already real, supplies `tenant_vendors.approved` for dual-scoping).
- **Enables**: Product, CMS, Review, SupportTicket, and Vendor-document upload flows can adopt this registry once built, though wiring each of those consumers is separate follow-up work (mirrors AuditLog's 065 own consumer-retrofit scoping).

## Out of Scope

- `UploadSession`/`ImportJob`/`ImportRowError`/`ExportJob` — belong to ImportExport (067), not this module; see Compliance Gaps.
- WebP/AVIF next-gen format conversion — deferred per the doc's own open decision.
- CDN invalidation strategy — deferred, doc's own listed TODO.
- Retrofitting existing per-module `UploadFileTrait` usages (Product, CMS, etc.) onto this new registry — separate follow-up work, mirroring AuditLog's (065) consumer-retrofit scoping precedent.

## Clarifications

### Session 2026-07-10

- Q: Given the doc's main section and Business Feature Brief describe two entirely different, non-overlapping systems (job-tracking tables that duplicate ImportExport's own doc vs. a media registry building on Core's real presigned-upload service), which should this spec build? → A: The media registry (Business Feature Brief); the main section's tables are a confirmed duplicate-ownership conflict with ImportExport's own doc, and building them here would either recreate ImportExport's own upcoming spec's work or create two competing implementations of the same tables — the Brief's media-registry scope is MediaUpload's own genuinely distinct responsibility, consistent with the module's name.
