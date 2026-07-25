# Phase 1 Data Model: Core Module — Vendor Surface

No new database entities or migrations. This feature only adds a vendor-facing HTTP surface (routes, controllers, resources, an ACL config) over existing entities, delegating to the service interfaces bound during `022-core-audit`. Documented here for completeness.

## Existing Entities (unchanged, read-only from the vendor surface)

| Entity | Fields (unchanged) | Relationships | Tenant-Scoped? | Vendor access |
|--------|---------------------|----------------|----------------|----------------|
| `Color` | id, code, title (translatable), timestamps | has many `ColorTranslation` | No | Read (index + show) — platform-wide set |
| `Tag` | id, name (translatable), is_active, timestamps | polymorphic `taggable` | No | Read (index) — platform-wide set |
| `CoreConfig` | id, key, value, type, section, timestamps | none | No | Read (index) — **general + contacts sections only** |

## Reused Service Interfaces (code-level contracts, not new)

These were created/bound in `022-core-audit`; the vendor controllers inject them with no modification.

| Interface | Method used by vendor surface | Purpose |
|---|---|---|
| `ColorServiceInterface` (→ `ColorService` → `BaseService::getAll()`) | `getAll(filters, with, ...)` | Paginated, filterable color list |
| `ColorServiceInterface` | `findOneById(id, with)` | Single color lookup |
| `TagServiceInterface` (→ `TagService` → `BaseService::getAll()`) | `getAll(filters, with, ...)` | Paginated, filterable tag list |
| `CoreConfigServiceInterface` (→ `CoreConfigService` → `CoreConfigRepository`) | `getWebClientConfigs()` | Returns the `general` + `contacts` section allowlist only |
| `PresignedUploadServiceInterface` (→ `PresignedUploadService`) | `generateSingle(...)`, `generateBatch(...)` | Presigned S3 PUT URLs (generic key shape, unchanged) |

> `getWebClientConfigs()` enforces the section allowlist inside the repository, so `credentials`, `mobile`, `terms`, and other admin-only sections cannot leak to a vendor regardless of controller logic.

## Permission Catalog Delta

| Key | Surface | Registered In |
|---|---|---|
| `vendor.colors.show` | vendor | `config/vendor_acl.php` (NEW) |
| `vendor.tags.show` | vendor | `config/vendor_acl.php` (NEW) |
| `vendor.configs.show` | vendor | `config/vendor_acl.php` (NEW) |
| `vendor.uploads.generate` | vendor | `config/vendor_acl.php` (NEW) |

`vendor_acl.php` uses the canonical grouped form (`name` / `sort` / `permissions[]`) matching Product/Brand/Shipping. It is merged into the platform's `vendor-acl` config key by `CoreServiceProvider::registerConfig()` (a new `mergeConfigFrom` line for `vendor_acl.php`).

## State Transitions

None — this feature introduces no new lifecycle/state model. Colors, Tags, and CoreConfig remain as-is; the vendor surface is strictly read-only for reference data, plus stateless presigned-URL generation.

## Vendor Resource Classes (NEW, code-only)

| Resource | Mirrors | Purpose |
|---|---|---|
| `resources/Vendor/Color/ColorResource.php` | `resources/Admin/Color/ColorResource.php` | Single-color vendor payload |
| `resources/Vendor/Color/ColorCollection.php` | `resources/Admin/Color/ColorCollection.php` | Paginated vendor color list |
| `resources/Vendor/Tag/TagResource.php` | `resources/Admin/Tag/TagResource.php` | Single-tag vendor payload |
| `resources/Vendor/Tag/TagCollection.php` | `resources/Admin/Tag/TagCollection.php` | Paginated vendor tag list |

Surface-specific resources keep the vendor response decoupled from the admin response (Principle III), even though the shapes are identical today.
