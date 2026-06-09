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
- [ ] Run `php artisan migrate:fresh --seed` on a clean database to confirm
      all existing migrations pass
- [ ] Verify all active module routes load (`php artisan route:list`)
- [ ] Write smoke tests for: admin login, tenant admin login, user login,
      tenant resolution middleware
- [ ] Add `tenant_settings` table and `TenantSetting` model (extend Tenant module)
- [ ] Add `user_addresses` table and CRUD (extend User module)
- [ ] Establish the shared `TenantScope` global scope class in Core module
- [ ] Add `currentTenantId()` helper function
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

## Phase 2 — Promotions & Content *(2–3 weeks)*

**Goal**: Tenant admins can manage banners, flash sales, FAQs, and contact workflows.

### Modules: Banner, FlashSale, FAQs, ContactMessage, Vendor (optional)

- [ ] Banner: migrations, CRUD, public API, scheduled visibility
- [ ] FlashSale: migrations, campaign lifecycle, product eligibility,
      stock limit, activate/end scheduled jobs, price resolver integration
- [ ] FAQs: migrations, CRUD, public API
- [ ] ContactMessage: extract from Core, add assignment/reply workflow,
      tenant API for management, public API for submission
- [ ] Vendor: migrations, onboarding flow, vendor-admin guard,
      approval workflow, vendor API

---

## Phase 3 — Cart, Wishlist & Coupons *(2–3 weeks)*

**Goal**: Customers can save products, build carts, apply coupons.

### Modules: Wishlist, Cart, Coupon

- [ ] Wishlist: migrations, customer API (add/remove/list, move to cart)
- [ ] Cart: migrations, customer API (add/update/remove items, apply coupon,
      estimate shipping), cart merge on login, cart expiry job
- [ ] Coupon: migrations, ACL, tenant API (CRUD), coupon validation service,
      eligibility rules engine
- [ ] Shipping estimate endpoint (stubbed shipping rates)
- [ ] Tests: cart isolation, coupon rules, stock validation, price snapshots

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

## Phase 5 — Payments *(2–3 weeks)*

**Goal**: Customers can pay for orders via configured payment gateways.

### Module: Payment

- [ ] Migrations: payment_gateways, payment_intents, payments,
      payment_events, refunds
- [ ] PaymentGatewayFactory and driver implementations
  - CodGateway (first — no external dependency)
  - StripeGateway (second)
  - Additional gateways as required
- [ ] PaymentService: createIntent, confirmPayment, handleWebhook, refund
- [ ] Customer API: initiate payment, payment methods
- [ ] Tenant API: payment gateway configuration, transaction history, refund initiation
- [ ] Webhook endpoint with signature verification, idempotency, queued processing
- [ ] ProcessPaymentWebhookJob with retry + dead-letter logic
- [ ] RetryFailedPaymentWebhooksJob (scheduled)
- [ ] Tests: webhook signature, idempotency, payment state machine, refund flow

---

## Phase 6 — Shipping *(2 weeks)*

**Goal**: Tenant can configure shipping zones. Orders get shipment records
and tracking.

### Module: Shipping

- [ ] Migrations: shipping_zones, shipping_zone_regions, shipping_methods,
      shipping_rates, shipments, shipment_events
- [ ] ShippingCalculatorService: zone resolution, rate calculation
- [ ] ShipmentService: create shipment, update status, add tracking
- [ ] Tenant API: zone/method/rate management, shipment management
- [ ] Customer API: shipment status, tracking
- [ ] Webhook support for carrier tracking (Phase 2 of Shipping)
- [ ] Tests: zone resolution, rate calculation, shipment lifecycle

---

## Phase 7 — Reporting & Analytics *(1–2 weeks)*

**Goal**: Tenant admins and platform admins can view commerce reports.

### Module: CommerceReport

- [ ] ReportService: query builders for each report type
- [ ] Dashboard stats endpoint
- [ ] Tenant API: all tenant report endpoints with period filters
- [ ] Admin API: platform aggregate reports
- [ ] Export support for all reports
- [ ] GenerateCommerceReportSnapshotsJob (daily)
- [ ] Cache strategy for dashboard widgets

---

## Phase 8 — Polish & Production Hardening *(ongoing)*

- [ ] Rate limiting on all public and auth endpoints
- [ ] API response caching (catalog, categories, brands)
- [ ] Search integration (Scout + Meilisearch)
- [ ] Feature flags per tenant (enable/disable vendor marketplace, flash sales)
- [ ] Webhook retry monitoring dashboard
- [ ] Performance profiling and query optimization (add missing indexes)
- [ ] Load testing key endpoints (checkout, payment webhook)
- [ ] Security audit (OWASP Top 10 review)
- [ ] API versioning strategy (v1 prefix, support both v1 and v2 during transition)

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

## Final Recommended Roadmap

```
Phase 0  — Foundation cleanup & conventions     1–2 weeks
Phase 1  — Product catalog (Category, Brand, Product)  3–5 weeks
Phase 2  — Promotions & content (Banner, FlashSale, FAQ, Contact, Vendor)  2–3 weeks
Phase 3  — Shopping (Wishlist, Cart, Coupon)    2–3 weeks
Phase 4  — Orders & Inventory                  3–4 weeks
Phase 5  — Payments                            2–3 weeks
Phase 6  — Shipping                            2 weeks
Phase 7  — Reporting                           1–2 weeks
Phase 8  — Hardening (ongoing)                 ongoing

Total estimated build time: 16–24 weeks for MVP
```

**Deliverable after each phase:**
- All migrations passing on clean DB
- Feature tests covering authentication, authorization, tenant isolation,
  and happy-path flows
- API documentation updated in `@documentation/api-reference.md`
- ACL config registered for all new permissions
