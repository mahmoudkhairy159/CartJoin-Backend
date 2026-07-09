# Core Module — Compliance Audit

> **Status**: Draft
> **Phase**: Cross-cutting (Marketplace Foundation, per `documentation/ecommerce-roadmap.md`)
> **Feature ID**: 022

## Overview

`Core` is the platform's shared reference-data module: colors, polymorphic tags, platform-wide configuration, and polymorphic working hours used by Tenant/Vendor/Branch. It has no dependency on any other module and sits at the base of the dependency graph. This spec is a **compliance audit** — Core already has real, working business logic (confirmed via code inspection). The goal is to close the specific gaps below against `.specify/memory/constitution.md` and project conventions, with **zero behavior regression** for everything already correct. This is not a rewrite; most of the module stays untouched.

## Clarifications

### Session 2026-07-07

- Q: What permission key should gate the presigned-upload endpoints on admin/tenant surfaces? → A: A dedicated `uploads.generate` key (resource-key `uploads`, action `generate`), registered in `config/acl.php` and `config/tenant_acl.php`, following the existing `{resource-key}.{action}` convention rather than piggy-backing on an unrelated entity's permission.
- Q: Should the user-api guest-allowed exception for presigned uploads remain, or should it require `auth:user-api`? → A: Require `auth:user-api` (remove guest access). Presigned URLs mint real S3 write access and incur storage cost; tying every generated URL to an authenticated account limits abuse and matches how uploads work in every other module. This is a deliberate behavior change, called out explicitly since it's the one place this audit intentionally changes external behavior.

## Actors

| Actor | Guard | Primary Goal |
|-------|-------|--------------|
| Platform Admin | `admin-api` | Manage colors, tags, platform config, import templates; generate presigned uploads |
| Tenant Admin | `tenant-api` | Read colors/tags/config relevant to their storefront; generate presigned uploads |
| Customer | `user-api` (guest-allowed) | Read colors/tags/config needed to render storefront UI; generate presigned uploads |

## User Stories

- As a **Platform Admin**, I want **CoreConfig updates to go through a Service layer like every other entity in this module**, so that config changes get the same validation/transaction guarantees as colors and tags.
- As a **Platform Admin**, I want **presigned-upload generation to require a permission check**, so that any authenticated caller can't mint arbitrary S3 upload URLs without an explicit grant.
- As a **maintainer**, I want **every Core service bound to an interface in `CoreServiceProvider`**, so that Core follows the same Controller→ServiceInterface→Service→Repository→Model layering as every other module.

## Functional Requirements

### Service Layer Compliance

**REQ-022-001**: Config read/update operations (`CoreConfigController` on Admin, Tenant, and User surfaces) must go through a `CoreConfigService` implementing a `CoreConfigServiceInterface`, not call `CoreConfigRepository` directly from the controller.
- Acceptance: Reading the three `CoreConfigController` classes shows constructor injection of `CoreConfigServiceInterface` only; no `CoreConfigRepository` reference remains in any controller.

**REQ-022-002**: `PresignedUploadService` must implement a `PresignedUploadServiceInterface`, bound in `CoreServiceProvider::register()`, matching the binding pattern used for `ColorServiceInterface`/`TagServiceInterface`.
- Acceptance: `CoreServiceProvider` lists a binding for `PresignedUploadServiceInterface => PresignedUploadService`; the three `PresignedUploadController` classes are typed against the interface.

**REQ-022-003**: `WorkingHoursService` must be bound in `CoreServiceProvider::register()` (create a `WorkingHoursServiceInterface` if one doesn't already exist), consistent with every other Core service.
- Acceptance: `CoreServiceProvider` contains an explicit binding entry for the working-hours service; any consumer resolves it via the interface, not the concrete class.

### Transaction Discipline

**REQ-022-004**: `PresignedUploadService::generateSingle()` and `generateBatch()` must wrap their write/side-effecting logic in `DB::transaction()`, consistent with `BaseService`'s implicit wrapping for Color/Tag.
- Acceptance: Both methods are wrapped in a transaction closure; behavior (return values, generated URLs) is unchanged for callers.

### Authorization Gaps

**REQ-022-005**: The admin and tenant `presigned-upload` routes must carry an explicit `permission:uploads.generate` middleware entry, matching the "one permission per middleware entry" convention used by tags/colors. The user-api `presigned-upload` route must require `auth:user-api` (guest access removed) — see Clarifications.
- Acceptance: Admin/tenant route definitions for `presigned-upload.generate` show `permission:uploads.generate`; the user-api route requires authentication with no guest bypass; `config/acl.php` and `config/tenant_acl.php` register the `uploads.generate` permission key.

### Repository Consistency

**REQ-022-006**: `CoreConfigRepository` must extend `CustomBaseRepository` (the module's Prettus `BaseRepository` extension used by every other Core repository) instead of the raw Prettus `BaseRepository`, so it picks up the same file-upload/query conventions as `ColorRepository`/`TagRepository`.
- Acceptance: `CoreConfigRepository` class declaration extends `CustomBaseRepository`; existing `getConfigs()`/`updateConfigs()` behavior is unchanged.

### Enum Compliance

**REQ-022-007**: `WeekDay` enum must gain the project's standard backed-enum helper set (`getValues()`, `getNames()`, `toArray()`, `isValidValue()`, `isValidName()`) alongside its existing custom helpers (`label()`, `options()`, `fromCarbonDayOfWeek()`).
- Acceptance: `WeekDay` exposes all five standard helpers with the same signatures used by enums in `Pricing`/`Shipping` (the newest reference modules); existing custom methods are untouched.

### Route Gap (documentation clarity)

**REQ-022-008**: The admin surface's missing `GET /colors/{id}` show route must be either added (if a real gap) or explicitly documented as an intentional omission in `documentation/modules/core.md`.
- Acceptance: Either the route exists and is tested, or `documentation/modules/core.md` states why Colors has no admin show endpoint.

## Success Criteria

- 100% of Core's write-capable controllers (Config, PresignedUpload) go through a Service layer, matching Color/Tag — zero controllers call a Repository directly.
- 100% of Core's services are resolvable via a bound interface from `CoreServiceProvider`.
- Every route that mints a real resource (a presigned upload URL) requires an explicit permission check, with any guest-access exception documented rather than silent.
- No behavior change is observable to existing API consumers of Color, Tag, or already-compliant Config/Upload read paths — same request/response shapes, same status codes.

## Tenant Isolation Rules

- Core's entities (`Color`, `Tag`, `CoreConfig`) are intentionally **platform-wide, not tenant-scoped** — this is correct as-is and must not change during this audit.
- `WorkingHour`/`WorkingHourSlot` are tenant-scoped indirectly via their polymorphic `workable` owner (Tenant, Vendor, Branch) — the owning entity, not `WorkingHour` itself, carries `tenant_id`. This pattern is correct and must be preserved.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| Color | Platform-wide product color/swatch reference data | No |
| Tag | Polymorphic tag usable by Product, CMS, etc. | No |
| CoreConfig | Platform-wide settings (storefront name, maintenance mode, terms) | No |
| WorkingHour / WorkingHourSlot | Polymorphic business hours for Tenant/Vendor/Branch | Indirectly, via `workable` |

## Edge Cases

- What happens when a caller requests a presigned upload without the new permission grant after REQ-022-005 ships? → Must return the same 403 shape as every other permission-gated endpoint (`ApiResponseTrait::errorResponse`), not a new error format.
- What happens to existing `WorkingHoursService` callers once it moves behind an interface? → Constructor signatures of any consuming class must be updated in the same change; no runtime behavior difference.

## Assumptions

- No new database migrations are required — all gaps are code-organization/authorization gaps, not schema gaps.

## Dependencies

- **Requires**: None — Core has no upstream module dependencies (confirmed: base of the dependency graph).
- **Enables**: Every other module tier depends on Core being compliant first, since Tag/Color/WorkingHours are reused across Product, Vendor, Tenant, Branch.

## Out of Scope

- No new Core features (no new entities, no new endpoints beyond the REQ-022-008 clarification).
- No changes to Color/Tag business logic, migrations, or ACL — those are already compliant.
- No tenant-scoping changes to Core's platform-wide entities.
