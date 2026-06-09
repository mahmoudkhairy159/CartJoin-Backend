# Planning Documentation — Index

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

Complete architecture and implementation plan for the Laravel Multitenancy
E-Commerce platform.

## Documents

### Foundation Planning
| # | Document | Covers |
|---|---|---|
| 01 | [Business Domain Analysis](01-business-domain-analysis.md) | Actor hierarchy, business model options, module keep/remove decisions |
| 02 | [Module Structure](02-module-structure.md) | Final module list, responsibilities, internal structure, dependency graph |
| 03 | [Database Schema](03-database-schema.md) | All tables, key fields, indexes, tenant isolation strategy, migration order |
| 04 | [Auth & Authorization](04-auth-authorization.md) | Guards, RBAC, policies, middleware, roles & permissions, security rules |
| 05 | [Product Catalog](05-product-catalog.md) | Product types, category trees, variants, attributes, pricing, publishing |
| 06 | [Cart, Checkout & Orders](06-cart-checkout-order.md) | Cart lifecycle, checkout flow, order state machine, inventory reservation |
| 07 | [Payment & Shipping](07-payment-shipping.md) | Gateway abstraction, webhook processing, refunds, shipping zones & rates |
| 08 | [Coupons & Promotions](08-promotions-coupons.md) | Coupon types, eligibility rules, flash sale pricing, banner placements |
| 09 | [API & Code Structure](09-api-code-structure.md) | Route organization, controllers, services, repositories, DTOs, resources |
| 10 | [Events, Jobs & Queues](10-events-jobs-queues.md) | Domain events, listeners, scheduled jobs, queue strategy, retry/DLQ |
| 11 | [Reporting & Notifications](11-reporting-notifications.md) | Report types, dashboard, notification strategy, import/export patterns |
| 12 | [Implementation Roadmap](12-implementation-roadmap.md) | Original 8-phase roadmap, task lists, risks, edge cases |

### Extended Platform Planning
| # | Document | Covers |
|---|---|---|
| 13 | [Gap Analysis](13-gap-analysis.md) | Full comparison vs Amazon/Shopify, all missing features by domain, revised module list |
| 14 | [Reviews & Returns](14-reviews-returns.md) | Review/rating system, verified purchase, Q&A, RMA workflow, restocking |
| 15 | [Tax Strategy](15-tax-strategy.md) | Tax classes, zones, rates, VAT/GST calculation, B2B exemptions, invoicing |
| 16 | [Gift Cards & Loyalty](16-gift-cards-loyalty.md) | Gift cards, store credit, loyalty points, tiers, expiry, birthday rewards |
| 17 | [SEO & Storefront CMS](17-seo-storefront-cms.md) | XML sitemaps, robots.txt, redirects, JSON-LD, custom pages, menus, maintenance mode |
| 18 | [Advanced Product Features](18-advanced-product-features.md) | Pre-orders, backorders, bundles, digital products, bulk pricing, min/max qty, restock alerts |
| 19 | [Customer Retention & Search](19-customer-retention-search.md) | Abandoned cart, price alerts, customer groups, Scout+Meilisearch, outbound webhooks |
| 20 | [Multi-Currency & i18n](20-multi-currency-internationalization.md) | Currency conversion, exchange rates, RTL, locale switching, subscriptions |
| 21 | [Platform Operations](21-platform-operations.md) | Audit log, media library, feature flags, async job tracker |

## Quick Reference

### Module Priority

**P0/P1 - Marketplace Foundation**
`Auth`, `Tenant`, `Vendor`, `VendorAdmin`, `Branch`, `Settings`,
`MarketplaceOperations`

**P1 - MVP Commerce Core**
`Category`, `Brand`, `Product`, `ProductVariant`, `Pricing`, `Search`,
`Wishlist`, `Cart`, `Coupon`, `Order`, `Inventory`, `Payment`, `Refund`,
`Shipping`, `Address`, `Tax`, `SEO`, `CMS`, `Storefront`

**P1 — Post-Order (launch + 1 sprint)**
`Review`, `Return`

**P2 - Growth**
`Promotion`, `Banner`, `FlashSale`, `FAQ`, `ContactMessage`, `SupportTicket`,
`CommerceReport`, `Dashboard`, `GiftCard`, `Loyalty`, `PriceList`,
`StoreCreditWallet`, `Commission`, `SettlementPayout`, `AuditLog`,
`MediaUpload`, `ImportExport`, `Localization`, `ShippingProvider`, `Webhook`

**P3 - Scale**
`ProductBundle`, `DigitalProduct`, `Subscription`, `Currency`,
`SearchAnalytics`, `RecommendationEngine`

### Phase Summary (Full Platform)
```
Phase 0:  Foundation cleanup                  (1–2 weeks)
Phase 1:  Auth, Vendor, Branch, Settings      (2-3 weeks)
Phase 2:  Catalog, Pricing, Search            (3-5 weeks)
Phase 3:  Promotions & content                (2-3 weeks)
Phase 4:  Cart, Wishlist, Coupon              (2-3 weeks)
Phase 5:  Orders, Inventory, Refunds, RMA     (3-4 weeks)
Phase 6:  Payments, Tax, Commission, Payouts  (3-4 weeks)
Phase 7:  Shipping and providers              (2 weeks)
Phase 8:  SEO, CMS, Storefront                (1-2 weeks)
Phase 9:  Reporting, Dashboard, AuditLog      (1-2 weeks)
Phase 10: Reviews, Support, Notifications     (2-3 weeks)
Phase 11: Gift Cards, Wallet, Loyalty         (2-3 weeks)
Phase 12: Advanced Products & Price Lists     (2-3 weeks)
Phase 13: Multi-Currency & i18n               (1-2 weeks)
Phase 14: Subscriptions, Webhooks, Recs       (2-3 weeks)
Phase 15: Hardening & Scale                   (ongoing)
```

### Tenant Isolation Rules
1. All tenant tables have `tenant_id`
2. Customer tables have both `tenant_id` and `user_id`
3. Global scope `TenantScope` enforces filtering automatically
4. Unique constraints scoped: `UNIQUE(tenant_id, slug/sku/code)`
5. Never accept `tenant_id` from request body — always derive from middleware

### Key Architectural Decisions
- **Single DB, tenant_id scoping** — no schema-per-tenant
- **Immutable order snapshots** — order items store copied prices, not FKs
- **Webhook-driven payment state** — never trust redirect callbacks
- **Atomic inventory reservation** — DB-level UPDATE with availability check
- **Server-side price calculation** — client totals are never trusted
- **Coupon re-validation at checkout** — not just at cart application
