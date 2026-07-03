# Project Overview

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

## What This Is

**Laravel Multitenancy E-Commerce** is a Laravel 12 modular monolith that
provides a complete multi-tenant e-commerce SaaS platform on a single shared
database. Multiple independent businesses (tenants) run their own online stores
on shared infrastructure managed by a central platform owner.

## Actor Hierarchy

```
Platform Admin
  └── manages Tenants
        ├── Tenant Admins / Staff   (run the store)
        └── Users / Users       (end buyers)

Vendors  (independent organizations — many-to-many with Tenants)
  └── Vendor Admins               (manage their products/orders on approved tenants)
```

| Actor | Authentication Guard | Model | Primary Scope |
|---|---|---|---|
| Platform Admin | `auth:admin-api` | `Admin` | All tenants, platform-level config and moderation |
| Tenant Admin | `auth:tenant-api` | `TenantAdmin` | Their one tenant — catalog, orders, settings |
| **Vendor Admin** | **`auth:vendor-api`** | **`VendorAdmin`** | Their vendor's data, scoped per approved tenant |
| User | `auth:user-api` | `User` | Their own data within one tenant |

### Key Vendor Architecture Points
- A `Vendor` is a global independent organization — no `tenant_id` on the `vendors` table
- A vendor can be approved on **multiple tenants** via the `tenant_vendors` pivot
- Vendor admins have a **dedicated guard** (`auth:vendor-api`) and their own `vendor_admins` table
- A vendor admin logs in specifying which tenant workspace they want to enter (`X-Tenant-ID`)
- Vendor data queries are always dual-scoped: `vendor_id = auth.vendor_id AND tenant_id = current_tenant`

## Marketplace Operating Modes

The platform is designed as a marketplace first. A tenant may operate as a
single-seller storefront, but the architecture must still support vendors,
vendor admins, tenant-vendor approvals, commission, settlement, and strict
dual scoping for any vendor-managed data.

**Tenant-operated catalog:** Tenant admins manage their own catalog, inventory,
pricing, and fulfillment directly.

**Multi-vendor marketplace:** A tenant hosts many third-party vendors. Vendors
submit products for approval, vendor admins work through `auth:vendor-api`, orders
may route to multiple vendors, and commission/settlement workflows apply per
tenant-vendor relationship.

## Foundation & Marketplace Modules (Active — 16 modules)

| Module | Status | Core Responsibility |
|---|---|---|
| **Auth** | Active | Cross-cutting JWT auth for all 4 guards (admin/tenant/vendor/user) |
| **Admin** | Active | Platform admin auth, roles, permissions, tenant provisioning |
| **Tenant / TenantAdmin** | Active | Tenant org, branches, tenant admin RBAC, commerce settings |
| **User** | Active | User auth, profiles, addresses, notification preferences |
| **Vendor** | Active | Vendor CRUD, `tenant_vendors` approval workflow, documents, payout accounts |
| **VendorAdmin** | Active | Dedicated vendor guard, vendor-admin CRUD, vendor roles/permissions |
| **Area** | Active | Countries, states, cities — global geographic reference data |
| **Currency** | Active | Tenant currency configuration and exchange rates |
| **Tax** | Active | Tenant-scoped tax rates by code/country, translated names |
| **Core** | Active | Shared config, uploads, tags, colors, working hours |
| **Brand** | Active | Tenant-scoped brand records with translations and media |
| **Category** | Active | Tenant-scoped category trees with translations and SEO |
| **FAQs** | Active | Tenant-scoped help content with categories and translations |
| **ContactMessage** | Active | Storefront contact-form inquiries with tenant/admin status workflow |
| **SupportTicket** | Active | Support tickets with messages, attachments, links; int-backed status/priority enums |
| **Notification** | Active (infra) | Database, push (FCM), email, SMS notification delivery |

## Commerce Modules (To Build)

| Module | Priority | Core Responsibility |
|---|---|---|
| **Branch** | P0/P1 | Tenant physical/operational locations, opening hours, address |
| **Settings** | P0/P1 | Typed platform/tenant/vendor-tenant/user configuration registry |
| **Address** | P1 | Normalized address book, order-address snapshots, geocoding |
| **Product / ProductVariant** | P1 | Products, variants, attributes, pricing, media, publishing |
| **Pricing / PriceList** | P1/P2 | Price resolution order, tiered/group/wholesale pricing |
| **Search** | P1 | Full-text catalog search, facets, autocomplete, zero-result handling |
| **Wishlist** | P1 | User saved products, per-tenant isolation |
| **Cart** | P1 | Cart items, price snapshots, coupon attachment, checkout prep |
| **Coupon** | P1 | Coupon rules, eligibility engine, redemption tracking |
| **Order** | P1 | Order lifecycle, immutable snapshots, status history |
| **Inventory** | P1 | Stock balances, reservations, movements, adjustments |
| **Payment** | P1 | Gateway integration, webhook processing, refunds |
| **Refund** | P1 | Full/partial refunds, cash or store-credit issuance |
| **Shipping / ShippingProvider** | P1/P2 | Zones, methods, rates, shipments, carrier tracking |
| **CMS / Storefront / SEO** | P1 | Static pages, navigation, sitemaps, redirects, structured data |
| **Dashboard** | P1 | Role-specific KPIs and widgets (admin/tenant/vendor) |
| **Review** | P1 (post-launch) | Ratings, verified purchase, merchant reply, moderation |
| **Return** | P1 (post-launch) | RMA workflow, restocking, refund/exchange |
| **Marketplace Operations** | P1 | Cross-cutting vendor onboarding, moderation, dispute, SLA tooling |
| **Promotion** | P2 | Automatic discount rules (no coupon code required) |
| **Banner / FlashSale** | P2 | Promotional banners and timed sale campaigns |
| **Commission / SettlementPayout** | P2 | Per-vendor commission calc, settlement periods, payouts |
| **GiftCard / Loyalty / StoreCreditWallet** | P2 | Gift cards, points, tiers, store-credit ledger |
| **Reports / AuditLog** | P2 | Commerce analytics, change audit trail |
| **MediaUpload / ImportExport / Webhook** | P2 | Media library, bulk CSV I/O, outbound webhooks |
| **RecommendationEngine** | P3 | Related/frequently-bought-together, personalization |

> Canonical, always-current status source: [`documentation/README.md`](README.md#module-status-matrix).

## Key Architectural Decisions

| Decision | Choice | Reason |
|---|---|---|
| Multitenancy model | Single DB + `tenant_id` | Lower infra cost, simpler migrations |
| Tenant isolation enforcement | `BelongsToTenant` trait (via `stancl/tenancy`) | Automatic filtering, no manual WHERE |
| Order totals | Server-side only, immutable after placement | Prevents manipulation |
| Inventory reservation | Atomic DB UPDATE, no application locks | Race condition safe |
| Payment state | Webhook-driven only, not redirect callbacks | Webhooks are reliable, callbacks are spoofable |
| Product pricing | Server-resolved, flash sale → tier → regular | Consistent, manipulation-proof |
| Module structure | `nwidart/laravel-modules` per bounded area | Clear ownership, independent testing |
| Money precision | `DECIMAL(10,2)` + `bcmath` — no floats | Prevents precision errors |
| Coupon validation | Re-validate at checkout, not just at cart | Prevents stale coupon exploitation |

## Implementation Phases

```
Phase 0  Foundation cleanup & conventions      1-2 weeks   ✅ done
Phase 1  Auth, Tenant, Vendor, VendorAdmin     2-3 weeks   ✅ done
Phase 2  Catalog (Category, Brand, Product)    3-5 weeks   ◐ in progress — Category/Brand done, Product pending
Phase 3  Pricing, Promotions & CMS             2-3 weeks   ○ not started
Phase 4  Cart, Wishlist, Coupon                2-3 weeks   ○ not started
Phase 5  Orders, Inventory, Refunds, RMA       3-4 weeks   ○ not started
Phase 6  Payments, Shipping, Settlement        3-4 weeks   ○ not started
Phase 7  Search, Reporting, Dashboards         2-3 weeks   ○ not started
Phase 8  Security, scale, compliance           ongoing     ○ not started
```

> Full phase-by-phase detail with task checklists lives in
> [`ecommerce-roadmap.md`](ecommerce-roadmap.md); the always-current
> per-module status lives in [`README.md`](README.md#module-status-matrix).
