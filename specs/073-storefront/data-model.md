# Data Model: Storefront Module Implementation

No new migrations. `storefront_settings` (already migrated) is the only
table this spec's business logic uses.

## Entities in Scope

### StorefrontSettings (`storefront_settings` table — unchanged)

Full CRUD built against this existing table: `announcement_bar_enabled`/
`announcement_bar_text`/`announcement_bar_url`, `maintenance_mode`/
`maintenance_message`, `cookie_consent_enabled`, `footer_copyright_text`,
`social_links` (json), `custom_css`, `favicon`, `logo`,
`og_default_image`. Unique per `tenant_id`.

## Entities Explicitly Not Built

`StorefrontPage`, `StorefrontPageTranslation`, `StorefrontMenu`,
`StorefrontMenuItem` — models and migrations remain in the codebase
(untouched, not dropped — a human decision, per Assumptions) but no
Contract/Service/Controller is built against them. `Cms`'s own
`CmsPage`/`NavigationMenu` are the real implementation the composition
layer consumes instead.

## New Contracts (no schema)

### `StorefrontSettingsServiceInterface`

```php
get(int $tenantId): StorefrontSettings   // upserts a default row on first access
update(array $data, int $tenantId): StorefrontSettings
```

### `StorefrontCompositionServiceInterface`

```php
home(int $tenantId, string $locale, int $currencyId): array
productDetail(string $slug, int $tenantId, string $locale, int $currencyId): array
productListing(array $filters, int $tenantId, string $locale, int $currencyId): array
```

Each method internally calls:
- `Cms`'s real service for featured pages/menu data.
- `Banner`'s real service for active placements.
- `Product`'s real filter/search for listing and detail data.
- `Review`'s real rating-summary read for PDP.
- `Seo`'s real `getMeta()`/JSON-LD for PDP.
- `RecommendationEngine`'s real `forProduct()` (related products only — FBT/personalized stay unavailable, per `070`) for PDP.

## Cache Keys

`storefront:{tenantId}:{locale}:{currencyId}:home`,
`storefront:{tenantId}:{locale}:{currencyId}:product:{slug}`,
`storefront:{tenantId}:{locale}:{currencyId}:listing:{filterHash}` —
invalidated by a vendor-suspension listener that purges every cache key
tagged with that vendor's id (via Laravel's cache tagging, if the
configured cache store supports it; otherwise a vendor→cache-key index).
