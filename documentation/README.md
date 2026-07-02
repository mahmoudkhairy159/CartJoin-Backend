# Laravel Multitenancy E-Commerce Documentation

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

A single-database multitenant e-commerce SaaS platform built on Laravel 12
modular monolith. Multiple tenants operate independent storefronts on shared
infrastructure managed by a central platform admin.

---

## Active Foundation Modules

| Module | Status | Responsibility |
|---|---|---|
| [Admin](modules/admin.md) | Active | Platform admin auth, roles, permissions, tenant moderation |
| [Area](modules/area.md) | Active | Countries, states, cities — global geographic reference |
| [ContactMessage](modules/contact-message.md) | Active | Storefront contact-form inquiries; tenant/admin status workflow |
| [Core](modules/core.md) | Active | Shared config, uploads, tags, colors, working hours |
| [Notification](modules/notification.md) | Active | Database, push, email, SMS notification infrastructure |
| [SupportTicket](modules/support-ticket.md) | Active | User/tenant/admin support tickets with messages, attachments, links |
| [Tenant](modules/tenant.md) | Active + extend | Tenant org, branches, roles, commerce settings |
| [User](modules/user.md) | Active + extend | User auth, profiles, addresses |

## Marketplace Modules (To Build)

| Module | Priority |
|---|---|
| Auth, Tenant, Vendor, VendorAdmin, Branch, Settings | P0/P1 - identity and marketplace foundation |
| Category, Brand, Product, ProductVariant, Pricing, Search | P1 - catalog and discovery |
| Wishlist, Cart, Coupon, Promotion, FlashSale | P1/P2 - shopping and merchandising |
| Order, Inventory, Payment, Refund, Shipping, ShippingProvider, Address | P1 - transaction and fulfillment |
| Tax, Commission, Settlement/Payout, StoreCredit/Wallet | P1/P2 - finance and marketplace accounting |
| CMS, Banner, FAQ, Review, Notification | P1/P2 - content, trust, and support |
| Dashboard, Reports, AuditLog, MediaUpload, ImportExport, RecommendationEngine, MarketplaceOperations | P1/P3 - operations and scale |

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
| [ecommerce-roadmap.md](ecommerce-roadmap.md) | 8-phase implementation roadmap with task checklists |
| [ai-context.md](ai-context.md) | AI assistant context: patterns, guards, enums, guardrails |

---

## Module Documentation

### Foundation Modules (Active)

| Module | Link |
|---|---|
| Admin | [modules/admin.md](modules/admin.md) |
| Area | [modules/area.md](modules/area.md) |
| Core | [modules/core.md](modules/core.md) |
| Notification | [modules/notification.md](modules/notification.md) |
| Tenant | [modules/tenant.md](modules/tenant.md) |
| User | [modules/user.md](modules/user.md) |

### Marketplace Foundation

| Module | Link |
|---|---|
| Auth | [modules/auth.md](modules/auth.md) |
| Vendor | [modules/vendor.md](modules/vendor.md) |
| Vendor Admin | [modules/vendor-admin.md](modules/vendor-admin.md) |
| Branch | [modules/branch.md](modules/branch.md) |
| Settings | [modules/settings.md](modules/settings.md) |
| Marketplace Operations | [modules/marketplace-operations.md](modules/marketplace-operations.md) |

### Catalog, Pricing, and Discovery

| Module | Link |
|---|---|
| Category | [modules/category.md](modules/category.md) |
| Brand | [modules/brand.md](modules/brand.md) |
| Product | [modules/product.md](modules/product.md) |
| Product Variant | [modules/product-variant.md](modules/product-variant.md) |
| Pricing | [modules/pricing.md](modules/pricing.md) |
| Price List | [modules/price-list.md](modules/price-list.md) |
| Search | [modules/search.md](modules/search.md) |
| Recommendation Engine | [modules/recommendation-engine.md](modules/recommendation-engine.md) |

### Shopping, Orders, and Fulfillment

| Module | Link |
|---|---|
| Wishlist | [modules/wishlist.md](modules/wishlist.md) |
| Cart | [modules/cart.md](modules/cart.md) |
| Coupon | [modules/coupon.md](modules/coupon.md) |
| Promotion | [modules/promotion.md](modules/promotion.md) |
| Order | [modules/order.md](modules/order.md) |
| Inventory | [modules/inventory.md](modules/inventory.md) |
| Payment | [modules/payment.md](modules/payment.md) |
| Refund | [modules/refund.md](modules/refund.md) |
| Shipping | [modules/shipping.md](modules/shipping.md) |
| Shipping Provider | [modules/shipping-provider.md](modules/shipping-provider.md) |
| Address | [modules/address.md](modules/address.md) |

### Content, Support, and Trust

| Module | Link |
|---|---|
| CMS | [modules/cms.md](modules/cms.md) |
| Banner | [modules/banner.md](modules/banner.md) |
| FlashSale | [modules/flash-sale.md](modules/flash-sale.md) |
| FAQ | [modules/faqs.md](modules/faqs.md) |
| ContactMessage | [modules/contact-message.md](modules/contact-message.md) |
| Support Ticket | [modules/support-ticket.md](modules/support-ticket.md) |
| Review & Rating | [modules/review.md](modules/review.md) |
| Returns & RMA | [modules/return.md](modules/return.md) |
| Notification | [modules/notification.md](modules/notification.md) |

### Finance, Operations, and Platform Services

| Module | Link |
|---|---|
| Tax | [modules/tax.md](modules/tax.md) |
| Commission | [modules/commission.md](modules/commission.md) |
| Settlement/Payout | [modules/settlement-payout.md](modules/settlement-payout.md) |
| GiftCard | [modules/gift-card.md](modules/gift-card.md) |
| Loyalty | [modules/loyalty.md](modules/loyalty.md) |
| Store Credit/Wallet | [modules/store-credit-wallet.md](modules/store-credit-wallet.md) |
| Dashboard | [modules/dashboard.md](modules/dashboard.md) |
| Reports | [modules/reports.md](modules/reports.md) |
| AuditLog | [modules/audit-log.md](modules/audit-log.md) |
| Media/Upload | [modules/media-upload.md](modules/media-upload.md) |
| Import/Export | [modules/import-export.md](modules/import-export.md) |
| Webhook | [modules/webhook.md](modules/webhook.md) |
| SEO | [modules/seo.md](modules/seo.md) |
| Storefront | [modules/storefront.md](modules/storefront.md) |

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
| [`Admin-APIs.postman_collection.json`](postman/Admin-APIs.postman_collection.json) | `admin-api` | `/api/admin/v1/` | 194 |
| [`Tenant-APIs.postman_collection.json`](postman/Tenant-APIs.postman_collection.json) | `tenant-api` | `/api/tenant/v1/` | 96 |
| [`User-APIs.postman_collection.json`](postman/User-APIs.postman_collection.json) | `user-api` | `/api/user/v1/` | 54 |
| [`Vendor-APIs.postman_collection.json`](postman/Vendor-APIs.postman_collection.json) | `vendor-api` | `/api/vendor/v1/` | 42 |

Environments (`postman/environments/`) define `{{adminUrl}}`, `{{tenantUrl}}`,
`{{userUrl}}`, `{{vendorUrl}}` plus token/credential variables for Local, Dev,
Staging, and Production. The collections are regenerated from the live route
files via the `postman/_build_*.cjs` scripts.

> **Scope note:** Identity, geo, core, notification, user-management, contact-message,
> and support-ticket modules are implemented today. The remaining e-commerce CRUD modules
> are scaffolded but ship empty route files — see [api-reference.md](api-reference.md)
> "Planned API surface" for the intended contract.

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
