# API Contracts — Pricing Module (Feature 017)

> Phase 1 output. HTTP surface + internal service contracts. All responses use
> the project's `ApiResponseTrait` envelope:
> `{data, success, statusCode, message}`. Validation failures:
> `{errors, message, statusCode:422}`.

## HTTP Endpoints

### Tenant Admin surface — `auth:tenant-api`

| Method | Path | Route name | Permission | Body |
|---|---|---|---|---|
| GET | `/api/tenant/v1/product-prices` | `tenant-api.pricing.product-prices.index` | `pricing.product-prices.index` | query: `variantId,type,minQty,active,page,per_page` |
| GET | `/api/tenant/v1/product-prices/{id}` | `...show` | `pricing.product-prices.show` | — |
| POST | `/api/tenant/v1/product-prices` | `...store` | `pricing.product-prices.store` | `StoreProductPriceRequest` |
| PUT/PATCH | `/api/tenant/v1/product-prices/{id}` | `...update` | `pricing.product-prices.update` | `UpdateProductPriceRequest` |
| DELETE | `/api/tenant/v1/product-prices/{id}` | `...destroy` | `pricing.product-prices.destroy` | — |

`tenant_id` stamped from guard. Wrong-tenant row → 404.

### Vendor Admin surface — `auth:vendor-api` (dual-scoped)

| Method | Path | Route name | Permission |
|---|---|---|---|
| GET | `/api/vendor/v1/product-prices` | `vendor-api.pricing.product-prices.index` | `pricing.product-prices.index` |
| GET | `/api/vendor/v1/product-prices/{id}` | `...show` | `pricing.product-prices.show` |
| POST | `/api/vendor/v1/product-prices` | `...store` | `pricing.product-prices.store` |
| PUT/PATCH | `/api/vendor/v1/product-prices/{id}` | `...update` | `pricing.product-prices.update` |
| DELETE | `/api/vendor/v1/product-prices/{id}` | `...destroy` | `pricing.product-prices.destroy` |

`vendor_id` stamped from guard; queries dual-scoped
(`vendor_id = auth.vendor_id AND tenant_id = current workspace`). The
`tenant_vendors` row must be `approved`, else 404.

### User / Public surface — quote preview

| Method | Path | Route name | Auth |
|---|---|---|---|
| GET | `/api/user/v1/products/{variant}/price-quote` | `user-api.pricing.price-quote.show` | `auth:user-api` OR public |

Query: `quantity` (int, default 1, min 1), `coupon_code` (string, optional —
ignored unless authenticated).

Returns the **display** quote (base + price-list + flash sale, NO tax/coupon
for anonymous users). Authenticated users with a coupon code get the **cart**
quote (full pipeline). Unpublished variant → 404.

### Admin surface — `auth:admin-api`

Empty. Admin has no Pricing writes (per spec actors table). Reserved for future
cross-tenant read-only oversight via platform administration.

## Response bodies

### `ProductPriceResource` (Tenant + Vendor)

```json
{
  "data": {
    "id": 12,
    "variant_id": 88,
    "tenant_id": 3,
    "vendor_id": null,
    "type": 1,
    "type_label": "Regular",
    "price": "19.99",
    "min_quantity": 1,
    "start_at": null,
    "end_at": null,
    "is_active": true,
    "created_at": "2026-07-03T10:00:00Z",
    "updated_at": "2026-07-03T10:00:00Z",
    "variant": {"id": 88, "sku": "T-SHIRT-RED-M"}
  },
  "success": true,
  "statusCode": 200,
  "message": ""
}
```

Vendor resources omit `tenant_id` from the body (resolved from context) and
include `vendor_id` only when set.

### `PriceQuoteResource` (User)

```json
{
  "data": {
    "variant_id": 88,
    "quantity": 2,
    "base": "19.99",
    "gross": "19.99",
    "discount": "4.00",
    "tax": "2.40",
    "subtotal": "37.98",
    "currency": "USD",
    "tax_mode": "exclusive",
    "source": {
      "base": "variant.price",
      "flash_sale": {"id": 7, "rule": "20% off"},
      "promotion": null,
      "coupon": null,
      "tax": {"rate": "0.1500", "tax_class": "standard"}
    },
    "resolved_for": "cart"
  },
  "success": true,
  "statusCode": 200,
  "message": ""
}
```

### Error responses

- 404 — wrong tenant / wrong vendor / unpublished variant:
  `{"data":[],"success":false,"statusCode":404,"message":"<localized>"}`
- 422 — validation:
  `{"errors":{...},"message":"<localized>","statusCode":422}`
- 400 — negative-after-discount clamp, expired coupon, etc. — returned as
  `success:false, statusCode:400` with a `message` and a `data.source.clamp`
  hint where applicable.

## Internal Service Contracts

### `ProductPriceServiceInterface extends BaseServiceInterface`

```php
interface ProductPriceServiceInterface extends BaseServiceInterface
{
    /**
     * Resolve the dual-scope vendor filter for the current request.
     * Tenant surface returns prices where vendor_id IS NULL.
     * Vendor surface returns prices where vendor_id = auth()->id().
     */
    public function scopeForCurrentGuard(): \Illuminate\Database\Eloquent\Builder;
}
```

Inherits `getAll`, `createOne`, `findOneById`, `updateOne`, `deleteOne` from
`BaseServiceInterface`. `createOne` strips `tenant_id` and `vendor_id` from
the body and stamps from guard (mirrors `TaxService::createOne`).

### `PriceResolverInterface`

```php
interface PriceResolverInterface
{
    /** Catalog display: stages 1-3 (base + price-list + flash sale). Cacheable. */
    public function forDisplay(PriceContext $ctx, int $variantId): PriceQuote;

    /** Cart/checkout: full 6-stage pipeline. Never cached. */
    public function forCart(PriceContext $ctx, int $variantId): PriceQuote;
}
```

### Stage contracts (internal, not bound in container — composed by PriceResolver)

Each stage implements:

```php
interface PriceStage
{
    public function __invoke(PriceQuote $quote, PriceContext $ctx): PriceQuote;
}
```

Stages: `BasePriceStage`, `FlashSaleStage`, `PromotionStage`, `CouponStage`,
`TaxStage`. Each carries a `@todo refactor` docblock per Decision #1.

## Provider bindings

In `PricingServiceProvider::register()`:

```php
$this->app->bind(ProductPriceServiceInterface::class, ProductPriceService::class);
$this->app->bind(PriceResolverInterface::class, PriceResolver::class);
$this->app->bind(PriceStage::class.'::base', BasePriceStage::class);
// ... flash_sale, promotion, coupon, tax
```

## Permission catalogs

`config/tenant_acl.php`:
```php
return [
    'pricing.product-prices.index'   => ['display' => 'View product prices'],
    'pricing.product-prices.show'    => ['display' => 'View a product price'],
    'pricing.product-prices.store'   => ['display' => 'Create product price'],
    'pricing.product-prices.update'  => ['display' => 'Update product price'],
    'pricing.product-prices.destroy' => ['display' => 'Delete product price'],
];
```

`config/vendor_acl.php`: identical keys (vendor-scoped).

`config/acl.php` (admin): `return [];` — reserved.
