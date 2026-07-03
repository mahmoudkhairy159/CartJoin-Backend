# API Contracts — Product Catalog (003)

All responses use the project envelope `{data, success, statusCode, message}`.
Validation failures return `{errors, message, statusCode:422}`. Cross-tenant
resource access returns `404` (never 403).

## Surfaces & prefixes

| Surface | Prefix | Guard | Permission middleware |
|---|---|---|---|
| Admin | `/api/admin/v1` | admin-api | `permission:` |
| Tenant | `/api/tenant/v1` | tenant-api | `tenantPermission:` |
| Vendor | `/api/vendor/v1` | vendor-api | `vendorPermission:` |
| User (storefront) | `/api/user/v1` | user-api | (none beyond auth) |

## Admin surface — moderation

| Method | Path | Permission | Purpose |
|---|---|---|---|
| GET | `/product/products` | `catalog.products.show` | cross-tenant list (filterable by tenantId, status, vendorId, brandId) |
| GET | `/product/products/{id}` | `catalog.products.show` | cross-tenant detail |
| DELETE | `/product/products/{id}` | `catalog.products.destroy` | policy takedown |

## Tenant surface

| Method | Path | Permission | Purpose |
|---|---|---|---|
| GET | `/product/products` | `catalog.products.show` | list (own tenant) |
| GET | `/product/products/list-dropdown` | `catalog.products.show` | dropdown |
| GET | `/product/products/export` | `catalog.products.export` | xlsx export |
| POST | `/product/products/import` | `catalog.products.import` | queued import |
| GET | `/product/products/{id}` | `catalog.products.show` | detail |
| POST | `/product/products` | `catalog.products.create` | create |
| PUT | `/product/products/{id}` | `catalog.products.update` | update |
| DELETE | `/product/products/{id}` | `catalog.products.destroy` | delete |
| POST | `/product/products/{id}/publish` | `catalog.products.publish` | publish |
| POST | `/product/products/{id}/unpublish` | `catalog.products.publish` | unpublish |
| GET/POST | `/product/products/{id}/variants` | `catalog.products.update` | list / generate variants |
| PUT/DELETE | `/product/products/{id}/variants/{variant}` | `catalog.products.update` | update / delete variant |
| POST | `/product/products/{id}/images` | `catalog.products.update` | upload image |
| DELETE | `/product/products/{id}/images/{image}` | `catalog.products.update` | delete image |
| PUT | `/product/products/{id}/images/reorder` | `catalog.products.update` | reorder images |
| GET/POST | `/product/attributes` | `catalog.attributes.manage` | list / create attributes |
| GET/PUT/DELETE | `/product/attributes/{id}` | `catalog.attributes.manage` | attribute CRUD |
| GET/POST | `/product/attribute-groups` | `catalog.attributes.manage` | group CRUD |
| GET/PUT/DELETE | `/product/attribute-groups/{id}` | `catalog.attributes.manage` | group CRUD |

## Vendor surface (dual-scoped: vendor_id + tenant_id)

| Method | Path | Permission | Purpose |
|---|---|---|---|
| GET | `/product/products` | `vendor.products.show` | own vendor+tenant products |
| GET | `/product/products/{id}` | `vendor.products.show` | detail (404 if other vendor) |
| POST | `/product/products` | `vendor.products.create` | create (vendor_id stamped) |
| PUT | `/product/products/{id}` | `vendor.products.update` | update |
| DELETE | `/product/products/{id}` | `vendor.products.destroy` | delete |
| POST | `/product/products/{id}/submit-for-review` | `vendor.products.submit` | DRAFT → UNDER_REVIEW |

## User surface (storefront)

| Method | Path | Purpose |
|---|---|---|
| GET | `/product/products` | published-only list (filters: categoryId, brandId, vendorId, minPrice, maxPrice, attributes[color]=Red, inStock, sort) |
| GET | `/product/products/{slug}` | published detail with variants + images + resolved price |

## ACL keys

`config/acl.php` (admin): `catalog.products.{show,create,update,destroy,publish,export,import}`, `catalog.attributes.manage`.
`config/tenant_acl.php` (tenant): same keys.
`config/vendor_acl.php` (vendor): `vendor.products.{show,create,update,destroy,submit}`.

## Sample payload — create product (tenant)

```json
{
  "en": { "name": "Red Shoes", "slug": "red-shoes", "description": "..." },
  "ar": { "name": "حذاء أحمر", "slug": "red-shoes-ar" },
  "type": 1,
  "status": 1,
  "sku": "SHOES-001",
  "brandId": 5,
  "categories": [1, 2],
  "weight": 0.5,
  "weightUnit": 2,
  "isFeatured": 0
}
```
`tenantId` is NEVER in the body — stamped from the JWT.
