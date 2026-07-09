# Product

> Reference for `/speckit.specify` and `/speckit.plan`. The product vision, actors,
> and business context that every feature should serve.

## What We Are Building

A **multitenant e-commerce marketplace platform**. One deployment hosts many
independent businesses (tenants). Each tenant runs its own storefront, catalog,
customers, and orders in complete isolation from every other tenant — on a single
shared database for operational efficiency.

Vendors are **global** organizations (not owned by any tenant) that can be approved
onto one or more tenants and sell through those tenants' stores, earning revenue
minus a per-tenant commission rate. This makes the platform a marketplace, not
just a multi-store SaaS.

## Why It Matters

- **For tenants**: launch a full commerce operation without provisioning
  infrastructure — provisioned instantly by a platform admin.
- **For vendors**: sell across multiple stores from one identity, with
  per-tenant approval and commission tracking.
- **For the platform operator**: economies of scale on one database while
  guaranteeing each tenant's data privacy and independent operation.

## Actors (the people the software serves)

| Actor | Guard | Primary Goal |
|-------|-------|--------------|
| Platform Admin | `admin-api` | Govern the whole platform: provision/suspend tenants, cross-tenant oversight, vendor dispute resolution. |
| Tenant Admin | `tenant-api` | Run their own store: catalog, orders, customers, settings, staff roles. Zero visibility into other tenants. |
| Vendor Admin | `vendor-api` | Manage their vendor's products on approved tenants; dual-scoped to vendor + active tenant (`X-Tenant-ID`). Can hold sessions on multiple tenants. |
| Customer | `user-api` | Shop within a single tenant's store: browse, cart, checkout, track orders, review, returns, loyalty. |
| Guest | (unauthenticated) | Browse storefront, use guest checkout, contact the tenant. |

Per-actor detailed needs: `documentation/business-requirements/*.md`
(platform-admin, tenant-admin, tenant-owner, vendor-admin, customer, guest-user,
marketing-manager, finance-admin, operations-admin, warehouse-manager,
content-manager, support-agent).

## Core Invariants (never compromise these)

1. **Tenant isolation**: no tenant ever sees or affects another tenant's data.
   A wrong-tenant resource request returns **404**, not 403.
2. **Vendor dual-scoping**: every vendor admin action validates BOTH the vendor
   identity AND the active tenant's approval of that vendor.
3. **Tenant provisioning is instant**: a newly created tenant is immediately
   operational (default settings, tax class, storefront pages) without manual DB work.
4. **Tenant suspension is immediate**: a suspended tenant blocks all customer and
   tenant-admin access within 30 seconds.

## Product Phases (the roadmap)

Driven by `documentation/ecommerce-roadmap.md` (15 phases, 0–14). The
**module-level spec rollout** is tracked in `specs/SPEC-KIT-BACKLOG.md` with
dependency tiers — that file is the live execution order for spec-kit work.

| Phase | Focus | Representative modules |
|-------|-------|------------------------|
| 0 | Foundation cleanup, multitenancy hardening | Core, Auth, Tenant, Settings |
| 1 | Product catalog | Category, Brand, Product, Pricing |
| 2 | Promotions & content | Banner, FlashSale, Faqs, Vendor |
| 3 | Cart, wishlist, coupons, promotions | Wishlist, Cart, Coupon, Promotion |
| 4 | Orders & inventory | Order, Inventory |
| 5 | Payments, tax, refunds, commission | Payment, Refund, Tax, Commission |
| 6 | Shipping & carriers | Shipping, ShippingProvider |
| 7 | SEO, storefront, CMS, search | Seo, Storefront, Cms, Search |
| 8 | Reporting & dashboards | Reports, Dashboard |
| 9 | Reviews & returns | Review, OrderReturn |
| 10 | Gift cards, loyalty, wallet | GiftCard, Loyalty, Wallet |
| 11 | Price lists, advanced pricing | PriceList |
| 12 | Multi-currency, i18n | Currency |
| 13 | Platform ops | AuditLog, Webhook, MediaUpload, ImportExport, MarketplaceOperations |
| 14 | Hardening & scale | RecommendationEngine, performance, security |

Later phases depend on earlier ones. The build order in the backlog respects
`documentation/dependency-map.md`.

## Spec Types

- **AUDIT** — module has real code today; spec documents current behavior,
  compliance gaps vs `documentation/` and the constitution, and the refactor plan.
- **IMPLEMENT** — module is scaffolded or missing; spec is written from
  `documentation/modules/<name>.md` and reference implementations.

## What "Done" Means for the Product

A feature is done when: its spec's Success Criteria are met AND verified by a
testable outcome, its tenant isolation rules are enforced (constitution Principle
I), and it follows the module conventions (Principles II–III). A feature that
works functionally but leaks tenant data is NOT done.
