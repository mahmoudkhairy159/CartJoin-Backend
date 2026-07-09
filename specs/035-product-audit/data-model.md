# Phase 1 Data Model: Product Module — Compliance Audit

## Schema Change

None. All fixes are query/validation/controller-layer.

## Existing Entities (unchanged)

| Entity | Table | Key Fields | Tenant-Scoped? |
|--------|-------|-----------|----------------|
| Product | `products` | `tenant_id`, `brand_id`, category pivot | Yes |
| ProductVariant | `product_variants` | `product_id`, `sku` | Yes (via `product_id`) |
| ProductAttribute / ProductAttributeGroup | `attributes` / `attribute_groups` | `tenant_id` | Yes (confirmed correct) |
| ProductAttributeValue | `attribute_values` | `attribute_id` | Yes (via attribute) |
| ProductImage | `product_images` | `product_id` | Yes (via `product_id`) |

## New Code-Level Components (not schema)

| Class | Purpose |
|---|---|
| `Modules/Product/App/Http/Middleware/ResolveVendorTenantMiddleware.php` | Reads `X-Tenant-ID`, validates approved `tenant_vendors` row; merges resolved `tenant_id` into the request |
| `Modules/Product/App/resources/**/AttributeValue/AttributeValueCollection.php` | Standard Collection wrapper, matching project convention |

## Code-Level Changes to Existing Classes

| Class | Before | After |
|---|---|---|
| `Vendor/ProductController.php` | `Auth::guard($this->guard)->user()?->tenant_id` (always null) | Reads middleware-resolved `tenant_id` |
| `ProductVariantService::updateVariant()`/`deleteVariant()` | Looks up variant by `variantId` alone | Also verifies `variant->product_id === $productId` (passed in from the controller); throws not-found otherwise |
| `ProductImageController`/image service equivalent | Looks up image by `imageId` alone | Also verifies `image->product_id === $productId` |
| `User/ProductController.php` | Constructor forces `auth:user-api` | Removes the forced auth middleware; `resolvedTenantId()` falls back to domain/subdomain-resolved tenant context when unauthenticated, still prefers authenticated `tenant_id` when present |
| Product's four Enum classes | Only `values()`/`labels()`/`label()` (or similar partial set) | Add `getValues`, `getNames`, `toArray`, `isValidValue`, `isValidName` |
| `config/vendor_acl.php` | `vendor.products.submit` defined, never referenced | Either wired to a real `vendorPermission:` middleware call, or removed |

## State Transitions

None new — no lifecycle/state changes, only ownership-verification and access-control fixes.
