# Implementation Plan: MediaUpload Module — Implementation

**Branch**: `066-media-upload` | **Date**: 2026-07-10 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/066-media-upload/spec.md`

## Summary

MediaUpload's doc contains two irreconcilable sections — a main section
that duplicates ImportExport's own documented tables, and a Business
Feature Brief describing a genuinely distinct media-registry
responsibility. This plan builds only the Brief's scope: a `media`
registry table/model, a Contract/Service layer wrapping Core's already-live
`PresignedUploadService`, MIME-sniffing validation, queued variant
generation, per-tenant quota enforcement, and an orphan sweeper.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change)

**Primary Dependencies**: `nwidart/laravel-modules`, `prettus/laravel-repository`, an image manipulation library for variant generation (Intervention Image or equivalent, if not already a project dependency — confirm during Setup), a MIME-sniffing mechanism (Laravel's built-in `finfo`-backed `File::mimeType()`/`UploadedFile::getMimeType()` reads the actual file content, not the extension).

**Storage**: MySQL/MariaDB. One new migration: `media` (registry table). No changes to Core's existing presigned-upload mechanism.

**Testing**: PHPUnit feature tests under `Modules/MediaUpload/tests/Feature` (registered in `phpunit.xml` if not already present), including a MIME-mismatch rejection test and a quota-enforcement test.

**Target Platform**: Existing Laravel API — Admin/Tenant/Vendor guards; User surface confirmed correctly present per the doc's "all authenticated guards" note (a User can upload media for their own content, e.g. a support ticket attachment).

**Performance Goals**: Variant generation runs on a queue, never blocking the upload-confirmation request.

**Constraints**: MIME type must always be verified server-side from actual file content, never trusted from the client or the file extension. Quota must be checked before a presigned URL is issued, not only after upload.

**Scale/Scope**: One new migration, one new Contract/Service/Repository set, one new enum, one queued variant-generation job, one scheduled orphan-sweep job, ACL configs for three guards.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** — REQ-066-005 dual-scopes every Vendor Admin media operation (`vendor_id` + resolved `tenant_id` + `tenant_vendors.approved`); wrong-scope access returns 404, not 403.
- **Principle II (Module-First Architecture)** — `MediaService` consumes Core's `PresignedUploadService` directly (a real, already-implemented producer — hard dependency, mirroring `OrderReturn`'s (053) consumption of Inventory), rather than duplicating its S3-presigning logic.
- **Principle III (Convention Over Invention)** — New `MediaStatus` backed enum (`pending`/`ready`/`failed`/`quarantined`) — directly requested by the doc's own TODO — with the full standard helper set.
- **Principle IV (Layered Guards and RBAC)** — New `config/acl.php`/`tenant_acl.php`/`vendor_acl.php` registering `media.show`/`media.upload`/`media.delete`/`media.quota-config`.
- **Principle V (Migration Discipline)** — The new `media` migration is additive with a working `down()`.
- **Principle VI (API Surface Consistency)** — Routes follow `api/{admin,tenant,vendor,user}/v1/media...` prefixes.
- **Principle VII (Observability and Testability)** — Feature tests from day one, including MIME-mismatch and quota-enforcement tests.

No violations requiring Complexity Tracking justification.

## Project Structure

### Documentation (this feature)

```text
specs/066-media-upload/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
└── tasks.md   # /speckit.tasks — not created here
```

### Source Code (repository root)

```text
Modules/MediaUpload/Database/migrations/
└── 2026_07_10_xxxxxx_create_media_table.php   # NEW

Modules/MediaUpload/App/
├── Enums/
│   └── MediaStatus.php               # NEW — pending/ready/failed/quarantined
├── Models/
│   └── Media.php                      # NEW
├── Contracts/
│   └── MediaServiceInterface.php     # NEW — registerUpload(), checkQuota(), delete()
├── Services/
│   └── MediaService.php              # NEW — wraps Core's PresignedUploadService
├── Jobs/
│   ├── GenerateMediaVariantsJob.php  # NEW — queued, strips EXIF, generates thumb/medium/large
│   └── SweepOrphanedMediaJob.php     # NEW — scheduled
├── Repositories/
│   └── MediaRepository.php           # NEW — extends CustomBaseRepository
├── Http/
│   └── Controllers/
│       ├── Admin/MediaController.php     # NEW (quota config, abuse takedown)
│       ├── Tenant/MediaController.php    # NEW (library view, replace/delete, quota visibility)
│       ├── Vendor/MediaController.php    # NEW (upload/manage own entities)
│       └── User/MediaController.php      # MODIFIED — real endpoints, replacing the stub
├── resources/{Admin,Tenant,Vendor,User}/Media/  # NEW — Resource
└── Providers/MediaUploadServiceProvider.php  # MODIFIED — register configs, bind interface

Modules/MediaUpload/config/
├── acl.php           # NEW
├── tenant_acl.php     # NEW
└── vendor_acl.php     # NEW

Modules/MediaUpload/routes/{admin,tenant,vendor,user}-api.php  # MODIFIED — wire real routes

Modules/MediaUpload/tests/Feature/  # NEW — MimeSniffingTest, VariantGenerationTest, QuotaEnforcementTest, OrphanSweepTest, VendorScopingTest
```

**Structure Decision**: One new migration (`media` registry table). Full
stack added within `Modules/MediaUpload`, consuming Core's existing
presigned-upload service rather than duplicating it. `Modules/MediaUpload/tests`
must be added to `phpunit.xml`'s testsuites (confirmed not currently
present).

## Complexity Tracking

*No Constitution Check violations requiring justification.*
