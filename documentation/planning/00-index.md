# Planning Documentation — Index

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

Complete architecture and implementation plan for the Laravel Multitenancy
E-Commerce platform.

[Store/Marketplace implementation status and cross-dashboard gaps](store-marketplace-implementation.md) tracks the current rollout separately from planned behavior.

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
| 19 | [User Retention & Search](19-customer-retention-search.md) | Abandoned cart, price alerts, user groups, Scout+Meilisearch, outbound webhooks |
| 20 | [Multi-Currency & i18n](20-multi-currency-internationalization.md) | Currency conversion, exchange rates, RTL, locale switching, subscriptions |
| 21 | [Platform Operations](21-platform-operations.md) | Audit log, media library, feature flags, async job tracker |
| 22 | [Marketplace Operations](22-marketplace-operations.md) | Versioned service policies, case/appeal fairness, evidence queues and producer boundaries |
| 23 | [Product Publication Review](23-product-publication-review.md) | Durable moderation receipts, publication permissions and material-edit review |
| 24 | [Shipment and Order Fulfillment](24-shipment-order-fulfillment.md) | Retained shipment evidence, quantity allocation and whole-order confirmation boundaries |
| 25 | [Order Reward Reconciliation](25-order-reward-reconciliation.md) | Collection, refunds and retained reward reconciliation |
| 26 | [Consent-Aware Growth](26-consent-aware-growth.md) | Separate customer purposes, dispatch boundaries and independently delivered growth slices |
| 27 | [Paid Item Basis](27-paid-item-basis.md) | Versioned actual-paid item contract for financial consumers |
| 28 | [Physical Tender Retention](28-physical-tender-retention.md) | Retained handoff evidence and attached checkout obligations |
| 29 | [Storefront Feature Controls](29-tenant-storefront-feature-controls.md) · [Design Baseline](29-storefront-design-baseline.md) | Tenant appearance, package-controlled features and the existing design baseline |
| 30 | [Cart Recovery Test Pilot](30-cart-recovery-test-pilot.md) | Default-off bounded recovery, consent checks and test acceptance limits |
| 31 | [Review Reminder Operations](31-review-reminder-operations.md) | Durable transport work, inspection and bounded operator recovery |
| 32 | [Customer Cohorts](32-retained-customer-cohorts.md) | Retained acquisition and qualifying-purchase populations, cutoffs and coverage |
| 33 | [Shopping Funnel](33-retained-shopping-funnel.md) | Optional recorded journeys and five-stage conversion; current release gates remain in progress |

## Quick Reference

### Module Priority

**✅ Implemented (15 modules)**
`Auth`, `Admin`, `Tenant`/`TenantAdmin`, `User`, `Vendor`, `VendorAdmin`,
`Area`, `Currency`, `Tax`, `Core`, `Brand`, `Category`, `FAQs`,
`SupportTicket`, `Notification` (infra)

**P0/P1 - Remaining Marketplace Foundation**
`Branch`, `Settings`, `Address`

**P1 - MVP Commerce Core (not yet built)**
`Product` (incl. variants), `Pricing`, `Search`,
`Wishlist`, `Cart`, `Coupon`, `Order`, `Inventory`, `Payment`, `Refund`,
`Shipping`, `SEO`, `CMS`, `Storefront`, `Dashboard`

**P1 — Post-Order (launch + 1 sprint)**
`Review`, `Return`

**P2 - Growth**
`Promotion`, `Banner`, `FlashSale`,
`Reports`, `GiftCard`, `Loyalty`, `PriceList`,
`StoreCreditWallet`, `Commission`, `SettlementPayout`, `AuditLog`,
`ShippingProvider`, `Webhook`

**P3 - Scale**
`ProductBundle`, `DigitalProduct`, `Subscription`,
`SearchAnalytics`, `RecommendationEngine`

> Canonical, always-current status source: [`README.md`](../README.md#module-status-matrix).

### Phase Summary (Full Platform)

> Canonical source: [`documentation/ecommerce-roadmap.md`](../ecommerce-roadmap.md)
> MVP detail (Phases 0–8): [`planning/12-implementation-roadmap.md`](12-implementation-roadmap.md)

```
Phase 0:  Foundation cleanup & conventions               (1–2 weeks)
Phase 1:  Catalog — Category, Brand, Product, Pricing    (3–5 weeks)
Phase 2:  Vendor, VendorAdmin, Content & Promotions      (2–3 weeks)
Phase 3:  Shopping — Wishlist, Cart, Coupon, Promotion   (2–3 weeks)
Phase 4:  Orders & Inventory                             (3–4 weeks)
Phase 5:  Payments, Tax, Refund, Commission, Payouts     (2–3 weeks)
Phase 6:  Shipping & ShippingProvider                    (2 weeks)
Phase 7:  SEO, Storefront CMS, Search                    (1–2 weeks)
Phase 8:  Reporting & Analytics, Dashboard               (1–2 weeks)
Phase 9:  Reviews & Returns                              (2–3 weeks)
Phase 10: Gift Cards, Loyalty, StoreCredit/Wallet        (2–3 weeks)
Phase 11: Advanced Products & Price Lists                (2–3 weeks)
Phase 12: Multi-Currency & i18n                          (1–2 weeks)
Phase 13: Platform Operations (AuditLog, Webhooks, etc.) (2–3 weeks)
Phase 14: Hardening & Scale                              (ongoing)
```

### Quick Reference Links
- Tenant isolation rules → [`multitenancy.md`](../multitenancy.md)
- Key architectural decisions → [`project-overview.md`](../project-overview.md)
- Guard and route mapping → [`ai-context.md`](../ai-context.md)
- Module dependencies → [`dependency-map.md`](../dependency-map.md)

- [Tenant storefront customization and package-controlled features](29-tenant-storefront-feature-controls.md) covers defaults, audience controls, subscription rules and release gates.

- [Recorded order operations: dispatch and cancellations](34-order-operations-performance.md) defines the next reporting implementation, historical evidence rules and release gates. This is planning, not shipped functionality.
