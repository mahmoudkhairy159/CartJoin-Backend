# Quickstart — Product Catalog (003)

End-to-end validation scenarios. Run after the module is implemented.

## Prerequisites

```bash
composer install
php artisan key:generate
php artisan migrate --graceful
php artisan db:seed
```

The `Product` module must be enabled in `modules_statuses.json` (it is).

## Scenario 1 — Tenant admin creates & publishes a simple product

1. Authenticate as a tenant admin → `POST /api/tenant/v1/auth/login` → obtain JWT.
2. Create the product:
   ```
   POST /api/tenant/v1/product/products
   { "en": {"name": "Red Shoes", "slug": "red-shoes"},
     "type": 1, "status": 1, "sku": "SHOES-001",
     "categories": [1] }
   ```
   Expect `201` with `created-successfully`. The observer auto-creates a
   default variant.
3. Set the variant price:
   ```
   PUT /api/tenant/v1/product/products/{id}/variants/{variantId}
   { "price": 99.99, "isActive": 1 }
   ```
4. Publish:
   ```
   POST /api/tenant/v1/product/products/{id}/publish
   ```
   Expect `200`; product `status` becomes `ACTIVE`, `published_at` set.

**Pass**: storefront list (Scenario 5) returns the product.

## Scenario 2 — Variable product variant generation

1. Create attributes Size (XS,S,M,L) and Color (Red,Blue) under the tenant.
2. Create a variable product (`type = 2`).
3. ```
   POST /api/tenant/v1/product/products/{id}/variants/generate
   { "matrix": { "size": [10,11,12,13], "color": [20,21] } }
   ```
   where the arrays are AttributeValue ids.

**Pass**: exactly 8 variants created, each linked to its attribute combination.

## Scenario 3 — SKU uniqueness

1. Create product with `sku = SHOES-001`.
2. Create another product with the same SKU in the same tenant.

**Pass**: second request rejected with validation error
`sku-already-taken`. A different tenant CAN reuse `SHOES-001`.

## Scenario 4 — Vendor submit-for-review

1. Authenticate as a vendor admin (`vendor-api`).
2. Create a product (vendor_id + tenant_id auto-stamped).
3. `POST /api/vendor/v1/product/products/{id}/submit-for-review`.

**Pass**: status becomes `UNDER_REVIEW`. Vendor cannot call `publish`.

## Scenario 5 — Storefront browse

1. `GET /api/user/v1/product/products?categoryId=1&sort=price_asc`.
2. `GET /api/user/v1/product/products/{slug}`.

**Pass**: list returns only `ACTIVE + published + has-active-priced-variant`
products. Detail returns variants + images + resolved price.

## Scenario 6 — Bulk import

1. `POST /api/tenant/v1/product/products/import` with an `.xlsx` file
   (columns: sku, name.en, price, ...).
2. Poll the job / check notification.

**Pass**: rows imported; duplicate SKU replaces existing record; summary
notification with success/error counts.

## Scenario 7 — Platform admin moderation

1. Authenticate as admin (`admin-api`).
2. `GET /api/admin/v1/product/products?tenantId=2&search=prohibited`.
3. `DELETE /api/admin/v1/product/products/{id}`.

**Pass**: cross-tenant list works; takedown deletes the product.

## Test suite

```bash
php artisan test --filter=Product
```

All Product feature tests should pass.
