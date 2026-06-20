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

- **For tenants**: a business can launch a full commerce operation without
  provisioning infrastructure — provisioned instantly by a platform admin.
- **For vendors**: sell across multiple stores from one identity, with
  per-tenant approval and commission tracking.
- **For the platform operator**: economies of scale on one database while
  guaranteeing each tenant's data privacy and independent operation.

## Actors (the people the software serves)

| Actor | Guard | Primary Goal |
|-------|-------|--------------|
| Platform Admin | `admin-api` (`auth:admin`) | Govern the whole platform: provision/suspend tenants, cross-tenant oversight, vendor dispute resolution. |
| Tenant Admin | `tenant-api` (`auth:tenant-admin`) | Run their own store: catalog, orders, customers, settings, staff roles. Zero visibility into other tenants. |
| Vendor Admin | `vendor` (planned) | Manage their vendor's products on approved tenants; dual-scoped to vendor + active tenant. Can hold sessions on multiple tenants at once. |
| Customer | `user-api` (`auth:api`) | Shop within a single tenant's store: browse, cart, checkout, track orders, review, returns, loyalty. Data private to the one store they shopped at. |
| Guest | (unauthenticated) | Browse storefront, use guest checkout, contact the tenant. |

See `documentation/business-requirements/*.md` for per-actor detailed needs
(platform-admin, tenant-admin, tenant-owner, vendor-admin, customer, guest-user,
marketing-manager, finance-admin, operations-admin, warehouse-manager,
content-manager, support-agent).

## Core Invariants (never compromise these)

1. **Tenant isolation**: no tenant ever sees or affects another tenant's data.
   A wrong-tenant resource request returns 404, not 403.
2. **Vendor dual-scoping**: a vendor admin's every action validates BOTH the
   vendor identity AND the active tenant's approval of that vendor.
3. **Tenant provisioning is instant**: a newly created tenant is immediately
   operational (default settings, tax class, storefront pages) without manual DB work.
4. **Tenant suspension is immediate**: a suspended tenant blocks all customer and
   tenant-admin access within 30 seconds.

## Product Phases (the roadmap)

Driven by `documentation/ecommerce-roadmap.md` and mirrored in `specs/NNN-*`:

- **Phase 0** (spec 001–002): Foundation — multitenancy hardening + auth/RBAC.
- **Phase 1** (spec 003): Product Catalog — categories, brands, products, variants.
- **Phase 2** (spec 004–005): Vendor marketplace + promotions/content.
- **Phase 3** (spec 006): Cart, wishlist, coupons.
- **Phase 4** (spec 007): Orders + inventory.
- **Phase 5** (spec 008): Payments, tax, refunds, commission, payouts.
- **Phase 6** (spec 009): Shipping + carriers.
- **Phase 7** (spec 010): SEO, storefront CMS, search.
- **Phase 8** (spec 011): Reporting + dashboards.
- **Phase 9** (spec 012): Reviews + returns.
- **Phase 10** (spec 013): Gift cards, loyalty, store wallet.
- **Phase 11** (spec 014): Price lists, pre-order/backorder, bulk pricing.
- **Phase 12** (spec 015): Multi-currency, i18n, RTL.
- **Phase 13** (spec 016): Platform ops — audit log, webhooks, media, import/export.

Every later phase depends on Phase 0. The build order is strict.

## What "Done" Means for the Product

A feature is done when: its spec's Success Criteria are met AND verified by a
testable outcome, its tenant isolation rules are enforced (constitution Principle
I), and it follows the module conventions (Principles II–III). A feature that
works functionally but leaks tenant data is NOT done.
