# E-Commerce Roadmap

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

## Phase 0 — Foundation Cleanup *(1–2 weeks)*

**Goal**: Remove cloned-over artifacts, stabilize active modules, establish
module conventions for all commerce work that follows.

**Marketplace-first priority update:** Before customer checkout launches,
complete the Auth, Vendor, VendorAdmin, Branch, Settings, ProductVariant,
Pricing, Address, Refund, Commission, Settlement/Payout, Search, Dashboard,
AuditLog, MediaUpload, ImportExport, Localization, SupportTicket, and
MarketplaceOperations plans enough that no module can bypass tenant isolation
or vendor-admin dual scoping.

- [ ] Audit all modules for transport/driver/HR/vehicle artifacts and delete them
- [ ] Drop the `can_control_any_contract` migration (verify column removal first)
- [ ] Run `php artisan migrate:fresh --seed` on a clean database — all must pass
- [ ] Verify all active module routes load (`php artisan route:list`)
- [ ] Add smoke tests: admin login, tenant admin login, user login, tenant resolver
- [ ] Add `tenant_settings` table — extend Tenant module
- [ ] Add `user_addresses` table — extend User module
- [ ] Build `TenantScope` global scope in Core and apply to all tenant-owned models
- [ ] Add `currentTenantId()` and `currentTenant()` helper functions
- [ ] Define `PaymentGatewayInterface` and `CarrierInterface` contracts in Core
- [ ] Document ACL key naming convention for all future modules
- [ ] Configure Redis for queues (`QUEUE_CONNECTION=redis`)
- [ ] Set up named queues: `critical`, `default`, `exports`, `imports`, `maintenance`

---

## Phase 1 — Product Catalog *(3–5 weeks)*

**Modules**: Category, Brand, Product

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

## Phase 2 — Promotions & Content *(2–3 weeks)*

**Modules**: Banner, FlashSale, FAQs, ContactMessage, Vendor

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

## Phase 3 — Cart, Wishlist & Coupons *(2–3 weeks)*

**Modules**: Wishlist, Cart, Coupon

**Deliverables**:
- Customers can save products to a wishlist and move items to cart
- Customers can add/update/remove cart items with real-time totals
- Customers can apply and remove coupon codes with server-side validation
- Shipping estimation from cart before checkout
- Guest carts with merge on login
- Cart expiry with inventory reservation cleanup

**Key technical work**:
- Coupon eligibility rules engine (`CouponValidationService`)
- Cart total recalculation service (subtotal, discount, tax, shipping estimate)
- `ReleaseExpiredReservationsJob` (every minute)
- `ExpireCartsJob` (every 15 minutes)
- Cart merge logic on authentication

---

## Phase 4 — Orders & Inventory *(3–4 weeks)*

**Modules**: Order, Inventory

**Deliverables**:
- Full checkout flow: validate → address → shipping → calculate totals → reserve stock → create order → initiate payment
- Order lifecycle with status transitions and history
- Customers can view order history and cancel eligible orders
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

## Phase 5 — Payments *(2–3 weeks)*

**Module**: Payment

**Deliverables**:
- Customers can pay via configured payment gateways (COD first, then Stripe, then others)
- Payment state is updated exclusively via signed webhooks
- Tenant admins can configure payment gateways and view transaction history
- Tenant admins can initiate refunds from the dashboard
- Platform admins can view cross-tenant payment health

**Key technical work**:
- `PaymentGatewayInterface` implementations: `CodGateway`, `StripeGateway`
- Webhook endpoint with signature verification and idempotency
- `ProcessPaymentWebhookJob` with retry + dead-letter handling
- `RetryFailedPaymentWebhooksJob` scheduled every 5 minutes
- Refund workflow with partial refund support

---

## Phase 6 — Shipping *(2 weeks)*

**Module**: Shipping

**Deliverables**:
- Tenant admins can configure shipping zones, methods, and rates
- Shipping rate is resolved during cart estimation and checkout
- Tenant admins can create shipment records and add tracking
- Customers can track their shipments
- Carrier webhook support for automated tracking updates (optional)

**Key technical work**:
- `ShippingCalculatorService`: zone resolution by address + rate matching
- `ShipmentService`: lifecycle management and event recording
- `CarrierInterface` abstraction for future carrier API integration

---

## Phase 7 — Reporting & Analytics *(1–2 weeks)*

**Module**: CommerceReport

**Deliverables**:
- Tenant admins can access all commerce reports with period filters
- Platform admins can view platform-wide aggregate metrics
- All reports exportable to CSV/Excel
- Dashboard widgets with 5-minute cache

**Key technical work**:
- `ReportService` with query builders per report type
- `GenerateCommerceReportSnapshotsJob` running daily at 01:00
- Cache invalidation hooks on order/inventory/payment changes

---

## Phase 7 — SEO & Storefront CMS *(1–2 weeks)*

**Modules**: SEO, Storefront

**Deliverables**:
- Auto-generated XML sitemaps per tenant
- Tenant-configurable robots.txt
- 301/302 redirect management with hit tracking
- JSON-LD structured data in product/category API responses
- Custom static pages (About, Terms, Privacy) with CMS editor
- Navigation menus (header/footer) manageable by tenant admin
- Announcement bar, maintenance mode, social links, cookie consent

**Key technical work**:
- `GenerateSitemapJob` (nightly at 02:30)
- `HandleSeoRedirectsMiddleware` on all public routes
- `MaintenanceModeMiddleware` returning 503 on demand
- `SeoStructuredDataService` injecting JSON-LD into API resources
- Default page seeding on tenant provisioning

---

## Phase 8 — Reporting *(1–2 weeks)*

**Module**: CommerceReport

*(Same as previously documented Phase 7)*

---

## Phase 9 — Reviews & Returns *(2–3 weeks)*

**Modules**: Review, Return

**Deliverables**:
- Customers can submit reviews with star ratings and photos
- Verified purchase badge for buyers
- Merchant reply to reviews
- Tenant admin can moderate (approve/reject) reviews
- Product rating summary (avg, distribution) on storefront
- Customers can request returns with item-level selection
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

## Phase 10 — Gift Cards & Loyalty *(2–3 weeks)*

**Modules**: GiftCard, Loyalty

**Deliverables**:
- Tenants can create gift cards and store credit
- Customers can redeem gift cards at checkout (stackable)
- Tenant admin can issue store credit as refund alternative
- Loyalty points earned on every confirmed purchase
- Points redeemable at checkout for discount
- Optional tier system (Silver/Gold/Platinum) with multipliers
- Points expiry with advance warning notification

**Key technical work**:
- `GiftCardService::redeem()` integrated into checkout total calculation
- `LoyaltyService::awardPoints()` called from `OnOrderConfirmedListener`
- Points confirmed/revoked based on order payment state
- `ExpireLoyaltyPointsJob` (daily)
- `AwardBirthdayPointsJob` (daily)

---

## Phase 11 — Advanced Products & Price Lists *(2–3 weeks)*

**Modules**: PriceList, extensions to Product

**Deliverables**:
- Customer groups (retail, wholesale, VIP) per tenant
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

**Module**: Currency extensions to Tenant/User

**Deliverables**:
- Multiple display currencies per tenant
- Exchange rates updated daily (API or manual)
- Customer currency preference stored in profile
- All price fields return `price_converted` in API responses
- Locale switcher respecting `supported_locales` per tenant
- RTL layout support for Arabic/Hebrew storefronts

---

## Phase 13 — Platform Operations *(2–3 weeks)*

**Modules**: AuditLog, Webhook (outbound), Subscription (optional)

**Deliverables**:
- Audit trail on all significant model changes
- Tenant-configured outbound webhooks for order/payment events
- Webhook delivery tracking with retry support
- (Optional) Recurring subscription orders with auto-billing

---

## Phase 14 — Production Hardening *(ongoing)*

- Rate limiting per tenant on all API surfaces
- API response caching (catalog endpoints)
- Search integration (Scout + Meilisearch) — move from Phase 8 to earlier if traffic demands
- Feature flags per tenant (full flag set from planning doc 21)
- Performance profiling — slow query log → missing indexes
- Load testing: checkout, payment webhook, search endpoints
- Security audit: OWASP Top 10 review, dependency scanning
- API versioning strategy (`/v1/` prefix)
- CDN integration for media assets

---

## Complete Module Build Order

```
Phase 0:  Foundation
Phase 1:  1. Category  2. Brand  3. Product
Phase 2:  4. Vendor  5. Banner  6. FlashSale  7. FAQs  8. ContactMessage
Phase 3:  9. Wishlist  10. Cart  11. Coupon
Phase 4:  12. Inventory  13. Order
Phase 5:  14. Payment  15. Tax
Phase 6:  16. Shipping
Phase 7:  17. SEO  18. Storefront
Phase 8:  19. CommerceReport
Phase 9:  20. Review  21. Return
Phase 10: 22. GiftCard  23. Loyalty
Phase 11: 24. PriceList  (+ Product extensions)
Phase 12: 25. Currency
Phase 13: 26. AuditLog  27. Webhook  28. Subscription (optional)
Phase 14: Hardening
```
