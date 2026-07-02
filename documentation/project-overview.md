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

## Foundation Modules (Active)

| Module | Status | Core Responsibility |
|---|---|---|
| **Admin** | Active | Platform admin auth, roles, permissions, tenant provisioning |
| **Area** | Active | Countries, states, cities — global geographic reference data |
| **ContactMessage** | Active | Storefront contact-form inquiries with tenant/admin status workflow |
| **Core** | Active | Shared config, uploads, tags, colors, working hours |
| **Notification** | Active | Database, push (FCM), email, SMS notification delivery |
| **SupportTicket** | Active | Support tickets with messages, attachments, links; int-backed status/priority enums |
| **Tenant** | Active | Tenant org, branches, tenant admin RBAC, commerce settings |
| **User** | Active | User auth, profiles, addresses, notification preferences |

## Commerce Modules (To Build)

| Module | Priority | Core Responsibility |
|---|---|---|
| **Category** | P1 | Tenant-scoped category trees with translations and SEO |
| **Brand** | P1 | Tenant-scoped brand records with media |
| **Product** | P1 | Products, variants, attributes, pricing, media, publishing |
| **Wishlist** | P1 | User saved products, per-tenant isolation |
| **Cart** | P1 | Cart items, price snapshots, coupon attachment, checkout prep |
| **Coupon** | P1 | Coupon rules, eligibility engine, redemption tracking |
| **Order** | P1 | Order lifecycle, immutable snapshots, status history |
| **Inventory** | P1 | Stock balances, reservations, movements, adjustments |
| **Payment** | P1 | Gateway integration, webhook processing, refunds |
| **Shipping** | P1 | Zones, methods, rates, shipments, carrier tracking |
| **Vendor** | P1 | Seller onboarding, approval workflow, vendor catalog ownership |
| **VendorAdmin** | P1 | Dedicated vendor guard, team, roles, tenant switching |
| **Banner** | P2 | Promotional banners, placements, scheduling |
| **FlashSale** | P2 | Timed sale campaigns, sale price overrides, stock limits |
| **FAQs** | P2 | Tenant-scoped help content with categories and translations |
| **CommerceReport** | P2 | Revenue, order, inventory, coupon, payment analytics |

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
Phase 0  Foundation cleanup & conventions      1-2 weeks
Phase 1  Auth, Tenant, Vendor, VendorAdmin     2-3 weeks
Phase 2  Catalog (Category, Brand, Product)    3-5 weeks
Phase 3  Pricing, Promotions & CMS             2-3 weeks
Phase 4  Cart, Wishlist, Coupon                2-3 weeks
Phase 5  Orders, Inventory, Refunds, RMA       3-4 weeks
Phase 6  Payments, Shipping, Settlement        3-4 weeks
Phase 7  Search, Reporting, Dashboards         2-3 weeks
Phase 8  Security, scale, compliance           ongoing
```
