# Banner Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Scaffolded — module folder exists; routes/controllers are stubs. See the [Module Status Matrix](../README.md#module-status-matrix).

**Namespace**: `Modules\Banner`
**Guards**: `auth:admin-api`, `auth:tenant-api`, public
**Route files**: `admin-api.php`, `tenant-api.php`
**Priority**: P2 — build in the promotions phase

## Responsibility

Manages tenant-scoped promotional banners displayed on the storefront. Each
banner belongs to a placement zone (e.g. homepage hero, category top), is
schedule-bound by `starts_at` / `ends_at`, and can link to a product, category,
or external URL. Banners are purely content — they carry no discount logic.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `Banner` | `banners` | `tenant_id`, `image`, `mobile_image`, `link_url`, `link_target`, `placement`, `sort_order`, `is_active`, `starts_at`, `ends_at` |
| `BannerTranslation` | `banner_translations` | `banner_id`, `locale`, `title`, `subtitle`, `cta_text` |

## Services & Contracts

| Interface | Implementation |
|---|---|
| `BannerServiceInterface` | `BannerService` |

### Key Service Methods
- `list(array $filters): LengthAwarePaginator`
- `getActiveBanners(string $placement, int $tenantId): Collection`
- `create(array $data): Banner`
- `update(Banner $banner, array $data): Banner`
- `delete(Banner $banner): bool`

## ACL Permission Keys (`config/acl.php`)

```
banners.show
banners.create
banners.update
banners.destroy
```

## API Endpoints

```
// Admin surface
GET|POST         /api/admin/banners
GET|PUT|DELETE   /api/admin/banners/{banner}

// Tenant admin surface
GET|POST         /api/tenant/banners
GET|PUT|DELETE   /api/tenant/banners/{banner}

// Public surface (storefront — no auth)
GET              /api/user/banners/{placement}
```

### Active Banner Query
The public endpoint returns banners matching:
```sql
WHERE tenant_id = ? AND placement = ? AND is_active = 1
  AND (starts_at IS NULL OR starts_at <= NOW())
  AND (ends_at IS NULL OR ends_at >= NOW())
ORDER BY sort_order ASC
```

## Placement Identifiers

| Key | Description |
|---|---|
| `homepage_hero` | Main hero carousel |
| `homepage_promo` | Secondary promotional section |
| `category_top` | Above category product listing |
| `product_page_side` | Product detail sidebar |
| `popup` | Modal overlay |
| `sidebar_sticky` | Persistent sidebar banner |

The list of valid placements is configurable in `config/config.php`.

## Caching

Active banners per placement are cached:
- Key: `banners:{tenant_id}:{placement}`
- TTL: 10 minutes
- Invalidated on any Banner create, update, or delete for the tenant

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
| `placement` | enum(homepage_hero, category_top, sidebar, popup) | default `homepage_hero` |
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

---

## Dependencies

`Core`, `Tenant`

---

## Banner — Business Feature Brief

### Problem & outcome

Merchandising real estate (hero, strips, category tiles) manageable without deploys. Outcome: tenant-scoped banners with placements, locales, scheduling, and click tracking, rendered by Storefront from cache.

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Tenant Admin | `auth:tenant-api` | Banner CRUD, placement assignment, scheduling | Own tenant |
| Platform Admin | `auth:admin-api` | Cross-tenant view/moderation | All tenants |
| Guest | public | Sees active banners for placement/locale | One tenant |

**MVP stories:** schedule a hero banner per locale with start/end — acceptance: appears/disappears on schedule without cache staleness (event-driven invalidation); image sizes validated per placement spec; links restricted to same-tenant URLs or allowlisted externals.

**Marketplace scenarios:** (Phase 2) vendor-sponsored banner slots with tenant approval and disclosure label.

**KPIs / risks / open decisions:** impression/click CTR per placement; broken-image or dead-link banners (link checker); ad-disclosure compliance for sponsored slots. Open: is click tracking first-party only? placement registry fixed or tenant-definable?
