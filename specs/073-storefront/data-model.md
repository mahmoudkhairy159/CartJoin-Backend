# Data Model: Storefront Module Implementation

## Schema changes

### 1. `storefront_settings` — ADD `home_config` (additive)

One new nullable JSON column on the existing table, for the
tenant-admin-configured home-page layout (REQ-073-002).

```text
storefront_settings
  + home_config          JSON, nullable      -- ordered home sections (see R5)
```

Migration: `2026_08_07_000000_add_home_config_to_storefront_settings_table.php`
(additive; `down()` drops the column). All existing columns
(announcement bar, maintenance mode/message, cookie consent, footer
copyright, social_links, custom_css, favicon, logo, og_default_image)
are unchanged and already migrated.

### 2. Drop dead duplicate tables (hard-down migrations)

Four new "drop" migrations remove the unused Storefront page/menu
schema (REQ: dead-schema resolution). CMS's `cms_pages` /
`cms_page_translations` / `navigation_menus` / `navigation_menu_items`
remain canonical.

```text
- storefront_page_translations   (drop)
- storefront_pages               (drop)
- storefront_menu_items          (drop)
- storefront_menus               (drop)
```

Migrations (timestamps *after* the original `2026_06_20_301*` creates,
so ordering is correct on fresh `migrate` and on `migrate:fresh`):
- `2026_08_07_000100_drop_storefront_pages_table.php`
- `2026_08_07_000200_drop_storefront_menus_table.php`

Each `down()` re-creates the original table verbatim (so the rollback
restores the scaffold exactly). The corresponding models
(`StorefrontPage`, `StorefrontPageTranslation`, `StorefrontMenu`,
`StorefrontMenuItem`) and filters
(`StorefrontPageFilter`, `StorefrontMenuFilter`,
`StorefrontMenuItemFilter`) are deleted; the `StorefrontDatabaseSeeder`
references to them are removed.

## Entities in Scope

### `StorefrontSettings` (`storefront_settings` — modified)

Full CRUD. Existing fields plus the new `home_config`:
`announcement_bar_enabled` / `announcement_bar_text` /
`announcement_bar_url`, `maintenance_mode` / `maintenance_message`,
`cookie_consent_enabled`, `footer_copyright_text`, `social_links`
(json), `custom_css`, `favicon`, `logo`, `og_default_image`,
**`home_config` (json, nullable)**. Unique per `tenant_id`.

The model gains `'home_config' => 'array'` in `$casts` and
`'home_config'` in `$fillable`.

## New Cross-Module Event (in `Modules\Vendor`, additive)

### `Modules\Vendor\App\Events\TenantVendorStatusChanged`

```php
public function __construct(
    public int $tenantVendorId,
    public int $tenantId,
    public int $vendorId,
    public TenantVendorStatus $status,        // new status
    public ?TenantVendorStatus $previousStatus = null,
) {}
```

Dispatched from `TenantVendorService::transition()` after the
`DB::transaction` commits. Carries everything a listener needs to react
to a status change without re-querying. No existing Vendor behavior
changes.

## New Contracts (no schema — service interfaces only)

### `StorefrontSettingsServiceInterface`
```php
get(int $tenantId): StorefrontSettings                              // upserts a default row on first access
update(array $data, int $tenantId): StorefrontSettings
```

### `StorefrontCompositionServiceInterface`
```php
home(int $tenantId, string $locale, int $currencyId): array
productDetail(string $slug, int $tenantId, string $locale, int $currencyId): array
productListing(array $filters, int $tenantId, string $locale, int $currencyId, int $perPage = 12): array
flushForTenant(int $tenantId): void                                 // called by the Vendor-event listener
```

Each method internally calls (no sibling-Eloquent imports — Principle II):
- `home()` → `BannerServiceInterface::getActiveBanners()`,
  `ProductServiceInterface::getAll(['tenantId'=>…, 'published'=>true, …])`
  per `home_config` section, `ContentBlockServiceInterface::getActiveForTenant()`.
- `productDetail()` → `Product::published()->with([...])`,
  `InventoryServiceInterface::getBalance()` per variant,
  `ReviewServiceInterface::ratingSummary()`,
  `RecommendationServiceInterface::forProduct()`,
  `SeoServiceInterface::getMeta(PRODUCT)` +
  `SeoStructuredDataServiceInterface::forProductJsonLd()`,
  `BannerServiceInterface::getActiveBanners('product_page_side')`.
- `productListing()` → `ProductServiceInterface::getAll()` with
  `tenantId` + `published => true` forced, plus
  `SeoServiceInterface::getMeta(CATEGORY)` when a `categoryId` is present.
- `flushForTenant()` → cache forget for every key prefixed
  `storefront:{tenantId}:` (tenant-scoped sweep; no cross-tenant bleed).

## Cache Keys

```
storefront:{tenantId}:{locale}:{currencyId}:home
storefront:{tenantId}:{locale}:{currencyId}:product:{slug}
storefront:{tenantId}:{locale}:{currencyId}:listing:{filterHash}
```

Invalidation: `flushForTenant(tenantId)` forgets every key matching the
`storefront:{tenantId}:*` prefix for the one affected tenant. On
cache stores without tagging (array/file), the prefix-sweep is done by
iterating the cache key index (or, in the test env's array store, by
maintaining a per-tenant key registry). A whole-tenant flush on the rare
vendor-suspension event is cheap and correct (see research R4).

## Default-Page Provisioning (no new schema — seeds CMS rows)

`ProvisionDefaultPages` listener seeds, for each new `Tenant`:

| Slug | CMS page | Notes |
|---|---|---|
| `about` | `CmsPage` draft, title "About Us" | empty content |
| `terms` | `CmsPage` draft, title "Terms & Conditions" | empty content |
| `privacy` | `CmsPage` draft, title "Privacy Policy" | empty content |
| `contact` | `CmsPage` draft, title "Contact Us" | empty content; links to ContactMessage surface by URL |

Plus one `NavigationMenu` at location `main-menu` with default items
pointing at those four pages. All created via `CmsPageService::createOne()`
/ `NavigationMenuService::createOne()` (so tenant-scoping + draft status
are enforced by CMS's own service). Idempotent: skip any slug/location
that already exists for the tenant.
