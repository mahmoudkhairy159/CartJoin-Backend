# Banner Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Implemented — fully functional Controller → ServiceInterface → Service → Repository → Model stack with Admin/Tenant CRUD, User storefront-by-placement, caching, scheduling, and the `BannerPlacement` enum. Audited as `038-banner-audit` (merged).

**Namespace**: `Modules\Banner`
**Guards**: `auth:admin-api`, `auth:tenant-api`, `auth:user-api`
**Route files**: `admin-api.php`, `tenant-api.php`, `user-api.php`, `vendor-api.php` (empty stub — see Vendor Surface note)
**Priority**: P2 — built in the promotions phase

## Responsibility

Manages tenant-scoped promotional banners displayed on the storefront. Each
banner belongs to a placement zone (e.g. homepage hero, category top), is
schedule-bound by `starts_at` / `ends_at`, and can link to a product, category,
or external URL. Banners are purely content — they carry no discount logic.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `Banner` | `banners` | `tenant_id`, `image`, `mobile_image`, `link_url`, `link_target`, `placement` (int-backed enum), `sort_order`, `is_active`, `starts_at`, `ends_at` |
| `BannerTranslation` | `banner_translations` | `banner_id`, `locale`, `title`, `slug`, `subtitle`, `description` |

## Enums

| Enum | Backing Type | Cases |
|---|---|---|
| `BannerPlacement` | `int` | `HOMEPAGE_HERO = 1`, `HOMEPAGE_PROMO = 2`, `CATEGORY_TOP = 3`, `PRODUCT_PAGE_SIDE = 4`, `POPUP = 5`, `SIDEBAR_STICKY = 6` |

Standard helpers: `getValues()`, `getNames()`, `toArray()`, `isValidValue()`, `isValidName()`, `label()`.
Custom helpers retained: `values()`, `labels()`, `keys()`, `fromKey()`, `key()`.

## Services & Contracts

| Interface | Implementation |
|---|---|
| `BannerServiceInterface` | `BannerService` |

### Key Service Methods
- `createOne(array $data): Model` — Admin supplies body-sourced `tenant_id` (Principle I carve-out); scoped guards stamp from authenticated user.
- `updateOne(array $data, int $id): bool`
- `deleteOne(int $id): bool`
- `toggleIsActive(int $id): bool`
- `getActiveBanners(string $placement, int $tenantId): Collection` — cache-backed, 10-min TTL.
- `clearBannerCache(int $tenantId, ?string $placement = null): void`

## ACL Permission Keys (`config/acl.php`)

```
banners.show
banners.create
banners.update
banners.destroy
```

### Tenant ACL (`config/tenant_acl.php`)

Same keys scoped under `tenant-acl`.

## API Endpoints

```
// Admin surface (auth:admin-api)
GET|POST         /api/admin/v1/banners
GET|PUT|DELETE   /api/admin/v1/banners/{banner}
PATCH            /api/admin/v1/banners/{banner}/toggle-is-active

// Tenant admin surface (auth:tenant-api)
GET|POST         /api/tenant/v1/banners
GET|PUT|DELETE   /api/tenant/v1/banners/{banner}
PATCH            /api/tenant/v1/banners/{banner}/toggle-is-active

// User surface — storefront (auth:user-api)
GET              /api/user/v1/banners/{placement}
```

> **Note:** The User storefront surface requires `auth:user-api` (authenticated customer). Guest/`X-Tenant-ID` storefront access is a **future** follow-up — Product (`035-product-audit`) and Search (`037-search`) already ship validated public `X-Tenant-ID` headers, and Banner should align with that pattern in a subsequent phase.

### Active Banner Query

The storefront endpoint returns banners matching:
```sql
WHERE tenant_id = ? AND placement = ? AND is_active = 1
  AND (starts_at IS NULL OR starts_at <= NOW())
  AND (ends_at IS NULL OR ends_at >= NOW())
ORDER BY sort_order ASC
```

## Placement Identifiers

| Key | Value | Description |
|---|---|---|
| `homepage_hero` | 1 | Main hero carousel |
| `homepage_promo` | 2 | Secondary promotional section |
| `category_top` | 3 | Above category product listing |
| `product_page_side` | 4 | Product detail sidebar |
| `popup` | 5 | Modal overlay |
| `sidebar_sticky` | 6 | Persistent sidebar banner |

The valid placements are defined by the `BannerPlacement` int-backed enum (6 cases).

## Caching

Active banners per placement are cached:
- Key: `banners:{tenant_id}:{placement}`
- TTL: 10 minutes
- Invalidated on any Banner create, update, delete, or `toggleIsActive` for the tenant

## Tenant Isolation

- Every `Banner` record belongs to exactly one tenant (`tenant_id` FK → `tenants`, cascade on delete).
- `tenant_id` is never read from the request body on Tenant/User surfaces — it is stamped from the authenticated guard.
- **Admin carve-out (Principle I exception):** Platform Admin is the one legitimate cross-tenant writer. On create, Admin supplies a validated `tenant_id` from the request body (`StoreBannerRequest` requires it). This is explicitly documented as a sanctioned exception to the "never from the request body" rule — not a tenant-isolation leak. On update, `tenant_id` is immutable (omitted from `UpdateBannerRequest`).
- Cross-tenant access on the Tenant/User surface returns **404, not 403** (anti-enumeration).

## Vendor Surface

`routes/vendor-api.php` is an empty stub (matches `FlashSale`'s pattern). No `vendor_acl.php` exists. Vendor-sponsored banner slots are a **Phase 2** feature — the dead `vendor-api` fallback in `resolvedTenantId()` was removed in the `038-banner-audit` to prevent silent `tenant_id = 0` stamping if vendor routes are added later.

## Database Tables

### `banners`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `image` | varchar | nullable |
| `mobile_image` | varchar | nullable |
| `link_url` | varchar | nullable |
| `link_target` | varchar | default `_self` |
| `placement` | tinyint unsigned | int-backed `BannerPlacement` enum (1–6), default `1` |
| `sort_order` | integer | default `0` |
| `is_active` | tinyint unsigned | default `1` |
| `starts_at` | timestamp | nullable |
| `ends_at` | timestamp | nullable |
| `created_by_id` | bigint unsigned | nullable (nullableMorphs) |
| `created_by_type` | varchar | nullable (nullableMorphs) |
| `updated_by_id` | bigint unsigned | nullable (nullableMorphs) |
| `updated_by_type` | varchar | nullable (nullableMorphs) |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id, placement, is_active)`, `INDEX(tenant_id)`

---

### `banner_translations`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `banner_id` | bigint unsigned | FK → banners, cascade |
| `locale` | varchar(10) | index |
| `title` | varchar | — |
| `slug` | varchar | — |
| `subtitle` | varchar | nullable |
| `description` | varchar | nullable |

Unique: `(banner_id, locale)`

## Dependencies

`Core`, `Tenant`, `BaseModule`

---

## Banner — Business Feature Brief

### Problem & outcome

Merchandising real estate (hero, strips, category tiles) manageable without deploys. Outcome: tenant-scoped banners with placements, locales, scheduling, and storefront rendering from cache.

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Platform Admin | `auth:admin-api` | Full Banner CRUD across all tenants (body-sourced `tenant_id`) | Cross-tenant (platform-wide) |
| Tenant Admin | `auth:tenant-api` | Banner CRUD, placement assignment, scheduling, toggle | Own tenant |
| Customer | `auth:user-api` | Read-only active banners by placement (storefront) | Own tenant (auto-scoped from guard) |
| Vendor Admin | `vendor-api` | None today (routes stubbed) | N/A (Phase 2) |

**Implemented (MVP):** schedule a hero banner per locale with start/end — acceptance: appears/disappears on schedule without cache staleness (event-driven invalidation); placement validated against the 6-case `BannerPlacement` enum.

**Not implemented (deferred):** click/impression tracking, guest storefront via `X-Tenant-ID`, vendor-sponsored banner slots, locale-scoped eager-load optimization, centralised tenant filtering.

**Marketplace scenarios (Phase 2):** vendor-sponsored banner slots with tenant approval and disclosure label.

**KPIs / risks / open decisions:** impression/click CTR per placement (deferred — no tracking column or endpoint exists); broken-image or dead-link banners; ad-disclosure compliance for sponsored slots. Open: is click tracking first-party only? placement registry fixed or tenant-definable?

---

## Audit History

### `038-banner-audit` (merged)

Compliance audit — 5 requirements (REQ-038-001..005).

| REQ | Priority | Finding | Resolution |
|---|---|---|---|
| REQ-038-001 | Critical (latent) | `resolvedTenantId()` in Service and User Controller fell back to `vendor-api` guard reading nonexistent `VendorAdmin.tenant_id` | Removed `vendor-api` from both loops; empty `vendor-api.php` stub retained (FlashSale pattern) |
| REQ-038-002 | High | Admin body-sourced `tenant_id` had no documented Principle I exception | Added code comments in Service, StoreBannerRequest, UpdateBannerRequest; documented in module doc |
| REQ-038-003 | High | Documentation claimed "Scaffolded — stubs"; module fully implemented | Rewrote `banner.md` to match reality |
| REQ-038-004 | Medium | `BannerPlacement` missing standard enum helpers | Added `getValues`, `getNames`, `toArray`, `isValidValue`, `isValidName` alongside existing custom methods |
| REQ-038-005 | Medium | Zero test coverage; no `phpunit.xml` suite | 5 test files written; `Banner` testsuite registered |

Tests written but not executed (human direction). No repository interfaces added. No schema changes. No new packages.

### Post-audit review pass

A follow-up review of the merged audit closed five correctness gaps found by reading the code against the response envelope and the platform's 404 convention:

| Area | Gap | Resolution |
|---|---|---|
| Storefront 404 | `showByPlacement()` decided 404-vs-500 by substring-matching the exception message (`'not found'` / `'placement'`), so an unknown placement returned **500** under the `ar` locale | Placement key is now resolved via `BannerPlacement::fromKey()` before the call; unknown keys return 404 structurally. `abort(401)` from tenant resolution is no longer swallowed by the catch |
| Tenant 404 | `requireTenantOwnership()` threw `__('basemodule::app.not-found')` and relied on the same substring match — cross-tenant access returned **500** under `ar`, weakening the anti-enumeration guarantee | Replaced with `guardTenantOwnership()`, which returns a 404 `JsonResponse` directly. Missing and foreign records are indistinguishable, in every locale |
| Missing-record writes | `updateOne()` / `deleteOne()` / `toggleIsActive()` on a nonexistent id surfaced the repository's generic failure (or `ModelNotFoundException`) as **500** instead of 404 | All three resolve the record through `findOneById()` first, which raises the standard not-found exception. This also removes the extra post-write lookup in `toggleIsActive()` |
| Filter | `BannerFilter::placement()` matched an unknown key by comparing an unsigned column against `-1` | Uses a literal false predicate (`whereRaw('1 = 0')`) |
| Tests | Assertions read `json('data')` where the envelope nests the collection under `data.data`; the Admin store test asserted a `data.id` that `messageResponse()` never returns; two Tenant update payloads omitted the required `placement` and would have failed validation (422) before reaching the assertion under test | Assertions corrected against the real envelope and FormRequest rules; added coverage for storefront cache invalidation on create/delete/toggle, Admin 404 on update/toggle of a missing id, and a module-wide check that no `Modules/Banner/App` file references the `vendor-api` guard |

Behavior is unchanged for every request that already succeeded; only error-path status codes and locale robustness improved. Still not executed — tests remain written-only per standing direction.

## Tenancy Ownership (Feature 077)

Banners are `T`; banner translations are `P→T`.
