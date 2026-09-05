# Relationship navigation

All implemented detail pages use horizontal Overview tabs. Existing country/state, tenant,
vendor, platform-role, and FAQ-category tabs are retained.

| Parent | Additional related tables | Verified filter / source |
| --- | --- | --- |
| Country | Vendor addresses | VendorAddressController `countryId` |
| Currency | Countries, orders | CountryController `currencyId`; `OrderFilter::currencyId()` |
| Tenant | Users, products, categories, brands, banners, coupons, flash sales, FAQ categories, FAQs, vendor addresses, payout accounts, orders | Respective admin controller `tenantId` |
| Customer (user) | Orders | `OrderFilter::userId()` |
| Vendor | Products, tenant/vendor links, orders | ProductController / TenantVendorController `vendorId`; `OrderFilter::vendorId()` via `?vendor_id=` — exact on `orders.vendor_id` since 2026-09-05 (Vendor → Orders) |
| Tenant/vendor link | Products | ProductController `tenantId` AND `vendorId` |
| Brand | Products | ProductController `brandId` |
| Category | Child categories, products | CategoryController `parentId`; ProductController `categoryId` |
| Tenant role | Tenant administrators | TenantAdminController `roleId` |
| Vendor role | Vendor administrators | VendorAdminController `roleId` |
| Product | Categories | Complete show-only category summaries |
| Flash sale | Products with variant, price and stock fields | Complete show-only rows, including distinct product and variant IDs |
| Coupon | Products, categories, redemptions, orders | Complete resource restriction IDs; GET `/coupons/{id}/redemptions`; `OrderFilter::couponId()` |

These contracts were checked in the in-repo `Modules/{Area,Product,Category,Brand,Banner,
Coupon,FlashSale,Faqs,User,Tenant,TenantAdmin,Vendor,VendorAdmin,Order}` routes, controllers,
resources, model relationships, and filter implementations. No endpoint or permission is inferred.

The five order tabs are backed by `Modules/Order/App/Filters/OrderFilter.php` rather than by a
controller whitelist: `Admin\OrderController::index` forwards `$request->query()` wholesale, so the
filter's public methods **are** the contract. One caveat remains in `features/orders.md`:
`couponId` matches a column the admin resource never serializes, which makes the coupon→orders tab
the only way to see that relationship at all. The former **ORDER-OPEN-7** caveat (the vendor filter
hopping through the mutable `items.product.vendor_id`) is **resolved as of 2026-09-05**: `orders`
now carries its own `vendor_id` (one order per vendor group), `OrderFilter::vendorId()` matches it
directly via `?vendor_id=`, and every order row embeds `vendor {id, name, slug}` — so the
Vendor → Orders tab is exact, and order rows/detail link back to `/vendors/:id` through
`<app-entity-link type="vendor">` (null `vendor` renders as "Tenant-owned" text, never a link).

`order` is registered in `ENTITY_DESTINATIONS`, so order references link to `/orders/:id` behind
`orders.show`. The coupon-redemptions table's hard-coded `[routerLink]="['/orders', id]"` — written
against a route that did not exist yet — is now an `<app-entity-link type="order">` and is
permission-gated like every other reference.

`RelatedListComponent` loads the existing feature list only when its permitted tab is opened.
The child injector owns the immutable parent scope. `ListPageController` overwrites conflicting
URL values before fetching and exposes the same scoped query to exports. Parent fields are hidden
from `FilterBarComponent`; switching tabs clears all participating lists' query keys. Changing the
parent recreates the child injector/component. Embedded vendor address/payout tables permit editing
existing rows but only offer creation with a concrete vendor context.

Order detail composes its own tabs from the single `show` response rather than from related lists:
`items`, `addresses`, `status_history` and `notes` arrive as **complete** embedded collections, so
they render whole and are never fake-paginated. Only `status_history`/`notes` actor references
need special handling — they bypass the Resource layer and carry PHP fully-qualified class names,
which `features/orders/pages/order-actors.ts` reduces to a class basename before mapping. An
unrecognised actor kind stays plain text, exactly as for `auditEntityType()` elsewhere.

`EntityLinkComponent` centralizes implemented detail paths and show permissions. Column reference
metadata works with ordinary and custom cells in both desktop tables and mobile cards. Detail facts,
parent subtitles, tenant owners, coupon restriction chips, address geography, and known polymorphic
audit actors use the same links. Unknown actor types remain plain text. No per-row lookup requests
are added. Existing email, phone, and external website links retain their original purpose.

Tagus source: `tagus/src/app/ui-kit/tabs/tabs.component.{html,scss}`; existing shared
`DetailTabsComponent`, `DataTableComponent`, `InfoCardComponent`, and their global Tagus styles.
No new theme tokens or layout conventions are introduced.

## Backend adjustments

Under the user's explicit authorization, four files in the **in-repo** backend were adjusted:
ProductController eager-loads category translations; ProductResource serializes `categories: {id,
name}[]` on show. FlashSaleController eager-loads `products.variant.product.translations`;
FlashSaleResource serializes each sale row with `id`, `variant_id`, `product_id`, `product_name`,
`sale_price` (decimal string), `stock_limit`, and `sold_count`. No route, payload, permission, schema,
or other guard changed. Missing product references remain plain text and never navigate by variant ID.

Because that checkout is git-ignored and already has independent working changes, the exact incremental
patch is preserved at `documentation/backend-patches/relationship-read-projections.patch`. Apply those
four read-path changes to the running backend together with this frontend. No backend tests were run:
the backend's AGENTS.md requires an explicit test request; PHP syntax checks are recorded below.
Unimplemented detail destinations (for example redemption orders and product variants) remain text.

## Verification

Automated validation and remaining live visual verification constraints are recorded in `progress.md`.
