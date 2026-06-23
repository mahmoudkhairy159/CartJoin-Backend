# 02 — Recommended Module Structure

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

## Final Module List

### Foundation Modules (Existing — Keep)
| Module | Status | Responsibility |
|---|---|---|
| **Admin** | Keep | Platform admin auth, roles, permissions, platform-level CRUD |
| **Area** | Keep | Countries, states, cities — global lookup data |
| **Core** | Keep + extend | Shared config, tags, colors, uploads, support tickets, working hours |
| **Notification** | Keep | All notification channels: database, push, email, SMS |
| **Tenant** | Keep + extend | Tenant org, branches, roles, settings, commerce config |
| **User** | Keep + extend | User auth, profile, addresses |
| **Auth** | Cross-cutting | Guard contracts, login/session flows, rate limits, OTP conventions |
| **Settings** | Cross-cutting | Typed platform, tenant, vendor-tenant, and user settings |

### Commerce Modules (New)
| Module | Priority | Responsibility |
|---|---|---|
| **Category** | P1 | Tenant-scoped category trees with translations and SEO slugs |
| **Brand** | P1 | Tenant-scoped brand records with media and catalog filtering |
| **Product** | P1 | Products, variants, attributes, pricing, media, publishing |
| **ProductVariant** | P1 | Sellable SKU variants, attributes, media, inventory identity |
| **Pricing** | P1 | Server-side price resolution, price contexts, money handling |
| **Search** | P1 | Full-text search, facets, autocomplete, search analytics |
| **Vendor** | P1 | Vendor onboarding, approval, payout references, vendor-scoped catalog |
| **VendorAdmin** | P1 | Vendor guard users, roles, tenant switching, team management |
| **Branch** | P1 | Tenant branches, warehouses, pickup points, vendor branch access |
| **Banner** | P2 | Promotional banners, placements, scheduling, campaign links |
| **FlashSale** | P2 | Timed sale campaigns, eligible products, stock limits |
| **Promotion** | P2 | Automatic promotions, stacking policy, campaign rules |
| **FAQs** | P2 | Tenant-scoped help content with categories and localization |
| **CMS** | P1 | Pages, menus, content blocks, legal policy content |
| **ContactMessage** | P2 | User inquiries, support routing, admin response workflow |
| **SupportTicket** | P1 | User, vendor, tenant, and platform support workflows |
| **Wishlist** | P1 | User saved products, per-tenant isolation |
| **Cart** | P1 | Cart ownership, line items, coupon attachment, price snapshots |
| **Coupon** | P1 | Coupon definitions, eligibility rules, redemption tracking |
| **Order** | P1 | Order lifecycle, order items, status history, immutable snapshots |
| **Inventory** | P1 | Stock balances, reservations, movements, adjustments |
| **Payment** | P1 | Payment intents, gateway integration, webhooks, refunds |
| **Refund** | P1 | Partial/full refunds, gateway attempts, wallet credit, reversals |
| **Shipping** | P1 | Zones, methods, rates, shipments, carrier tracking |
| **ShippingProvider** | P2 | Carrier credentials, labels, tracking sync, provider webhooks |
| **Address** | P1 | User, branch, vendor, shipping, billing, and order snapshots |
| **Tax** | P1 | Tax classes, zones, rates, checkout tax calculation |
| **Commission** | P1 | Vendor commission rules and order item commission snapshots |
| **SettlementPayout** | P1 | Vendor settlement periods, payout runs, reconciliation |
| **StoreCreditWallet** | P2 | Store credit, refund credit, wallet ledger, holds |
| **CommerceReport** | P2 | Revenue, order, inventory, coupon, payment, User reporting |
| **Dashboard** | P1 | Role-specific operational widgets and cached KPIs |
| **AuditLog** | P1 | Actor activity, data changes, security-sensitive events |
| **MediaUpload** | P1 | Secure upload, scans, transformations, CDN, signed URLs |
| **ImportExport** | P1 | Async import/export jobs, templates, row errors, signed files |
| **MarketplaceOperations** | P1 | Moderation, disputes, SLA, fraud review, cross-module workflows |
| **RecommendationEngine** | P3 | Related products, frequently bought together, personalization |

> **Why no `Promotion` module separate from `Coupon`?**
> Flash sales and banners are already scoped as their own modules. Coupon already
> handles percentage / fixed / free-shipping discount rules. A separate
> `Promotion` module would add complexity without clear boundaries at this stage.
> If cart-level automatic promotions (buy X get Y, tiered discounts) are required
> beyond coupon codes, they can be added to the Coupon module later as a
> `promotion_rules` feature set.

---

## Module Internal Structure Convention

Every module follows this layout (matching existing modules):

```
Modules/{ModuleName}/
  App/
    Contracts/
      {Feature}ServiceInterface.php
    Enums/
      {Feature}StatusEnum.php
    Exports/
      {Model}Export.php
    Filters/
      {Model}Filter.php
    Http/
      Controllers/
        Admin/{Feature}Controller.php    ← platform-admin surface
        Tenant/{Feature}Controller.php   ← tenant-admin surface
        Vendor/{Feature}Controller.php   ← vendor-admin surface
        User/{Feature}Controller.php     ← user surface (replaces the former Api/ folder)
      Requests/
        Admin/{Resource}/Store{Model}Request.php
        Tenant/{Resource}/Update{Model}Request.php
        Vendor/{Resource}/...
        User/{Resource}/...
      resources/          ← JsonResource files (lowercase folder)
        Admin/{Resource}/, Tenant/{Resource}/, Vendor/{Resource}/, User/{Resource}/
    Imports/
      {Model}Import.php
    Jobs/
      {Feature}Job.php
    Listeners/
      On{Event}Listener.php
    Models/
      {Model}.php
      {Model}Translation.php
    Notifications/
      {Feature}Notification.php
    Observers/
      {Model}Observer.php
    Providers/
      {ModuleName}ServiceProvider.php
      RouteServiceProvider.php
    Repositories/
      {Model}Repository.php
    Services/
      {Feature}Service.php
  config/
    acl.php
    config.php
  Database/
    Migrations/
    Seeders/
  lang/
  routes/
    admin-api.php      /api/admin/  (auth:admin-api)
    tenant-api.php     /api/tenant/ (auth:tenant-api)
    vendor-api.php     /api/vendor/ (auth:vendor-api)
    user-api.php       /api/user/   (auth:user-api); unauthenticated
                                     storefront routes also live here, minus the auth mw
    web.php
  module.json
```

Controllers are organized by surface subfolder — `Http/Controllers/{Admin,Tenant,Vendor,User}/`.
The user-facing folder is `User/` (renamed from the earlier `Api/` convention), so a user
controller lives at `App/Http/Controllers/User/XController.php`. There is **no separate
`public-api.php`** surface; earlier planning that referenced one has been folded into
`user-api.php`.

---

## Module Responsibilities Detail

### Admin (existing)
- Platform admin CRUD, role and permission management
- Tenant provisioning and suspension
- Platform-level reports and overrides
- Global configuration management

### Area (existing)
- Countries, states, cities with translations
- Used by shipping zones, User addresses, and tenant branch locations

### Core (existing — extended)
- Shared application config (key-value)
- Tags, colors, uploads (polymorphic)
- Support tickets (polymorphic creator)
- Working hours and slots
- **ContactMessage** may remain here initially; extract to dedicated module once
  assignment and response workflow are needed

### Notification (existing)
- Notification topics, subscriptions
- Database, push (FCM), email, SMS delivery
- Template translations
- Used by all commerce modules for transactional notifications

### Tenant (existing — extended)
- Tenant organization, domains, status
- Tenant branches and locations
- Tenant admin users and roles
- **Tenant commerce settings**: default currency, timezone, payment gateway
  preference, shipping origin, tax mode

### User (existing — extended)
- User registration, login, profile
- Password reset, OTP, social auth providers
- **User addresses** (new): default billing and shipping addresses
- Notification preferences

### Category (new)
- Nested category trees (closure table or nested set)
- Translations per locale
- SEO slug, meta title, description
- Display ordering and storefront visibility toggle
- Category image/icon media

### Brand (new)
- Brand records with logo, description
- Translated brand name and description
- Catalog filtering by brand
- Optional website URL

### Product (new — largest module)
- Product records: name, slug, description, type (simple/variable)
- Translation support for all user-facing fields
- Product-category pivot (many-to-many)
- Product-brand relation
- Product-vendor relation (optional)
- Product variants (SKU, price, stock identifiers)
- Product attribute groups and values
- Product media (images, videos, ordering)
- Product pricing (base price, compare-at price, cost price)
- Product status (draft, active, inactive, archived)
- Publishing: scheduled publish date, visibility (public/private)
- Product meta (SEO, weight, dimensions)
- Tenant-scoped SKU uniqueness

### Vendor (new - core marketplace feature)
- **Vendor is a global independent organization** — `vendors` table has no `tenant_id`
- Vendor↔Tenant relationship is **many-to-many** via `tenant_vendors` pivot
- `tenant_vendors` stores per-relationship: status, commission_percentage, approval actor
- **Vendor admins use their own dedicated guard** (`auth:vendor-api`) with `vendor_admins` table
- A vendor admin can be approved on and work across multiple tenants simultaneously
- At login, vendor admin specifies `tenant_id` to establish workspace context
- Every `auth:vendor-api` request validates `tenant_vendors.status = approved`
- Vendor payout accounts are per `(vendor_id, tenant_id)` — different config per tenant
- Vendor-managed products carry both `vendor_id` AND `tenant_id`
- Optional: tenant admin can require approval before vendor products go live (`vendor_product_auto_publish`)

### Banner (new)
- Banner records with media, title, CTA link
- Placement identifiers (homepage-hero, category-top, etc.)
- Schedule: start and end datetime
- Tenant visibility and storefront context
- Status: draft, active, expired

### FlashSale (new)
- Campaign with start/end datetime
- Eligible products with sale price override
- Campaign stock limit per product
- Status lifecycle: draft, active, ended, cancelled
- Integrates with Product pricing resolution at checkout

### FAQs (new)
- FAQ categories (tenant-scoped, translated, sortable)
- FAQ items (question, answer, translated, publishable)
- Display ordering within categories
- Storefront visibility flag

### ContactMessage (new or extend Core)
- Public inquiry capture: name, email, phone, message, subject
- Tenant context auto-resolved from domain or explicit param
- Status: new, in-review, replied, closed
- Assignment to tenant admin staff
- Reply thread history

### Wishlist (new)
- One wishlist per User per tenant
- Wishlist items reference product variants
- Move item to cart action
- Out-of-stock notification hook

### Cart (new)
- Active cart per User per tenant
- Cart items: variant reference, quantity, price snapshot at add-time
- Applied coupon code reference
- Cart total, subtotal, discount, shipping estimate
- Cart expiry (configurable TTL)
- Authenticated-user carts only (no guest/session carts)

### Coupon (new)
- Coupon codes scoped to tenant
- Types: percentage, fixed amount, free shipping
- Eligibility: min order amount, specific products, specific categories,
  first order only, User-specific
- Usage limits: global limit, per-user limit
- Validity window: start/end datetime
- Redemption tracking with user and order references

### Order (new)
- Order placement from a validated cart snapshot
- Immutable order items with name, SKU, price, discount, tax, quantity snapshots
- Billing and shipping address snapshot
- Applied coupon snapshot
- Payment reference and status
- Shipping method reference and status
- Status lifecycle: pending, confirmed, processing, shipped, delivered,
  cancelled, refund-requested, refunded
- Status history with timestamps and actor reference
- Order notes (internal admin notes + User notes)

### Inventory (new)
- Inventory locations (maps to tenant branches or warehouse locations)
- Per-variant, per-location stock balance
- Reservations: linked to cart or order, quantity held, expiry
- Stock movements: IN (purchase, return, adjustment+), OUT (sale, adjustment-)
- Adjustment records with reason and admin actor reference
- Low stock thresholds and notification hooks

### Payment (new)
- Payment method configuration per tenant (gateway credentials reference)
- Payment intents linked to orders
- Payment transactions with provider reference, amount, currency, status
- Payment events (raw webhook payload stored for audit)
- Refund records linked to payments and orders
- Idempotency key management for webhook deduplication

### Shipping (new)
- Shipping zones (tenant-scoped, mapped to area regions)
- Shipping methods per zone (flat rate, weight-based, free)
- Shipping rates per method (conditions, amounts)
- Shipments linked to orders
- Shipment status lifecycle: pending, picked, packed, dispatched, in-transit,
  delivered, returned
- Shipment events / tracking updates
- Carrier and tracking number references

### CommerceReport (new)
- No persistent report tables (except optional snapshot cache)
- Query-driven report services reading from finalized transactional tables
- Report types: revenue, orders, top products, top categories, inventory levels,
  coupon usage, payment reconciliation, User activity, vendor performance,
  shipping fulfillment
- Tenant-scoped reports for tenant admins
- Platform-wide aggregate reports for platform admins
- Export to CSV/Excel support

### Additional Marketplace Modules (new)

| Module | Responsibility Detail |
|---|---|
| **Auth** | Standardizes guard-specific login, logout, password reset, OTP, token metadata, rate limits, and vendor tenant switching. |
| **VendorAdmin** | Owns vendor team members, roles, invites, guard identity, and approved-tenant workspace selection. |
| **Branch** | Extends tenant branches into warehouses, pickup points, shipping origins, and vendor-accessible fulfillment locations. |
| **ProductVariant** | Owns sellable SKU variants, variant attributes, barcode/external SKU mapping, variant media, and variant-level purchasability. |
| **Pricing** | Resolves base price, price list, flash sale, automatic promotion, coupon, tax, and immutable order price snapshots. |
| **Address** | Normalizes User, branch, vendor, billing, shipping, and order snapshot addresses. |
| **Promotion** | Coordinates automatic promotions such as buy X get Y, free gifts, tiered discounts, and stacking rules. |
| **Refund** | Handles partial/full refunds, gateway attempts, refund events, wallet credit, and commission reversal hooks. |
| **ShippingProvider** | Manages carrier credentials, labels, tracking synchronization, provider webhooks, and adapter capability flags. |
| **CMS** | Manages pages, menus, content blocks, legal pages, localized slugs, and draft/published storefront content. |
| **SupportTicket** | Manages tenant, User, vendor, and platform support cases with messages, attachments, links, and escalation. |
| **Dashboard** | Provides role-specific cached widgets for platform admins, tenant admins, and vendor admins. |
| **MediaUpload** | Centralizes upload validation, scanning, transformations, CDN paths, attachment ownership, and signed URLs. |
| **ImportExport** | Provides async import/export jobs, row errors, templates, progress notifications, and expiring download links. |
| **Settings** | Stores typed platform, tenant, vendor-tenant, and user settings with validation, caching, encryption, and audit logs. |
| **Commission** | Calculates order-item marketplace commission from tenant-vendor rules and immutable order snapshots. |
| **SettlementPayout** | Groups vendor revenue, commission, refunds, fees, and adjustments into settlement and payout workflows. |
| **StoreCreditWallet** | Maintains tenant-scoped User wallet ledgers for refund credit, goodwill credit, and checkout holds. |
| **Search** | Manages search indexes, facets, autocomplete, synonyms, typo tolerance, analytics, and zero-result handling. |
| **RecommendationEngine** | Provides tenant-scoped related products, frequently-bought-together, recently viewed, and curated recommendations. |
| **MarketplaceOperations** | Coordinates vendor onboarding, moderation, disputes, SLA tracking, trust and safety, and financial operations. |

---

## Dependency Map

```
Admin       → Core, Tenant, User, Notification
Area        → (no module deps)
Core        → (base; others depend on it)
Notification→ (base; others depend on it)
Tenant      → Core, User, Notification
User        → Core, Tenant, Notification, Area

Category    → Core, Tenant
Brand       → Core, Tenant
Vendor      → Core, Tenant, User, Notification
Product     → Core, Tenant, Category, Brand, Vendor (optional)
Banner      → Core, Tenant, Product, Category
FlashSale   → Core, Tenant, Product, Notification
FAQs        → Core, Tenant
ContactMessage → Core, Tenant, User, Notification

Wishlist    → Core, Tenant, User, Product
Cart        → Core, Tenant, User, Product, Coupon, Shipping
Coupon      → Core, Tenant, Product, Category

Order       → Core, Tenant, User, Product, Cart, Inventory, Coupon, Shipping, Notification
Inventory   → Core, Tenant, Product, Area, Notification
Payment     → Core, Tenant, User, Order, Notification
Shipping    → Core, Tenant, Area, Order, Notification

CommerceReport → Core, Tenant, Order, Inventory, Payment, Coupon, Shipping, User, Product
```

**Rule**: Shared infrastructure modules (Core, Notification, Area) must never
import from commerce modules. Commerce modules may import from infrastructure
and from other commerce modules following the dependency graph above only.
