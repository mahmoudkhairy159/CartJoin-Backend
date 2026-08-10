# E-Commerce Roadmap

> **Tenancy foundation (Feature 077):** the canonical shared-database tenant
> context, automatic model scope, retained repository predicates, vendor
> workspace coverage, financial immutability, and tenant-aware background-work
> primitives have been implemented. Production enforcement remains gated by
> the recorded rollout/Octane verification and human-authorized full test run.

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Current status:** Phase 0 and Phase 1 (Auth, Tenant, Vendor, VendorAdmin) are
> done. Phase 2's Category and Brand are done; Product is still pending.
> Currency, Tax, FAQs, ContactMessage, and SupportTicket also shipped ahead of
> their originally-planned phase. See the
> [Module Status Matrix](README.md#module-status-matrix) for the live picture —
> checkboxes below are historical planning detail, not a live tracker.

## Phase 0 — Foundation Cleanup *(1–2 weeks)* ✅ Done

**Goal**: Remove cloned-over artifacts, stabilize active modules, establish
module conventions for all commerce work that follows.

**Marketplace-first priority update:** Before User checkout launches,
complete the Auth, Vendor, VendorAdmin, Settings,
Pricing, Address, Refund, Commission, Settlement/Payout, Search, Dashboard,
AuditLog, Core import/export, and SupportTicket plans enough that no module can
bypass tenant isolation or vendor-admin dual scoping.

- [ ] Audit all modules for transport/driver/HR/vehicle artifacts and delete them
- [ ] Drop the `can_control_any_contract` migration (verify column removal first)
- [ ] Install `stancl/tenancy` v3 (`composer require stancl/tenancy`); publish and configure for single-database mode:
      disable `DatabaseTenancyBootstrapper`, set `id_generator → null`, set `central_domains`
- [ ] Extend `Tenant` model with `Stancl\Tenancy\Database\Models\Tenant` and `HasDomains`
- [ ] Wire `InitializeTenancyByDomainOrSubdomain` on domain/subdomain routes,
      `InitializeTenancyByRequestData` (header `X-Tenant-ID`) on API routes
- [ ] Implement `ResolveVendorTenantMiddleware` for `auth:vendor-api` routes
- [ ] Apply `BelongsToTenant` trait to all primary tenant-owned models;
      `BelongsToPrimaryModel` to secondary models
- [ ] Run `php artisan migrate:fresh --seed` on a clean database — all must pass
- [ ] Verify all active module routes load (`php artisan route:list`)
- [ ] Add smoke tests: admin login, tenant admin login, user login, tenant resolver
- [ ] Add `tenant_settings` table — extend Tenant module
- [ ] Add `user_addresses` table — extend User module
- [ ] Define `PaymentGatewayInterface` and `CarrierInterface` contracts in Core
- [ ] Document ACL key naming convention for all future modules
- [ ] Configure Redis for queues (`QUEUE_CONNECTION=redis`)
- [ ] Set up named queues: `critical`, `default`, `exports`, `imports`, `maintenance`

---

## Phase 1 — Product Catalog *(3–5 weeks)* ◐ In progress

**Modules**: Category ✅, Brand ✅, Product ○ pending

**Deliverables**:
- Tenant admins can manage category trees (nested, translated, slug-based)
- Tenant admins can manage brands with media
- Tenant admins can create simple and variable products with variants, attributes,
  media, pricing, translations, and publication workflow
- Tenant admins can import/export products via CSV
- Public storefront can browse categories, brands, products with full filtering
- Platform admins can moderate catalog across tenants

**Key technical work**:
- Closure table for category trees
- Variant matrix auto-generation service (`ProductVariantGeneratorService`)
- `FlashSalePriceResolver` stub (returns regular price until Phase 2)
- Tenant-scoped slug and SKU uniqueness enforcement
- Compound indexes on `(tenant_id, status, published_at)` and `(tenant_id, slug)`

---

## Phase 2 — Promotions & Content *(2–3 weeks)* ◐ In progress

**Modules**: Banner ○, FlashSale ○, FAQs ✅, ContactMessage ✅, Vendor ✅ (VendorAdmin ✅ also shipped here)

**Deliverables**:
- Tenant admins can create banners with placement, schedule, and media
- Tenant admins can run timed flash sale campaigns with stock limits
- Storefront serves active banners and sale prices transparently
- Tenant admins can manage FAQ categories and FAQ items with translations
- Public contact form captures inquiries routed to tenant support
- Tenant admins can manage contact message assignments and replies
- Vendor onboarding, approval workflow, vendor-admin guard, and tenant-vendor relationship management

**Key technical work**:
- `FlashSalePriceResolver` fully wired into price resolution order
- Flash sale `sold_count` atomic increment on order confirmation
- Banner and flash sale activation/deactivation via scheduled jobs
- Idempotent contact message deduplication by IP + content hash

---

## Phase 3 — Cart, Wishlist, Coupons & Promotions *(2–3 weeks)*

**Modules**: Wishlist, Cart, Coupon, Promotion

**Deliverables**:
- Users can save products to a wishlist and move items to cart
- Users can add/update/remove cart items with real-time totals
- Users can apply and remove coupon codes with server-side validation
- Shipping estimation from cart before checkout
- Authenticated-user carts only (no guest/session carts)
- Cart expiry with inventory reservation cleanup
- Tenant admins can create automatic promotions (buy X get Y, spend-and-save, free gift) that apply without a coupon code

**Key technical work**:
- Coupon eligibility rules engine (`CouponValidationService`)
- Promotion rules engine (`PromotionEvaluatorService`) — evaluated after coupon, before tax
- Cart total recalculation service (subtotal, coupon discount, promotion discount, tax, shipping estimate)
- `ReleaseExpiredReservationsJob` (every minute)
- `ExpireCartsJob` (every 15 minutes)
- Cart merge logic on authentication

---

## Phase 4 — Orders & Inventory *(3–4 weeks)*

**Modules**: Order, Inventory

**Deliverables**:
- Full checkout flow: validate → address → shipping → calculate totals → reserve stock → create order → initiate payment
- Order lifecycle with status transitions and history
- Users can view order history and cancel eligible orders
- Tenant admins can manage orders, add notes, update status, export
- Inventory balances, reservations, and movements tracked per variant per location
- Tenant admins can run manual stock adjustments
- Low-stock notifications to tenant admins

**Key technical work**:
- Atomic inventory reservation (`UPDATE WHERE available >= qty`)
- `CheckoutService` orchestrating the full 8-step checkout flow
- `OrderService` with validated status transition machine
- `OrderPlaced`, `OrderConfirmed`, `OrderCancelled`, `OrderDelivered` events
- All listeners: inventory confirmation, coupon confirmation, notifications

---

## Phase 5 — Payments, Tax, Refunds & Finance *(2–3 weeks)*

**Modules**: Payment, Tax, Refund, Commission, SettlementPayout

**Deliverables**:
- Users can pay via configured payment gateways — **COD + bank transfer (manual) and Paymob (online) in this phase**; Stripe and Tap deferred
- Online payment state is updated exclusively via signed webhooks; manual payment state via an authenticated, recorded tenant admin action
- Buyers paying by bank transfer can upload proof; tenant admins approve or reject it
- Zero-total orders (100% coupon / gift card / loyalty) settle automatically and reach `paid`
- Tenant admins can configure payment gateways and view transaction history
- Tenant admins can preview and initiate refunds (full or partial); refunds may issue cash or store credit
- Refunds against manual gateways are tracked as `manual_pending` and closed by an explicit settle action
- Platform admins can view cross-tenant payment health
- Tax classes and zones applied to order totals at checkout
- Commission calculated per vendor-order-item according to tenant-vendor rate
- Settlement periods aggregate vendor earnings; payouts created and tracked per vendor

**Key technical work**:
- `PaymentGatewayInterface` with a `capabilities()` contract (online vs. manual) so the service never branches on provider names
- Driver implementations: `CodGateway`, `BankTransferGateway` (manual), `PaymobGateway` (online, HMAC-verified webhook, partial refunds)
- Webhook endpoint with signature verification and idempotency
- `ProcessPaymentWebhookJob` with retry + dead-letter handling
- `RetryFailedPaymentWebhooksJob` scheduled every 5 minutes
- Zero-total settlement via a synthetic `system_credit` capture
- Refund allocation: oldest-payment-first under `lockForUpdate()`, headroom reserving in-flight refunds, per-line net/tax split with remainder absorption
- Denormalized refund caches: `payments.refunded_amount/at`, `orders.refunded_total`, `order_items.refunded_amount/qty`
- `TaxCalculationService`: resolves tax class for product + zone for address
- `CommissionService::calculate()` triggered from `OnOrderItemConfirmed` listener
- `SettlementService::createSettlement()` aggregates commission records by vendor and period
- Refund workflow: partial refund → payout deduction + inventory restocking option
- **Follow-up (not in this phase's critical path):** scheduled reconciliation job for `pending` online refunds whose confirming webhook never arrived — poll, retry, then flag for manual review after N attempts. (`manual_pending` refunds are *not* in scope for this job — they are waiting on a human by design.)

**Planned, deferred to Tier 8:** the Invoice module (invoices, credit notes,
per-tenant gapless numbering) — see [modules/invoice.md](modules/invoice.md) and
spec `076-invoice`. Payment and Refund must leave its forward-compatible hooks in
place during this phase (notably `refund_items.tax_amount`, which cannot be
backfilled later).

---

## Phase 6 — Shipping & Providers *(2 weeks)*

**Modules**: Shipping, ShippingProvider

**Deliverables**:
- Tenant admins can configure shipping zones, methods, and rates
- Shipping rate is resolved during cart estimation and checkout
- Tenant admins can create shipment records and add tracking
- Users can track their shipments
- Tenant admins can integrate third-party carriers (DHL, FedEx, etc.) via ShippingProvider
- Carrier webhook support for automated tracking status updates

**Key technical work**:
- `ShippingCalculatorService`: zone resolution by address + rate matching
- `ShipmentService`: lifecycle management and event recording
- `CarrierInterface` abstraction with first implementation (e.g. flat-rate)
- `ShippingProviderService`: manages carrier credentials per tenant and dispatches rate/label requests
- Carrier webhook endpoint with signature verification

---

## Phase 7 — SEO, Storefront CMS & Search *(1–2 weeks)*

**Modules**: SEO, Storefront, Search

**Deliverables**:
- Auto-generated XML sitemaps per tenant
- Tenant-configurable robots.txt
- 301/302 redirect management with hit tracking
- JSON-LD structured data in product/category API responses
- Custom static pages (About, Terms, Privacy) with CMS editor
- Navigation menus (header/footer) manageable by tenant admin
- Announcement bar, maintenance mode, social links, cookie consent
- Full-text product and category search powered by Scout + Meilisearch/OpenSearch
- Tenant-scoped search indexes; results filtered by stock, price, category, brand

**Key technical work**:
- `GenerateSitemapJob` (nightly at 02:30)
- `HandleSeoRedirectsMiddleware` on all public routes
- `MaintenanceModeMiddleware` returning 503 on demand
- `SeoStructuredDataService` injecting JSON-LD into API resources
- Default page seeding on tenant provisioning
- `SyncProductSearchIndexJob` triggered by Product/ProductVariant Observer on any publish/price/stock change
- Search index includes: title, description, slug, category, brand, price, tags, is_active, tenant_id

---

## Phase 8 — Reporting & Analytics *(1–2 weeks)*

**Modules**: Reports, Dashboard

**Deliverables**:
- Tenant admins can access all commerce reports with period filters (revenue, orders, inventory, coupons, payments)
- Vendor admins can access their own revenue and order reports
- Platform admins can view platform-wide aggregate metrics
- All reports exportable to CSV/Excel
- Dashboard widgets with 5-minute cache per actor per tenant
- Pre-computed daily snapshots for period-comparison widgets

**Key technical work**:
- `ReportService` with query builders per report type
- `GenerateReportsSnapshotsJob` running daily at 01:00
- Cache invalidation hooks on order/inventory/payment changes
- `DashboardService` — aggregates widget data with cache key `dashboard:{guard}:{actor_id}:{tenant_id}`
- Dashboard cache invalidated on: new order, payment state change, inventory adjustment, new review

---

## Phase 9 — Reviews & Returns *(2–3 weeks)*

**Modules**: Review, Return

**Deliverables**:
- Users can submit reviews with star ratings and photos
- Verified purchase badge for buyers
- Merchant reply to reviews
- Tenant admin can moderate (approve/reject) reviews
- Product rating summary (avg, distribution) on storefront
- Users can request returns with item-level selection
- Tenant admin approves/rejects return requests
- Physical return tracked via carrier tracking number
- On receipt: restocking back to inventory
- Refund issued (cash, store credit, or exchange)

**Key technical work**:
- `product_rating_summaries` updated atomically by `ReviewObserver`
- `SendReviewRequestJob` fires 3 days after order delivery
- `ReturnService::restock()` calls `InventoryService::addStock()`
- Return number generation and status machine

---

## Phase 10 — Gift Cards, Loyalty & Store Wallet *(2–3 weeks)*

**Modules**: GiftCard, Loyalty, StoreCreditWallet

**Deliverables**:
- Tenants can create and sell gift cards (physical and digital)
- Users can redeem gift cards at checkout (stackable with coupons)
- Tenant admin can issue store credit as a refund alternative
- Store credit/wallet balance tracked per User per tenant; spendable at checkout
- Loyalty points earned on every confirmed purchase
- Points redeemable at checkout for a discount
- Optional tier system (Silver/Gold/Platinum) with point multipliers per tier
- Points expiry with advance warning notification

**Key technical work**:
- `GiftCardService::redeem()` integrated into checkout total calculation
- `StoreCreditWalletService` — debit/credit with immutable ledger records
- `LoyaltyService::awardPoints()` called from `OnOrderConfirmedListener`
- `LoyaltyService::revokePoints()` called on order cancellation/refund
- Points confirmed/revoked based on order payment state
- `ExpireLoyaltyPointsJob` (daily)
- `AwardBirthdayPointsJob` (daily)

---

## Phase 11 — Advanced Products & Price Lists *(2–3 weeks)*

**Modules**: PriceList, extensions to Product

**Deliverables**:
- User groups (retail, wholesale, VIP) per tenant
- Group-specific price lists override regular product prices
- Pre-order support (allow purchase before stock arrival)
- Backorder support (allow purchase when stock = 0)
- Volume/bulk pricing tiers per variant
- Min/max order quantity per variant
- Restock notification subscriptions for out-of-stock items
- Price drop alerts for wishlist items
- Recently viewed products (Redis, per session)
- Abandoned cart recovery emails (configurable delay)

---

## Phase 12 — Multi-Currency & i18n *(1–2 weeks)*

**Modules**: Currency extensions to Tenant/User

**Deliverables**:
- Multiple display currencies per tenant
- Exchange rates updated daily (external API or manual entry)
- User currency preference stored in profile
- All price fields return `price_converted` in API responses
- Locale switcher respecting `supported_locales` per tenant
- RTL layout support for Arabic/Hebrew storefronts
- Translation management UI for tenant admins to manage content in multiple locales
- Fallback locale chain: request locale → tenant default locale → platform default

---

## Phase 13 — Platform Operations *(2–3 weeks)*

**Modules**: AuditLog, Webhook (outbound), Subscription (optional)

**Deliverables**:
- Audit trail on all significant model changes (auth, role changes, settings, vendor approvals, product publish, order transitions, refunds, payouts, manual stock changes)
- Tenant-configured outbound webhooks for order/payment/shipment events
- Webhook delivery tracking with retry support and dead-letter queue
- Centralized media library with deduplication, CDN links, and malware scanning
- Bulk import/export for products, inventory, orders, Users — chunked async processing
- (Optional) Recurring subscription orders with auto-billing and renewal notifications

---

## Phase 14 — Production Hardening *(ongoing)*

**Modules finalized here**: RecommendationEngine, SupportTicket (advanced routing)

- Rate limiting per tenant on all API surfaces (login, checkout, coupon, webhook retry)
- API response caching for catalog endpoints (categories, brands, product listings)
- RecommendationEngine: collaborative filtering / "Users also bought" powered by order/view history
- SupportTicket: advanced routing rules, SLA timers, escalation to platform admin
- Feature flags per tenant (marketplace mode, vendor marketplace, flash sales, pre-orders)
- Performance profiling — slow query log per tenant → missing index detection
- Load testing: checkout, payment webhook, search, recommendation endpoints
- Security audit: OWASP Top 10 review, dependency scanning, webhook signature audit
- API versioning finalized (`/api/{admin|tenant|vendor|user}/v1/` prefix across all surfaces)
- CDN integration for media assets with signed URLs for private media

---

## Complete Module Build Order

```
Phase 0:  Foundation
Phase 1:  1. Category  2. Brand  3. Product (incl. variants)  4. Pricing  5. Address
Phase 2:  7. Vendor  8. VendorAdmin  9. Banner  10. FlashSale  11. FAQs  12. ContactMessage
Phase 3:  13. Wishlist  14. Cart  15. Coupon  16. Promotion
Phase 4:  17. Inventory  18. Order
Phase 5:  19. Payment  20. Tax  21. Refund  22. Commission  23. SettlementPayout
Phase 6:  24. Shipping  25. ShippingProvider
Phase 7:  26. SEO  27. Storefront  28. Search
Phase 8:  29. Reports  30. Dashboard
Phase 9:  31. Review  32. Return
Phase 10: 33. GiftCard  34. Loyalty  35. StoreCreditWallet
Phase 11: 36. PriceList  (+ Product extensions: pre-order, backorder, bundles)
Phase 12: 37. Currency
Phase 13: 39. AuditLog  40. Webhook
          43. Subscription (optional)
Phase 14: Hardening (Search→Scout/Meilisearch, RecommendationEngine, SupportTicket, rate limits, CDN)
```
