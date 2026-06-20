# 12 — Implementation Phases & Roadmap

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

## Overall Approach

Build in strict phase order. Each phase must be:
- Fully tested before the next phase begins
- Independently deployable (migrations backward-compatible)
- Reviewed against tenant isolation rules before merge

---

## Phase 0 — Foundation Cleanup *(1–2 weeks)*

**Goal**: Remove cloned-over irrelevant code, stabilize the foundation,
establish module conventions for commerce.

### Tasks
- [ ] Audit all modules for transport/driver/HR/vehicle artifacts
- [ ] Delete any transport-domain controllers, models, migrations, routes
- [ ] Drop the `can_control_any_contract` migration (verify column removal first)
- [ ] Install `stancl/tenancy` v3: `composer require stancl/tenancy`
- [ ] Publish tenancy config: `php artisan vendor:publish --tag=tenancy`
- [ ] Configure `config/tenancy.php`:
      - Set `tenant_model` → `Modules\Tenant\App\Models\Tenant`
      - Remove `DatabaseTenancyBootstrapper` from `bootstrappers` (single-db mode)
      - Disable `CreateDatabase`, `MigrateDatabase`, `SeedDatabase` listeners
      - Set `id_generator` → `null` (use auto-increment IDs)
      - Set `central_domains` to the platform's own domain(s)
- [ ] Extend `Tenant` model with `Stancl\Tenancy\Database\Models\Tenant` + `HasDomains` trait
- [ ] Add `InitializeTenancyByDomainOrSubdomain` middleware to subdomain/domain routes
- [ ] Add `InitializeTenancyByRequestData` (header `X-Tenant-ID`) to API routes
- [ ] Implement `ResolveVendorTenantMiddleware` for `auth:vendor` routes
- [ ] Apply `BelongsToTenant` trait to all existing primary tenant-owned models
- [ ] Apply `BelongsToPrimaryModel` to all secondary models (access via parent only)
- [ ] Replace any `currentTenantId()` calls with `tenant('id')` package helper
- [ ] Replace any `Model::withoutGlobalScope(TenantScope::class)` with `withoutTenancy()`
- [ ] Run `php artisan migrate:fresh --seed` on a clean database to confirm
      all existing migrations pass
- [ ] Verify all active module routes load (`php artisan route:list`)
- [ ] Write smoke tests for: admin login, tenant admin login, user login,
      tenant resolution middleware
- [ ] Add `tenant_settings` table and `TenantSetting` model (extend Tenant module)
- [ ] Add `user_addresses` table and CRUD (extend User module)
- [ ] Define the `PaymentGatewayInterface` and `CarrierInterface` contracts
      in Core (no implementations yet)
- [ ] Document the ACL key naming convention for all future modules
- [ ] Set up Redis for queues (configure `QUEUE_CONNECTION=redis`)

**Exit criteria**: All existing tests pass, clean migrations, no dead code.

---

## Phase 1 — Product Catalog *(3–5 weeks)*

**Goal**: Tenant admins can manage their full product catalog.

### Modules: Category, Brand, Product

#### Week 1–2: Category & Brand
- [ ] Migrations: categories, category_translations, category_closures,
      brands, brand_translations
- [ ] Models, repositories, services, ACL configs
- [ ] Admin API: CRUD for categories and brands (platform moderation)
- [ ] Tenant API: CRUD for categories (tree), brands
- [ ] Public API: category tree, brand list
- [ ] Tests: tenant isolation, translations, slug uniqueness

#### Week 3–5: Product
- [ ] Migrations: attribute_groups, attributes, attribute_values, products,
      product_translations, product_category, product_images,
      product_variants, product_variant_attributes
- [ ] Models (Product, ProductVariant, Attribute, AttributeValue)
- [ ] Repositories, Services (ProductService, ProductVariantService,
      ProductVariantGeneratorService)
- [ ] Tenant API: full product CRUD, variant management, publish/unpublish,
      image upload, import, export
- [ ] Admin API: product list (cross-tenant), product moderation
- [ ] Public API: product list with filters, product detail, search
- [ ] FlashSalePriceResolver (stub — actual FlashSale module in Phase 2)
- [ ] Tests: product type logic, variant generation, pricing, slug uniqueness

---

## Phase 2 — Vendor, VendorAdmin & Content *(2–3 weeks)*

**Goal**: Vendor onboarding, vendor-admin workspace, and tenant content management.

### Modules: Vendor, VendorAdmin, Banner, FlashSale, FAQs, ContactMessage

- [ ] Vendor: migrations (`vendors`, `tenant_vendors`, `vendor_payout_accounts`),
      onboarding flow, approval workflow, tenant-vendor pivot management,
      admin API (list/approve/suspend), tenant API (invite/manage)
- [ ] VendorAdmin: migrations (`vendor_admins`, `vendor_admin_roles`),
      `auth:vendor` guard + `ResolveVendorTenantMiddleware`,
      vendor API (team management, role assignment, login with `X-Tenant-ID`)
- [ ] Banner: migrations, CRUD, public API, scheduled visibility
- [ ] FlashSale: migrations, campaign lifecycle, product eligibility,
      stock limit, activate/end scheduled jobs, price resolver integration
- [ ] FAQs: migrations, CRUD, public API
- [ ] ContactMessage: extract from Core, add assignment/reply workflow,
      tenant API for management, public API for submission

---

## Phase 3 — Cart, Wishlist, Coupons & Promotions *(2–3 weeks)*

**Goal**: Customers can save products, build carts, apply coupons and automatic promotions.

### Modules: Wishlist, Cart, Coupon, Promotion

- [ ] Wishlist: migrations, customer API (add/remove/list, move to cart)
- [ ] Cart: migrations, customer API (add/update/remove items, apply coupon,
      estimate shipping), cart merge on login, cart expiry job
- [ ] Coupon: migrations, ACL, tenant API (CRUD), coupon validation service,
      eligibility rules engine
- [ ] Promotion: migrations (`promotions`, `promotion_conditions`, `promotion_actions`),
      tenant API (CRUD), `PromotionEvaluatorService` (evaluates buy-X-get-Y,
      spend-and-save, free-gift rules automatically at cart total time)
- [ ] Shipping estimate endpoint (stubbed shipping rates)
- [ ] Tests: cart isolation, coupon rules, promotion stacking, stock validation,
      price snapshots

---

## Phase 4 — Orders & Inventory *(3–4 weeks)*

**Goal**: Customers can place orders. Inventory is tracked and reserved.

### Modules: Order, Inventory

#### Week 1–2: Inventory
- [ ] Migrations: inventory_locations, inventory_balances,
      inventory_reservations, inventory_movements, inventory_adjustments
- [ ] Models, repositories, InventoryService (reserve, release, confirm,
      adjust, transfer)
- [ ] Tenant API: location management, balance view, manual adjustment,
      movement history, export
- [ ] ReleaseExpiredReservationsJob (every minute)
- [ ] LowStockThresholdReached event + notification
- [ ] Tests: atomic reservation, race condition prevention, oversell prevention

#### Week 3–4: Order
- [ ] Migrations: orders, order_items, order_addresses,
      order_status_history, order_notes
- [ ] CheckoutService (full checkout flow orchestration)
- [ ] OrderService (status transitions, cancellation, notes)
- [ ] Customer API: checkout, order list, order detail, cancel
- [ ] Tenant API: order list, order detail, status update, notes, export
- [ ] Admin API: cross-tenant order view
- [ ] Events: OrderPlaced, OrderConfirmed, OrderCancelled, OrderDelivered
- [ ] Listeners: inventory confirmation, coupon confirmation, notifications
- [ ] Tests: full checkout flow, inventory reservation, status transitions,
      coupon confirmation, idempotency

---

## Phase 5 — Payments, Tax, Refund & Finance *(2–3 weeks)*

**Goal**: Customers can pay for orders. Tax is applied at checkout. Refunds and vendor finances are tracked.

### Modules: Payment, Tax, Refund, Commission, SettlementPayout

- [ ] Migrations: `payment_gateways`, `payment_intents`, `payments`, `payment_events`
- [ ] Migrations: `tax_classes`, `tax_zones`, `tax_zone_countries`, `tax_rates`
- [ ] Migrations: `refunds`, `refund_items`
- [ ] Migrations: `commissions`, `settlement_periods`, `settlements`, `payouts`
- [ ] PaymentGatewayFactory and driver implementations
  - CodGateway (first — no external dependency)
  - StripeGateway (second)
  - Additional gateways as required
- [ ] PaymentService: createIntent, confirmPayment, handleWebhook, refund
- [ ] TaxCalculationService: resolves tax class for product type + zone for delivery address
- [ ] RefundService: full/partial refund → reverses payment, optionally restocks inventory, optionally credits wallet
- [ ] CommissionService: `calculate()` called from `OnOrderItemConfirmedListener`, rate from `tenant_vendors`
- [ ] SettlementService: `createSettlement()` aggregates commissions by vendor + period, creates payout record
- [ ] Customer API: initiate payment, payment methods
- [ ] Tenant API: payment gateway configuration, transaction history, refund initiation, tax zone management, payout history
- [ ] Vendor API: commission history, settlement view
- [ ] Webhook endpoint with signature verification, idempotency, queued processing
- [ ] ProcessPaymentWebhookJob with retry + dead-letter logic
- [ ] RetryFailedPaymentWebhooksJob (scheduled)
- [ ] Tests: webhook signature, idempotency, payment state machine, refund flow,
      tax calculation, commission calculation, settlement aggregation

---

## Phase 6 — Shipping & Providers *(2 weeks)*

**Goal**: Tenant can configure shipping zones and integrate carriers. Orders get shipment records and tracking.

### Modules: Shipping, ShippingProvider

- [ ] Migrations: `shipping_zones`, `shipping_zone_regions`, `shipping_methods`,
      `shipping_rates`, `shipments`, `shipment_events`
- [ ] Migrations: `shipping_providers`, `tenant_shipping_providers` (credentials per tenant)
- [ ] ShippingCalculatorService: zone resolution by address + rate matching
- [ ] ShipmentService: create shipment, update status, add tracking
- [ ] CarrierInterface + first flat-rate implementation
- [ ] ShippingProviderService: manage tenant carrier credentials, dispatch rate/label API requests
- [ ] Tenant API: zone/method/rate management, shipment management, provider configuration
- [ ] Customer API: shipment status, tracking
- [ ] Carrier webhook endpoint with signature verification
- [ ] Tests: zone resolution, rate calculation, shipment lifecycle, carrier webhook

---

## Phase 7 — SEO, Storefront CMS & Search *(1–2 weeks)*

**Goal**: Storefronts are discoverable. Tenant admins manage static content. Full-text search is live.

### Modules: SEO, Storefront, Search

- [ ] SEO: migrations (`seo_metas`, `seo_redirects`), auto-generated XML sitemaps per tenant,
      robots.txt configuration, 301/302 redirect management with hit tracking,
      JSON-LD structured data service
- [ ] Storefront: migrations (`storefront_pages`, `storefront_menus`, `storefront_settings`),
      tenant API for pages/menus/settings, public API for page content
- [ ] Search: Scout integration with Meilisearch/OpenSearch,
      tenant-scoped product/category index, `SyncProductSearchIndexJob`
      triggered by Product Observer on publish/price/stock change
- [ ] GenerateSitemapJob (nightly at 02:30)
- [ ] HandleSeoRedirectsMiddleware on all public routes
- [ ] Tests: sitemap generation, redirect resolution, search result tenant isolation

---

## Phase 8 — Reporting, Analytics & Dashboard *(1–2 weeks)*

**Goal**: Tenant admins and platform admins can view commerce reports and dashboard widgets.

### Modules: CommerceReport, Dashboard

- [ ] ReportService: query builders for revenue, orders, inventory, coupons, payments
- [ ] DashboardService: aggregates widget data with cache key `dashboard:{guard}:{actor_id}:{tenant_id}`
- [ ] Tenant API: all tenant report endpoints with period filters, dashboard widget endpoints
- [ ] Vendor API: vendor-scoped revenue and order reports
- [ ] Admin API: platform aggregate reports
- [ ] Export support for all reports
- [ ] GenerateCommerceReportSnapshotsJob (daily at 01:00)
- [ ] Cache invalidation hooks on order/inventory/payment/review changes
- [ ] Tests: report query isolation, dashboard cache invalidation

---

## Phase 9 — Polish & Production Hardening *(ongoing)*

See [`documentation/ecommerce-roadmap.md`](../../ecommerce-roadmap.md) Phases 9–14 for
the extended plan covering Reviews, Gift Cards, Loyalty, Advanced Products,
Multi-Currency, Platform Operations, and final hardening.

MVP hardening tasks:

- [ ] Rate limiting on all public and auth endpoints
- [ ] API response caching (catalog, categories, brands)
- [ ] Feature flags per tenant (vendor marketplace, flash sales)
- [ ] Performance profiling — slow query log → add missing indexes
- [ ] Load testing: checkout, payment webhook, search endpoints
- [ ] Security audit (OWASP Top 10 review)
- [ ] API versioning finalized (`/api/v1/` prefix)

---

## Risks & Edge Cases

### Inventory Race Conditions
**Risk**: Two customers buy the last unit simultaneously.
**Mitigation**: Atomic SQL update with `WHERE available >= qty` check.
The first update succeeds; the second returns 0 rows → error to customer.

### Webhook Replay & Idempotency
**Risk**: Payment provider sends duplicate webhook events.
**Mitigation**: `payment_events.idempotency_key` has UNIQUE constraint.
Duplicate events are detected and return 200 without reprocessing.

### Cart Price Drift
**Risk**: Price changes after customer adds to cart; customer sees stale prices.
**Mitigation**: Always recalculate totals at checkout. Display a "prices may
have changed" warning if any item price differs from its snapshot.

### Order Total Manipulation
**Risk**: Client sends manipulated totals.
**Mitigation**: Server always calculates all totals. Payment intent is created
for the server-calculated amount. Any client-submitted totals are ignored.

### Tenant Isolation Breach
**Risk**: A bug exposes cross-tenant data.
**Mitigation**: Global TenantScope on all tenant-owned models + integration
tests asserting tenant isolation for every API endpoint.

### Flash Sale Oversell
**Risk**: `sold_count` exceeds `stock_limit` under concurrent load.
**Mitigation**: Atomic `INCREMENT WHERE sold_count < stock_limit` pattern,
same as inventory reservation.

### Payment Gateway Downtime
**Risk**: Payment provider is unavailable.
**Mitigation**: Return graceful 503 with "payment service unavailable" message.
Do NOT create the order until payment intent creation succeeds.

### Large Import Files
**Risk**: 50,000-row CSV import times out or OOMs.
**Mitigation**: Chunked processing in the import job (500 rows/chunk),
queued on `imports` queue, progress tracked in `job_batches`.

### Coupon Concurrent Use
**Risk**: Two users redeem the last use of a coupon simultaneously.
**Mitigation**: `UPDATE coupons SET used_count = used_count + 1 WHERE used_count < usage_limit_global`
— 0 rows updated means limit reached.

### Stale Search Index
**Risk**: Product deleted but still appears in search.
**Mitigation**: Product Observer fires `SyncProductSearchIndexJob` on any
status change, deletion, or unpublish.

### Currency Precision
**Risk**: Floating-point errors in total calculation.
**Mitigation**: Store all monetary values as `DECIMAL(10,2)`. All arithmetic
in PHP uses `bcmath` functions. Never use `float` for money.

---

## MVP Roadmap (Phases 0–9)

This document covers MVP phases 0–9 in full detail. The extended platform plan
(Phases 9–14: Reviews, Gift Cards, Loyalty, Advanced Products, Multi-Currency,
Platform Operations, and Production Hardening) is maintained in
[`documentation/ecommerce-roadmap.md`](../../ecommerce-roadmap.md).

```
Phase 0  — Foundation cleanup & conventions                      1–2 weeks
Phase 1  — Catalog: Category, Brand, Product, Pricing, Address   3–5 weeks
Phase 2  — Vendor, VendorAdmin, Content: Banner, FlashSale, FAQs 2–3 weeks
Phase 3  — Shopping: Wishlist, Cart, Coupon, Promotion           2–3 weeks
Phase 4  — Commerce: Orders & Inventory                          3–4 weeks
Phase 5  — Finance: Payment, Tax, Refund, Commission, Payouts    2–3 weeks
Phase 6  — Fulfillment: Shipping & ShippingProvider              2 weeks
Phase 7  — Discovery: SEO, Storefront CMS, Search               1–2 weeks
Phase 8  — Analytics: Reporting & Dashboard                      1–2 weeks
Phase 9  — Hardening (MVP launch readiness)                      ongoing

Total estimated build time for MVP: 18–27 weeks
```

**Deliverable after each phase:**
- All migrations passing on clean DB
- Feature tests covering authentication, authorization, tenant isolation,
  and happy-path flows
- API documentation updated in `documentation/api-reference.md`
- ACL config registered for all new permissions
