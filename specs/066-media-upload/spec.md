# MediaUpload Module — Implementation

> **Status**: Ready for implementation
> **Spec Type**: IMPLEMENT
> **Feature ID**: 066
> **Module**: `Modules/MediaUpload/`

## Overview

MediaUpload adds the central tenant-scoped media registry that is missing from
the current application. It uses Core's existing presigned-upload endpoint and
S3 key generation; it does not recreate Core's upload-session or the
ImportExport job tables.

## Current-state findings

- `Modules/MediaUpload` is scaffold-only.
- Core already owns `PresignedUploadServiceInterface` and the four authenticated
  presigned-upload surfaces.
- Core presigning does not inspect objects or enforce tenant quota. MediaUpload
  therefore adds a quota-gated presign endpoint and a registration endpoint.
- The current media-upload document incorrectly assigns `UploadSession`,
  `ImportJob`, `ImportRowError`, and `ExportJob` to this module. Those concepts
  remain out of scope and are owned by the platform's import/export design.
- There is no image library dependency. The MVP uses the PHP GD extension,
  already required by the project's test/runtime dependency set, and stores
  generated variants on the configured S3 disk.

## User scenarios and acceptance

### US1 — Upload and register media

As a tenant or vendor operator, I can request a presigned upload only after the
tenant quota check passes, upload directly to S3, and register the completed
object. Registration reads the object bytes/metadata from storage and never
trusts the file extension or client MIME type.

Acceptance scenarios:

1. A quota-eligible request receives Core's presigned URL payload.
2. A request that would exceed quota is rejected before Core presigning is
   called.
3. Registering an object whose detected MIME type conflicts with its extension
   is rejected and does not create a media row.
4. A valid object creates a `pending` media row and dispatches processing.

### US2 — Process image variants

As a storefront consumer, I receive usable image variants. A queued job strips
metadata by decoding and re-encoding images, writes `thumb`, `medium`, and
`large` variants, and marks the media `ready`. Non-image files become `ready`
without variants. Processing failures mark the row `failed` and are logged.

### US3 — Manage scoped media

Tenant Admins can list, inspect, delete, and view quota for their tenant.
Vendor Admins can register and delete only media for their authenticated vendor
in the approved `X-Tenant-ID` workspace. Cross-tenant or cross-vendor lookups
return 404. Platform Admins can quarantine media and change a tenant quota.

### US4 — Sweep abandoned uploads

A scheduled job deletes only `pending` media with no owner whose age exceeds the
configured TTL, including the source object. Ready or attached media is not
deleted by the sweep.

## Functional requirements

- **FR-066-001**: Store `tenant_id` on every media row from resolved context;
  never accept it from the request body. Vendor rows also store `vendor_id`.
- **FR-066-002**: Expose quota-gated presign operations for the same model
  aliases supported by Core. The incoming byte count is checked before Core's
  `PresignedUploadServiceInterface` is invoked.
- **FR-066-003**: Registration must inspect the completed S3 object, derive its
  MIME type from content, compare it with the allowed type/extension policy, and
  reject mismatches. The stored MIME type is the detected value.
- **FR-066-004**: Persist `path`, `disk`, detected MIME, byte size, optional
  owner morph, optional vendor, lifecycle status, and variant paths in `media`.
- **FR-066-005**: Queue image processing; strip EXIF by re-encoding; generate
  three configured dimensions; mark success or failure deterministically.
- **FR-066-006**: Centralize tenant and optional vendor filtering in the media
  repository. Admin reads are cross-tenant; non-admin reads are not.
- **FR-066-007**: Enforce the custom ACL middleware on every external route.
- **FR-066-008**: Register an hourly orphan sweep and make its TTL configurable.
- **FR-066-009**: Use the standard API response envelope and Form Request
  validation conventions.

## Data and lifecycle

`media.status` is a tiny integer-backed `MediaStatus`: `PENDING`, `READY`,
`FAILED`, or `QUARANTINED`. A row normally follows
`pending → ready|failed`; quarantine is an administrative terminal state.

The `owner_type`/`owner_id` morph is nullable while an upload is unattached.
The MVP does not retrofit Product, CMS, or other consumers; they can adopt the
registry in later, named work.

## Security and isolation

- Wrong-tenant and wrong-vendor resource access is indistinguishable from a
  missing resource (404).
- Vendor scope is `vendor_id` plus resolved tenant plus the existing approved
  `tenant_vendors` middleware/workspace contract.
- Client filename, extension, MIME declaration, and request tenant fields are
  not trusted for security decisions.
- Quota usage is the sum of source media sizes for non-deleted rows. A failed
  or quarantined row still consumes storage until it is explicitly deleted.

## Out of scope

Upload sessions, import/export job tracking, CDN invalidation, WebP/AVIF
conversion, antivirus scanning, and retrofitting existing module-specific
media tables/traits.

## Success criteria

- No upload request that exceeds the configured tenant quota receives a
  presigned URL.
- A renamed or client-mislabeled file is rejected when its content violates the
  allowed media policy.
- Successful images expose all three variants with metadata removed.
- Vendor operations cannot read or mutate another vendor's media or another
  tenant's media.
- The scheduled sweep removes abandoned pending objects without touching ready
  or attached media.

## Clarifications

### Session 2026-08-06

- The Business Feature Brief is authoritative for MediaUpload. The duplicated
  upload/import/export tables in the old module document are not implemented.
- Core remains the owner of presigned URL generation. MediaUpload adds a
  quota-gated wrapper endpoint rather than duplicating S3 signing.
- Native GD is the MVP image processor because no Intervention Image package is
  installed and adding a dependency is outside this implementation request.
