# Laravel Multitenancy E-Commerce Documentation

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

A single-database multitenant e-commerce SaaS platform built on Laravel 12
modular monolith. Multiple tenants operate independent storefronts on shared
infrastructure managed by a central platform admin.

---

## Implemented Modules (16)

Identity, marketplace-foundation, and initial-catalog modules are built and shipping today.

| Module | Status | Responsibility |
|---|---|---|
| [Auth](modules/auth.md) | Active | Cross-cutting JWT auth for all 4 guards (admin/tenant/vendor/user) |
| [Admin](modules/admin.md) | Active | Platform admin auth, roles, permissions, tenant moderation |
| [User](modules/user.md) | Active | User auth, profiles, addresses, notification preferences |
| [Tenant](modules/tenant.md) | Active | Tenant org, branches, tenant-admin RBAC, commerce settings |
| [TenantAdmin](modules/tenant.md) | Active | Tenant-scoped staff accounts, roles, permissions (see Tenant module) |
| [Vendor](modules/vendor.md) | Active | Vendor CRUD, tenant-vendor approval workflow, documents, payout accounts |
| [VendorAdmin](modules/vendor-admin.md) | Active | Dedicated vendor guard, vendor-admin CRUD, vendor roles/permissions |
| [Area](modules/area.md) | Active | Countries, states, cities — global geographic reference |
| [Currency](modules/currency.md) | Active | Tenant currency configuration and exchange rates |
| [Tax](modules/tax.md) | Active | Tenant-scoped tax rates by code/country, translated names |
| [Core](modules/core.md) | Active | Shared config, uploads, tags, colors, working hours |
| [Brand](modules/brand.md) | Active | Tenant-scoped brand records, translations, media |
| [Category](modules/category.md) | Active | Tenant-scoped category trees, translations, SEO |
| [FAQs](modules/faqs.md) | Active | Tenant-scoped FAQ categories/items with translations |
| [ContactMessage](modules/contact-message.md) | Active | Storefront contact-form inquiries; tenant/admin status workflow |
| [SupportTicket](modules/support-ticket.md) | Active | User/tenant/admin support tickets with messages, attachments, links |

> `Notification` infrastructure ships alongside these modules but is largely
> consumed by them rather than exposing its own CRUD surface; see
> [modules/notification.md](modules/notification.md).

## Commerce Modules (Scaffolded / Planned)

Most of these already have `Modules/<Name>/` folders with stub routes (and many
have migrations/models) — they are **Scaffolded**, not merely planned. See the
Module Status Matrix below for the per-module status.

| Module | Priority |
|---|---|
| MarketplaceOperations | P0/P1 - remaining marketplace-foundation gap (Settings shipped 2026-07-30; branches are implemented inside Tenant) |
| Product, Pricing, PriceList, Search | P1 - catalog and discovery |
| Wishlist, Cart, Coupon, Promotion, FlashSale | P1/P2 - shopping and merchandising |
| Order, Inventory, Payment, Refund, Shipping, ShippingProvider | P1 - transaction and fulfillment |
| Commission, Settlement/Payout, Wallet | P1/P2 - finance and marketplace accounting |
| CMS, Banner, Review, Return | P1/P2 - content, trust, and post-purchase |
| Dashboard, Reports, AuditLog, MediaUpload, Webhook, SEO, Storefront | P1/P3 - operations and platform services |
| GiftCard, Loyalty, RecommendationEngine | P2/P3 - retention and growth |

> Canonical, always-current status source: see the **Module Status Matrix**
> table below, which mirrors [project-overview.md](project-overview.md) and
> [planning/00-index.md](planning/00-index.md).

---

## Core Documentation

| Document | Description |
|---|---|
| [project-overview.md](project-overview.md) | Platform summary, actors, architecture decisions, phases |
| [architecture.md](architecture.md) | System architecture, layer responsibilities, module structure, caching |
| [multitenancy.md](multitenancy.md) | Tenant isolation strategy, BelongsToTenant trait, data rules, security checklist |
| [database.md](database.md) | Active and planned schema areas, indexes, migration order |
| [business-rules.md](business-rules.md) | Complete business rules for all domains |
| [business-requirements/README.md](business-requirements/README.md) | Business Requirement Specifications per guard and actor |
| [api-reference.md](api-reference.md) | Full API surface: Admin, Tenant, User, Public, Webhooks |
| [feature-development-guide.md](feature-development-guide.md) | Step-by-step guide for adding commerce modules |
| [dependency-map.md](dependency-map.md) | Module dependency graph and rules |
| [ecommerce-roadmap.md](ecommerce-roadmap.md) | 15-phase (0–14) implementation roadmap with task checklists |
| [ai-context.md](ai-context.md) | AI assistant context: patterns, guards, enums, guardrails |
| [AUDIT-REPORT.md](AUDIT-REPORT.md) | Documentation-vs-code audit: drift findings, spec scores, open questions |

---

## Module Status Matrix

Single source of truth for what's built vs planned. Update this table first
whenever a module ships — the summary tables above and in
[project-overview.md](project-overview.md) / [planning/00-index.md](planning/00-index.md)
should always agree with it.

**Status legend**

| Status | Meaning |
|---|---|
| **Active** | Full business logic implemented — routes, controllers, services, migrations live |
| **Scaffolded** | `Modules/<Name>/` folder exists; routes/controllers are stubs (many already ship migrations/models) |
| **Planned** | Spec exists in docs; no module folder yet |
| **Deferred** | Intentionally postponed (P3 / post-scale) |

### Marketplace Foundation

| Module | Status | Link |
|---|---|---|
| Auth | **Active** | [modules/auth.md](modules/auth.md) |
| Admin | **Active** | [modules/admin.md](modules/admin.md) |
| Tenant / TenantAdmin | **Active** | [modules/tenant.md](modules/tenant.md) |
| User | **Active** | [modules/user.md](modules/user.md) |
| Vendor | **Active** | [modules/vendor.md](modules/vendor.md) |
| Vendor Admin | **Active** | [modules/vendor-admin.md](modules/vendor-admin.md) |
| Area | **Active** | [modules/area.md](modules/area.md) |
| Core | **Active** | [modules/core.md](modules/core.md) |
| Notification | **Active** (infra) | [modules/notification.md](modules/notification.md) |
| Branch | **Active** (inside Tenant) | [modules/branch.md](modules/branch.md) — implemented as `TenantBranch` within the [Tenant](modules/tenant.md) module |
| Settings | Implemented — P0 | [modules/settings.md](modules/settings.md) |
| Marketplace Operations | Scaffolded — P1 | [modules/marketplace-operations.md](modules/marketplace-operations.md) |

### Catalog, Pricing, and Discovery

| Module | Status | Link |
|---|---|---|
| Category | **Active** | [modules/category.md](modules/category.md) |
| Brand | **Active** | [modules/brand.md](modules/brand.md) |
| Currency | **Active** | [modules/currency.md](modules/currency.md) |
| Tax | **Active** | [modules/tax.md](modules/tax.md) |
| Product | **Active** (audited `035`) | [modules/product.md](modules/product.md) |
| Pricing | Scaffolded — P1 | [modules/pricing.md](modules/pricing.md) |
| Price List | Scaffolded — P2 | [modules/price-list.md](modules/price-list.md) |
| Search | **Implemented** (Phase-1 MVP, `037-search`) | [modules/search.md](modules/search.md) |
| Recommendation Engine | Deferred — P3 | [modules/recommendation-engine.md](modules/recommendation-engine.md) |

### Shopping, Orders, and Fulfillment

| Module | Status | Link |
|---|---|---|
| Wishlist | Implemented (User guard) — P1 | [modules/wishlist.md](modules/wishlist.md) |
| Cart | Implemented (User guard) — P1 | [modules/cart.md](modules/cart.md) |
| Coupon | Scaffolded — P1 | [modules/coupon.md](modules/coupon.md) |
| Promotion | Scaffolded — P2 | [modules/promotion.md](modules/promotion.md) |
| Order | Implemented (Admin/Tenant/Vendor/User guards) — P1 | [modules/order.md](modules/order.md) |
| Inventory | Implemented — P1 | [modules/inventory.md](modules/inventory.md) |
| Payment | **Implemented** — P1 (admin/tenant/user/webhook surfaces; Paymob + manual gateways; webhook retry job exists but is not yet scheduled) | [modules/payment.md](modules/payment.md) |
| Refund | Scaffolded — P1 | [modules/refund.md](modules/refund.md) |
| Shipping | **Active** — P1 | [modules/shipping.md](modules/shipping.md) |
| Shipping Provider | **Active** — P2 | [modules/shipping-provider.md](modules/shipping-provider.md) |

### Content, Support, and Trust

| Module | Status | Link |
|---|---|---|
| FAQ | **Active** | [modules/faqs.md](modules/faqs.md) |
| ContactMessage | **Active** | [modules/contact-message.md](modules/contact-message.md) |
| Support Ticket | **Active** | [modules/support-ticket.md](modules/support-ticket.md) |
| CMS | Scaffolded — P1 | [modules/cms.md](modules/cms.md) |
| Banner | **Implemented** (audited `038-banner-audit`) | [modules/banner.md](modules/banner.md) |
| FlashSale | **Implemented** (audited `040-flash-sale-audit`) | [modules/flash-sale.md](modules/flash-sale.md) |
| Review & Rating | Scaffolded — P1 (post-launch) | [modules/review.md](modules/review.md) |
| Returns & RMA | Scaffolded — P1 (post-launch; folder is `Modules/OrderReturn`) | [modules/return.md](modules/return.md) |

### Finance, Operations, and Platform Services

| Module | Status | Link |
|---|---|---|
| Commission | Implemented (specs/057) — full engine: resolution, capture, reversal, settlement, 3 API surfaces | [modules/commission.md](modules/commission.md) |
| Settlement/Payout | Scaffolded — P2 | [modules/settlement-payout.md](modules/settlement-payout.md) |
| Invoice (invoices, credit notes) | Planned — P2 (no module folder yet; spec `076-invoice`, Tier 8) | [modules/invoice.md](modules/invoice.md) |
| GiftCard | Scaffolded — P2 | [modules/gift-card.md](modules/gift-card.md) |
| Loyalty | Scaffolded — P2 | [modules/loyalty.md](modules/loyalty.md) |
| Wallet (store credit) | Scaffolded — P2; implementation replanned 2026-08-06 | [modules/wallet.md](modules/wallet.md) |
| Dashboard | Scaffolded — P1 | [modules/dashboard.md](modules/dashboard.md) |
| Reports | Scaffolded — P2 | [modules/reports.md](modules/reports.md) |
| AuditLog | Implemented — P2 | [modules/audit-log.md](modules/audit-log.md) |
| Media/Upload | Implemented MVP — P2 | [modules/media-upload.md](modules/media-upload.md) |
| Webhook | Scaffolded — P2 | [modules/webhook.md](modules/webhook.md) |
| SEO | Scaffolded — P1 | [modules/seo.md](modules/seo.md) |
| Storefront | Scaffolded — P1 | [modules/storefront.md](modules/storefront.md) |
| Subscription (tenant SaaS billing) | Planned — P2 (no module folder yet) | [modules/subscription.md](modules/subscription.md) |

---

## Workflow Documentation

| Workflow | Link |
|---|---|
| Authentication | [workflows/authentication.md](workflows/authentication.md) |
| User (buyer) management | [workflows/customer-management.md](workflows/customer-management.md) |
| User account management | [workflows/user-management.md](workflows/user-management.md) |
| Tenant management | [workflows/tenant-management.md](workflows/tenant-management.md) |
| Product catalog | [workflows/product-catalog.md](workflows/product-catalog.md) |
| Order & checkout | [workflows/order-checkout.md](workflows/order-checkout.md) |
| Payment flow | [workflows/payment-flow.md](workflows/payment-flow.md) |
| Notification flow | [workflows/notification-flow.md](workflows/notification-flow.md) |

---

## Diagrams

| Diagram | Link |
|---|---|
| System architecture | [diagrams/architecture.md](diagrams/architecture.md) |
| Database ERD | [diagrams/database-erd.md](diagrams/database-erd.md) |
| Module dependencies | [diagrams/module-dependencies.md](diagrams/module-dependencies.md) |
| Request flow | [diagrams/request-flow.md](diagrams/request-flow.md) |
| Tenant flow | [diagrams/tenant-flow.md](diagrams/tenant-flow.md) |

---

## Planning Documentation

Detailed architecture and implementation plans (created before any module is built):

| Document | Covers |
|---|---|
| [planning/00-index.md](planning/00-index.md) | Master planning index |
| [planning/01-business-domain-analysis.md](planning/01-business-domain-analysis.md) | Actor hierarchy, business model options, module decisions |
| [planning/02-module-structure.md](planning/02-module-structure.md) | Module responsibilities, dependency map |
| [planning/03-database-schema.md](planning/03-database-schema.md) | Every table, field, index, tenant isolation rules |
| [planning/04-auth-authorization.md](planning/04-auth-authorization.md) | Guards, RBAC, policies, middleware, ACL keys |
| [planning/05-product-catalog.md](planning/05-product-catalog.md) | Product types, category trees, variants, pricing |
| [planning/06-cart-checkout-order.md](planning/06-cart-checkout-order.md) | Checkout flow, order state machine, inventory reservation |
| [planning/07-payment-shipping.md](planning/07-payment-shipping.md) | Gateway abstraction, webhooks, refunds, shipping calculation |
| [planning/08-promotions-coupons.md](planning/08-promotions-coupons.md) | Coupon rules engine, flash sales, banner placements |
| [planning/09-api-code-structure.md](planning/09-api-code-structure.md) | Route organization, service/repository/DTO patterns |
| [planning/10-events-jobs-queues.md](planning/10-events-jobs-queues.md) | Domain events, listeners, scheduled jobs, queue strategy |
| [planning/11-reporting-notifications.md](planning/11-reporting-notifications.md) | Report types, notification strategy, import/export |
| [planning/12-implementation-roadmap.md](planning/12-implementation-roadmap.md) | Phases, task lists, risks, edge cases, timeline |

---

## API & Postman

The API surface is documented in [api-reference.md](api-reference.md).
Importable Postman collections and environments live in
[`postman/`](postman/):

| Collection | Guard | Base prefix | Requests |
|---|---|---|---|
| [`Admin APIs.postman_collection.json`](postman/Admin%20APIs.postman_collection.json) | `admin-api` | `/api/admin/v1/` | 235 |
| [`Tenant APIs.postman_collection.json`](postman/Tenant%20APIs.postman_collection.json) | `tenant-api` | `/api/tenant/v1/` | 130 |
| [`User APIs.postman_collection.json`](postman/User%20APIs.postman_collection.json) | `user-api` | `/api/user/v1/` | 65 |
| [`Vendor APIs.postman_collection.json`](postman/Vendor%20APIs.postman_collection.json) | `vendor-api` | `/api/vendor/v1/` | 53 |

Environments (`postman/environments/`) define `{{adminUrl}}`, `{{tenantUrl}}`,
`{{userUrl}}`, `{{vendorUrl}}` plus token/credential variables for Local, Dev,
Staging, and Production. The collections are regenerated from the live route
files via the `postman/_build_*.cjs` scripts.

> **Scope note:** Identity, geo, core, notification, user-management, contact-message,
> and support-ticket modules are implemented today. The remaining e-commerce CRUD modules
> are scaffolded — empty route files except a default stub `apiResource` in `user-api.php` —
> see [api-reference.md](api-reference.md) "Planned API surface" for the intended contract.

---

## Quick Reference

| Topic | Canonical source |
|---|---|
| Tenant isolation rules, BelongsToTenant trait, vendor scoping | [multitenancy.md](multitenancy.md) |
| Key architectural decisions | [project-overview.md](project-overview.md) |
| Guards, route files, enum values, money handling, queue names | [ai-context.md](ai-context.md) |
| Module dependency graph | [dependency-map.md](dependency-map.md) |
| Full phase-by-phase build order | [ecommerce-roadmap.md](ecommerce-roadmap.md) |
| MVP phase detail with task checklists | [planning/12-implementation-roadmap.md](planning/12-implementation-roadmap.md) |
