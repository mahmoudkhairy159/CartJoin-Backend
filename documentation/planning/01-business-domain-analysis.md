# 01 — Business Domain Analysis

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

## Platform Identity

**Laravel Multitenancy E-Commerce** is a single-database multitenant SaaS platform
that allows multiple independent businesses (tenants) to operate their own
e-commerce storefronts on shared infrastructure managed by a central platform
owner (admin).

---

## Actor Hierarchy

```
Platform Admin
  └── manages Tenants
        ├── Tenant Admins / Staff  (run the store, control vendor relationships)
        └── Customers / Users      (end buyers)

Vendor Organizations  (independent entities — NOT owned by tenants)
  └── Vendor Admins  (dedicated auth:vendor guard, manage own catalog on approved tenants)
        └── can be approved on MANY Tenants simultaneously
```

| Actor | Auth Guard | Who They Are | Primary Goal |
|---|---|---|---|
| **Platform Admin** | `auth:admin` | Team that owns the SaaS platform | Manage tenants, moderate activity, platform reports |
| **Tenant Admin** | `auth:tenant-admin` | Business owner/store manager | Manage store: catalog, orders, inventory, settings |
| **Vendor Admin** | **`auth:vendor`** | Third-party seller organization admin | Manage own products and orders across approved tenant storefronts |
| **Customer (User)** | `auth:api` | End buyer at a tenant storefront | Browse, purchase, track orders |

### Key Vendor Architectural Facts
- `vendors` table has **no `tenant_id`** — a vendor is a global independent business
- The vendor↔tenant relationship is **many-to-many** via `tenant_vendors` pivot
- Vendor admins have their **own dedicated authentication guard** (`auth:vendor`) with their own `vendor_admins` table
- A vendor admin specifies which tenant workspace they want to enter at login (`tenant_id` parameter)
- Vendor admin requests are always validated against `tenant_vendors.status = approved` on every call
- All vendor-managed data (products, inventory) carries **both** `vendor_id` AND `tenant_id`

---

## Marketplace Operating Modes

The codebase supports two operating modes from day one, but both run on the
same marketplace architecture. Vendor, vendor-admin, tenant-vendor, commission,
settlement, and isolation rules remain part of the reference even when a tenant
temporarily behaves like a single-seller store.

### Model A - Tenant-Operated Storefront
Each tenant IS the vendor. No third-party vendors. A tenant admin directly
manages their own product catalog, inventory, and fulfillment.

### Model B - Multi-Vendor Marketplace
A tenant hosts multiple vendors. Vendors submit products for approval.
Tenant admin moderates. Orders may route to multiple vendors.

> The Vendor and VendorAdmin modules are core planning modules. Tenant settings
> may hide vendor self-service from a storefront, but the system design still
> enforces vendor guard separation, tenant-vendor pivots, and dual scoping.

---

## Domain Boundaries

### Platform Layer (Cross-Tenant)
Concerns: tenant provisioning, platform configuration, platform reporting,
admin authentication, global lookup data (areas, colors, tags), notification
infrastructure.

### Tenant Layer (Per-Tenant)
Concerns: store configuration, catalog management, vendor management,
order processing, inventory, coupon/promotion management, shipping setup,
customer management, tenant reporting.

### Customer Layer (Per-Tenant, Per-User)
Concerns: browsing, wishlist, cart, checkout, order history, profile, addresses,
payment confirmation.

### Public Layer (Unauthenticated)
Concerns: catalog browsing, product search, FAQ, contact form, storefront
resolution.

---

## Key Business Rules Summary

1. Every tenant-owned record carries `tenant_id`. No query may cross tenant
   boundaries without platform-admin authority.
2. Products are only purchasable when: active, visible, in stock, priced,
   within any applicable flash-sale window.
3. A cart may only contain products from one tenant. Mixed-tenant carts are
   forbidden (unless multi-tenant marketplace checkout is designed later).
4. Orders are immutable after placement. State changes happen through explicit
   transitions with audit trail.
5. Coupon discounts must be recalculated server-side at checkout. Client-submitted
   discount values are ignored.
6. Inventory reservations are created at checkout initiation and released on
   timeout, payment failure, or cancellation.
7. Payment sensitive data never rests in this system — only provider references,
   event metadata, and status are stored.
8. Reports must read finalized transactional data only. Report queries never
   mutate business records.
9. Vendor records must pass an approval workflow before their products are
   published to any storefront.
10. Tenant slug and SKU uniqueness is scoped per tenant; platform-level codes
    (coupon, tenant domain) must be globally unique.

---

## Existing Modules — Keep / Refactor / Remove

### Keep As-Is
| Module | Reason |
|---|---|
| **Admin** | Platform admin auth, roles, permissions — fully applicable |
| **Area** | Countries, states, cities — required for addresses and shipping zones |
| **Core** | Configs, tags, colors, uploads, support tickets, working hours — all reusable |
| **Notification** | Full notification infrastructure — required by all commerce modules |
| **Tenant** | Tenant provisioning, branches, roles — core foundation |
| **User** | Customer authentication — required |

### Refactor / Extend
| Module | Action |
|---|---|
| **Core** | Extract `ContactMessage` into a dedicated `ContactMessage` module if workflow ownership grows beyond simple capture |
| **User** | Add customer address management (addresses table, user-facing CRUD) |
| **Tenant** | Add tenant commerce settings (currency, timezone, payment/shipping defaults) |

### Remove / Clean Up
No entire module should be removed. However, review the following
**cloned-over artifacts** that likely do not belong in an e-commerce project:

- Any driver, vehicle, HR, maintenance, or transport models/controllers/routes
  still present in the codebase should be deleted immediately.
- Migration files referencing transport-domain tables should be dropped or
  rolled back before new migrations are added.
- The `2026_05_03_000000_add_can_control_any_contract_to_roles_table.php`
  migration references a contract-management concept unrelated to e-commerce.
  Verify this column has been removed from the roles table and drop the migration
  file after confirming it is no longer referenced anywhere.

---

## Missing Capabilities Identified

| Gap | Required Module | Priority |
|---|---|---|
| Customer addresses | extend User module | P1 |
| Product catalog | Product, Category, Brand | P1 |
| Vendor management | Vendor | P1 |
| Vendor admin guard and team management | VendorAdmin, Auth | P1 |
| Branches and fulfillment locations | Branch | P1 |
| Product variants and pricing | ProductVariant, Pricing, PriceList | P1 |
| Search and recommendations | Search, RecommendationEngine | P1/P3 |
| Promotions (banners, flash sales) | Banner, FlashSale | P2 |
| Automatic promotions | Promotion | P2 |
| Help content | FAQs | P2 |
| CMS pages and menus | CMS, Storefront, SEO | P1 |
| Contact routing and workflow | ContactMessage | P2 |
| Support tickets | SupportTicket | P1 |
| Shopping flow | Wishlist, Cart | P1 |
| Commerce promotions | Coupon | P1 |
| Order management | Order | P1 |
| Stock management | Inventory | P1 |
| Payments | Payment | P1 |
| Refunds and returns | Refund, Return | P1 |
| Fulfillment | Shipping | P1 |
| Shipping provider integrations | ShippingProvider | P2 |
| Tax, commission, settlement, payout | Tax, Commission, SettlementPayout | P1 |
| Store credit and wallet | StoreCreditWallet, GiftCard, Loyalty | P2 |
| Analytics and dashboards | CommerceReport, Dashboard | P1/P2 |
| Audit, media, import/export, localization | AuditLog, MediaUpload, ImportExport, Localization | P1 |
| Marketplace operations | MarketplaceOperations | P1 |
