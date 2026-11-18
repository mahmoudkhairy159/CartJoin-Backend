# Storefront Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Implemented — the public composition/BFF layer (home/PDP/PLP) + storefront-wide settings + maintenance mode + default-page provisioning are live (spec `073-storefront`, 2026-08-07). CMS (043) is canonical for pages/menus/content-blocks — Storefront's own page/menu tables were duplicate scaffold and have been dropped; this module consumes CMS instead. See the [Module Status Matrix](../README.md#module-status-matrix).

**Namespace**: `Modules\Storefront`
**Guards**: `auth:admin-api`, `auth:tenant-api`, public
**Route files**: `admin-api.php`, `tenant-api.php`
**Priority**: P1 — needed for custom pages (Terms, Privacy, About) from launch

## Responsibility

Provides CMS capabilities for tenant storefronts: custom static pages,
navigation menus (header/footer), storefront-wide settings (announcement bar,
maintenance mode, social links), and global display configuration.
This module is the backend for what headless frontends render as non-catalog pages.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `StorefrontPage` | `storefront_pages` | `tenant_id`, `slug`, `template` (blank\|about\|contact\|terms\|policy), `sort_order`, `is_published` |
| `StorefrontPageTranslation` | `storefront_page_translations` | `page_id`, `locale`, `title`, `content` (longtext), `meta_title`, `meta_description` |
| `StorefrontMenu` | `storefront_menus` | `tenant_id`, `handle` (main-menu\|footer-menu\|mobile-menu), `name` |
| `StorefrontMenuItem` | `storefront_menu_items` | `menu_id`, `parent_id`, `label`, `url`, `target` (_self\|_blank), `sort_order`, `is_active` |
| `StorefrontSetting` | `storefront_settings` | `tenant_id`, `announcement_bar_enabled`, `announcement_bar_text`, `announcement_bar_url`, `maintenance_mode`, `maintenance_message`, `cookie_consent_enabled`, `footer_copyright_text`, `social_links` (json), `custom_css`, `favicon`, `logo`, `og_default_image` |

## Services & Contracts

| Interface | Implementation |
|---|---|
| `StorefrontServiceInterface` | `StorefrontService` |

## Maintenance Mode

When `storefront_settings.maintenance_mode = true`:
- `MaintenanceModeMiddleware` on all unauthenticated storefront routes in `user-api.php` returns 503
- Tenant admin API remains accessible
- Platform admin always accessible

## ACL Permission Keys (`config/acl.php`)

```
storefront.pages.manage
storefront.menus.manage
storefront.settings.manage
```

## API Endpoints

```
// Tenant admin
GET|POST         /api/tenant/storefront/pages
GET|PUT|DELETE   /api/tenant/storefront/pages/{page}
GET|PUT          /api/tenant/storefront/settings
GET|POST         /api/tenant/storefront/menus
GET|PUT|DELETE   /api/tenant/storefront/menus/{menu}
POST             /api/tenant/storefront/menus/{menu}/items
PUT|DELETE       /api/tenant/storefront/menus/{menu}/items/{item}
PUT              /api/tenant/storefront/menus/{menu}/items/reorder

// Public (storefront, no auth)
GET              /api/user/pages/{slug}
GET              /api/user/menus/{handle}
GET              /api/user/storefront/settings
```

The home layout editor searches active categories at
`GET /api/tenant/v1/storefront/home-config/categories`. It uses the
`storefront.home.manage` permission and returns paginated ID and name options
from the acting tenant. The layout saves the selected category ID.

## Database Tables

### `storefront_pages`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `slug` | varchar | — |
| `template` | enum(blank, about, contact, terms, policy) | default `blank` |
| `is_published` | tinyint unsigned | default `0` |
| `sort_order` | integer unsigned | default `0` |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Unique: `(tenant_id, slug)`. Indexes: `INDEX(tenant_id, is_published)`

---

### `storefront_page_translations`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `storefront_page_id` | bigint unsigned | FK → storefront_pages, cascade |
| `locale` | varchar(10) | indexed |
| `title` | varchar | — |
| `content` | longtext | nullable |
| `meta_title` | varchar | nullable |
| `meta_description` | text | nullable |

Unique: `(storefront_page_id, locale)`

---

### `storefront_menus`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `handle` | varchar | — |
| `name` | varchar | — |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Unique: `(tenant_id, handle)`. Indexes: `INDEX(tenant_id)`

---

### `storefront_menu_items`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `storefront_menu_id` | bigint unsigned | FK → storefront_menus, cascade |
| `parent_id` | bigint unsigned | nullable; self-referencing |
| `label` | varchar | — |
| `url` | varchar | nullable |
| `target` | enum(_self, _blank) | default `_self` |
| `sort_order` | integer unsigned | default `0` |
| `is_active` | tinyint unsigned | default `1` |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(storefront_menu_id)`, `INDEX(parent_id)`

---

### `storefront_settings`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | unique; FK → tenants, cascade |
| `announcement_bar_enabled` | tinyint unsigned | default `0` |
| `announcement_bar_text` | varchar | nullable |
| `announcement_bar_url` | varchar | nullable |
| `maintenance_mode` | tinyint unsigned | default `0` |
| `maintenance_message` | text | nullable |
| `cookie_consent_enabled` | tinyint unsigned | default `0` |
| `footer_copyright_text` | varchar | nullable |
| `social_links` | json | Nullable map of profile names to HTTP or HTTPS URLs, each at most 2048 characters |
| `custom_css` | longtext | Historical value for platform-admin inspection |
| `favicon` | varchar | Nullable HTTPS image URL, with legacy storage keys resolved on reads |
| `logo` | varchar | Nullable HTTPS image URL, with legacy storage keys resolved on reads |
| `og_default_image` | varchar | Historical value for platform-admin inspection |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Unique: `(tenant_id)`

The tenant editor controls the announcement bar and its link, the header
logo, the browser tab icon, the footer text and social links, the cookie notice,
and the maintenance page message. Announcement links accept storefront paths
such as `/shop` and full HTTP or HTTPS URLs. Saving settings invalidates the
affected tenant's cached storefront responses. Omitted branding fields keep
their saved assets. An explicit `null` clears the asset.

---

## Pre-seeded Page Templates for New Tenants

On tenant provisioning, seed default pages:
- `about` — About Us (empty content)
- `terms` — Terms & Conditions (empty content)
- `privacy` — Privacy Policy (empty content)
- `contact` — Contact page pointing to contact form

Tenant admin fills in the content.

## Dependencies

`Core`, `Tenant`

---

## Storefront — Business Feature Brief

### Problem & outcome

All public buyer traffic needs one coherent, tenant-resolved read surface: home, product listing/detail, category browse, CMS pages — fast and cacheable. Outcome: the public-in-user-api composition layer that resolves the tenant (domain/subdomain/header), assembles catalog + CMS + banner + SEO data, and caches aggressively per tenant/locale/currency.

### Primary actors & permissions

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Guest / User | public / `auth:user-api` | Browse everything published | One resolved tenant |
| Tenant Admin | `auth:tenant-api` | Configure home layout, featured collections | Own tenant |
| Vendor Admin | — | None directly (vendor pages Phase 2) | — |

### User stories (MVP)

- As a **buyer**, I want product detail pages composing variants, prices, stock badges, reviews summary, and related items in one response, so that pages render in one round trip.
  - Acceptance: only published/active/approved-vendor content ever serialized; `tenant_id` never appears in payloads.
- As a **tenant admin**, I want a configurable home page (hero banners, featured categories/products), so that merchandising doesn't need deploys.

### Marketplace scenarios

Multi-vendor: product cards may show vendor display name; vendor suspension purges cached pages containing their products (event-driven invalidation). Vendor on multiple tenants: no cross-tenant bleed in any composed payload.

### KPIs / risks / open decisions

KPIs: p95 latency, cache hit rate, LCP-relevant payload size. Risks: cache stampede on flash-sale start (pre-warm), locale/currency cache-key explosion (bounded variants). Open: SSR/edge caching strategy; vendor microstore pages in Phase 2 or 3?

## Tenancy Ownership (Feature 077)

Storefront settings are `T` and share the canonical storefront tenant resolver.

### Catalog options, display currency and stock alerts

The public facets endpoint counts distinct matching products for each active attribute option and reports minimum rating counts and price bounds. The buyer can combine a rating, option, category, seller or stock filter. Stock uses on-hand less reserved at the active default checkout location. Display prices use decimal arithmetic and the stored units-per-USD rates relative to the cart base currency. The product response identifies its display currency. Checkout continues to price its own cart.

A signed-in buyer may subscribe to an unavailable variant. Every five minutes the scheduler dispatches a per-tenant job on the maintenance queue. It checks active public variants and current inventory, writes the localized notification to the requesting buyer's inbox and consumes the watch. Repeated subscription and delivery attempts are safe. An inactive buyer or unpublished variant receives no message.
