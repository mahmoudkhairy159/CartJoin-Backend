# API Contract: Storefront Module — Implementation

## Public/User surface (`api/user/v1`) — MODIFIED (replacing the stub)

| Route | Auth | Description |
|---|---|---|
| `GET /storefront/home` | None (public) | Composed home page |
| `GET /storefront/products/{slug}` | None (public) | Composed product detail |
| `GET /storefront/products` | None (public) | Composed, filterable product listing |
| `GET /storefront/settings` | None (public) | Announcement bar, branding — public-safe subset |

## Tenant surface (`api/tenant/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `GET\|PUT /storefront/settings` | `tenantPermission:storefront.settings.manage` | Full settings, including `maintenance_mode` |
| `GET\|PUT /storefront/home-config` | `tenantPermission:storefront.settings.manage` | Featured collections/layout |

## Admin surface (`api/admin/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `GET /storefront/settings` | `permission:storefront.settings.manage` | Cross-tenant oversight |

## Vendor surface — CONFIRMED UNCHANGED (empty)

No Vendor-facing Storefront capability exists in this MVP per both doc
sections' consistent "None directly, vendor pages Phase 2." `vendor-api.php`
stays empty.

## Response shape

```json
// GET /storefront/products/{slug}
{
  "product": { "id": 1, "name": "...", "variants": [...], "stock_status": "..." },
  "rating_summary": { "avg_rating": 4.5, "review_count": 12 },
  "related_products": [ ... ],
  "seo": { "title": "...", "canonical_url": "...", "json_ld": {...} }
}
```

`tenant_id` never appears in any response.
