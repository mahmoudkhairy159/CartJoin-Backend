# Phase 1 Data Model: Banner Module — Compliance Audit

## Schema Change

None.

## Existing Entities (unchanged)

| Entity | Table | Key Fields | Tenant-Scoped? |
|--------|-------|-----------|----------------|
| Banner | `banners` | `tenant_id`, `placement` (BannerPlacement enum), `starts_at`, `ends_at`, `sort_order`, `is_active` | Yes (Admin may write cross-tenant) |
| BannerTranslation | `banner_translations` | `banner_id`, `locale`, `title`, `description`, `cta_text`, `cta_url` | Indirectly (via `banner_id`) |

## Code-Level Changes

| Class/Method | Before | After |
|---|---|---|
| `BannerService::resolvedTenantId()` | Falls back to `Auth::guard('vendor-api')->user()->tenant_id` (nonexistent attribute) | Only resolves `tenant-api`/`user-api`; no vendor-guard branch |
| `User/BannerController.php` | Same broken vendor-guard fallback | Same removal |
| `BannerPlacement` enum | `values()`, `labels()`, `keys()`, `fromKey()` only | Adds `getValues`, `getNames`, `toArray`, `isValidValue`, `isValidName`, `label()` |
| `documentation/modules/banner.md` | Status: "Scaffolded"; 4-value string placement table; click-tracking as MVP criterion | Status: "Implemented"; 6-value `BannerPlacement` table; click-tracking moved to documented future-phase item |

## State Transitions

None — no new states; scheduling window logic (`starts_at`/`ends_at`) is unchanged by this plan.
