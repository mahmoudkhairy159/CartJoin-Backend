# Module Dependencies

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce
> Marketplace using a single shared database. Vendor admins have their own guard and can manage
> only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple
> tenants. All architecture, workflows, permissions, and module planning must respect these
> relationships and enforce strict tenant isolation.

> **How this graph was derived (last regenerated 2026-08-07):** `Modules/<Name>/module.json` files
> declare **no** `requires`/`dependencies` field. Every edge below was extracted from **real PHP
> `use Modules\<Other>\…` import statements** across each module's source (controllers, services,
> repositories, models, providers). Comment/docblock references and config-file prose mentions were
> excluded as non-dependencies. The graph therefore reflects actual code-level coupling, not
> intentions. Re-derive with the one-liner under "Regenerating this graph" before relying on it.

## Dependency Graph

```mermaid
flowchart TD

  subgraph Tier1["Tier 1 — Shared base (no deps)"]
    BaseModule
  end

  subgraph Tier2["Tier 2 — Platform identity & money primitives"]
    Admin
    AuditLog
    Reports
    Currency
  end

  subgraph Tier3["Tier 3 — Tenant & actor foundations"]
    Tenant
    TenantAdmin
    User
    Area
  end

  subgraph Tier4["Tier 4 — Vendor & auth"]
    Vendor
    VendorAdmin
    Auth
    Core
  end

  subgraph Tier5["Tier 5 — Catalog"]
    Brand
    Category
    Product
    Tax
  end

  subgraph Tier6["Tier 6 — Promotions, content, engagement primitives"]
    Banner
    ContactMessage
    Faqs
    FlashSale
    Promotion
    SupportTicket
    Notification
    Settings
    Dashboard
    PriceList
    Inventory
  end

  subgraph Tier7["Tier 7 — Content & discovery"]
    Cms
    Search
    Seo
  end

  subgraph Tier8["Tier 8 — Commerce core (strongly coupled cluster)"]
    Cart
    Coupon
    Pricing
    GiftCard
    Loyalty
    Order
    Shipping
    Payment
    Refund
    Wallet
  end

  subgraph Tier9["Tier 9 — Finance & lifecycle"]
    Commission
    SettlementPayout
    OrderReturn
    Review
    RecommendationEngine
  end

  subgraph Tier10["Tier 10 — Carriers & integration surface"]
    ShippingProvider
    Webhook
  end

  subgraph Tier11["Tier 11 — Aggregation / presentation layer"]
    Storefront
  end

  %% ===== Tier 1 → Tier 2 =====
  Admin       --> BaseModule
  AuditLog    --> BaseModule
  Reports     --> BaseModule
  Currency    --> Admin
  Currency    --> BaseModule

  %% ===== Tier 3 (Tenant / TenantAdmin / User / Area) =====
  Tenant      --> Admin & BaseModule & Core
  TenantAdmin --> Admin & BaseModule & Core
  User        --> Admin & BaseModule
  Area        --> Admin & BaseModule & User

  %% ===== Tier 4 (Vendor / VendorAdmin / Auth / Core) =====
  Vendor      --> Admin & BaseModule & Tenant & TenantAdmin
  VendorAdmin --> Admin & BaseModule & Tenant & Vendor
  Auth        --> Admin & BaseModule & Tenant & TenantAdmin & User & Vendor & VendorAdmin
  Core        --> Admin & BaseModule & Tenant & TenantAdmin & User & Vendor & VendorAdmin

  %% ===== Tier 5 (Catalog) =====
  Brand       --> Admin & BaseModule & Core & Tenant & TenantAdmin & Vendor & VendorAdmin
  Category    --> Admin & BaseModule & Core & Tenant & TenantAdmin & User & Vendor & VendorAdmin
  Product     --> Admin & BaseModule & Core & Brand & Category & Tax & Tenant & TenantAdmin & User & Vendor & VendorAdmin
  Tax         --> Area & BaseModule & Core & Tenant

  %% ===== Tier 6 (promotions / content / engagement / config primitives) =====
  Banner        --> Admin & BaseModule & Tenant & TenantAdmin & User
  ContactMessage--> Admin & BaseModule & Tenant & TenantAdmin & User
  Faqs          --> Admin & BaseModule & Core & Tenant & TenantAdmin & User & Vendor & VendorAdmin
  FlashSale     --> Admin & BaseModule & Core & Product & Tenant & TenantAdmin
  Promotion     --> Admin & BaseModule & Tenant & TenantAdmin & User
  SupportTicket --> Admin & BaseModule & Tenant & User
  Notification  --> Admin & BaseModule & Core & TenantAdmin & User & VendorAdmin
  Settings      --> Admin & BaseModule & Core & Tenant & TenantAdmin & Vendor & VendorAdmin
  Dashboard     --> Admin & BaseModule & Tenant & TenantAdmin & Vendor & VendorAdmin
  PriceList     --> BaseModule & Currency & Tenant & User
  Inventory     --> BaseModule & Tenant & Vendor & VendorAdmin

  %% ===== Tier 7 (content & discovery) =====
  Cms     --> Admin & BaseModule & Category & Tenant & TenantAdmin & User
  Search  --> Admin & BaseModule & Brand & Category & Product & Tenant & TenantAdmin & User
  Seo     --> BaseModule & Brand & Category & Cms & Currency & Product & Tenant & Vendor

  %% ===== Tier 8 (commerce core — strongly coupled cluster) =====
  Pricing --> BaseModule & Coupon & FlashSale & PriceList & Product & Promotion & Tax & Tenant & TenantAdmin & Vendor & VendorAdmin
  Coupon  --> Admin & BaseModule & Category & Core & Order & Product & Tenant & TenantAdmin & User
  Cart    --> BaseModule & Currency & GiftCard & Inventory & Loyalty & Pricing & Product & Tenant & User
  Order   --> Admin & BaseModule & Cart & Coupon & GiftCard & Inventory & Loyalty & Product & Shipping & Tenant & TenantAdmin & User & Vendor & VendorAdmin & Wallet
  Payment --> BaseModule & Order & Refund & Tenant & TenantAdmin & User
  Shipping--> Area & BaseModule & Cart & Order & Tenant & Vendor & VendorAdmin
  Refund  --> BaseModule & Cart & Currency & GiftCard & Order & Payment & Product & Tenant & TenantAdmin & User & Vendor
  Wallet  --> BaseModule & Cart & Currency & Order & Payment & Refund & Tenant & User

  %% ===== Tier 9 (finance & lifecycle) =====
  Commission         --> BaseModule & Currency & Order & Refund & Settings & Tenant & Vendor
  SettlementPayout   --> BaseModule & Commission & Currency & Notification & Tenant & Vendor
  OrderReturn        --> BaseModule & Cart & Inventory & Order & Payment & Product & Refund & Shipping & Tenant & TenantAdmin & User & Vendor
  Review             --> Admin & BaseModule & Notification & Order & Product & Tenant & TenantAdmin & User & Vendor
  RecommendationEngine --> BaseModule & Order & Product & Tenant & User & Vendor

  %% ===== Tier 10 (carriers & integration surface) =====
  ShippingProvider --> BaseModule & Currency & Shipping & Tenant & Vendor & VendorAdmin
  Webhook          --> BaseModule & Inventory & Order & OrderReturn & Payment & Refund & Review & Shipping & Tenant & TenantAdmin & User

  %% ===== Tier 11 (presentation / aggregation) =====
  Storefront --> Admin & Banner & BaseModule & Cms & Inventory & Product & RecommendationEngine & Review & Seo & Settings & Tenant & TenantAdmin & Vendor
```

## Dependency Rule

```
Tier 1 (BaseModule) — the shared base layer; imported by ~every module.
  → MUST NOT depend on any other module.

Tiers ascend strictly upward: a module may import only modules in the same tier
or a lower tier. Imports across the two strongly coupled clusters are the
documented exceptions below.

Commerce cluster (Tier 8) is internally strongly coupled — see "Strongly
coupled clusters" — and must be reasoned about as one unit, not as peers.

No module imports from Storefront (Tier 11) — it is the top aggregation layer.
```

## Per-module dependency matrix

Each row lists the modules a module imports in its source code (`use Modules\…`).
Self-references excluded. `none` = only depends on framework / vendor packages.

| Module | Depends on |
|---|---|
| Admin | BaseModule, Core, Notification |
| Area | Admin, BaseModule, User |
| AuditLog | BaseModule |
| Auth | Admin, BaseModule, Tenant, TenantAdmin, User, Vendor, VendorAdmin |
| Banner | Admin, BaseModule, Tenant, TenantAdmin, User |
| BaseModule | none |
| Brand | Admin, BaseModule, Core, Tenant, TenantAdmin, Vendor, VendorAdmin |
| Cart | BaseModule, Coupon, Currency, GiftCard, Inventory, Loyalty, Pricing, Product, Tenant, User |
| Category | Admin, BaseModule, Core, Tenant, TenantAdmin, User, Vendor, VendorAdmin |
| Cms | Admin, BaseModule, Category, Tenant, TenantAdmin, User |
| Commission | BaseModule, Currency, Order, Refund, Settings, Tenant, Vendor |
| ContactMessage | Admin, BaseModule, Tenant, TenantAdmin, User |
| Core | Admin, BaseModule, SupportTicket, Tenant, TenantAdmin, User, Vendor, VendorAdmin |
| Coupon | Admin, BaseModule, Cart, Category, Core, Order, Product, Tenant, TenantAdmin, User |
| Currency | Admin, BaseModule |
| Dashboard | Admin, BaseModule, Tenant, TenantAdmin, Vendor, VendorAdmin |
| Faqs | Admin, BaseModule, Core, Tenant, TenantAdmin, User, Vendor, VendorAdmin |
| FlashSale | Admin, BaseModule, Core, Product, Tenant, TenantAdmin |
| GiftCard | BaseModule, Currency, Payment, Tenant |
| Inventory | BaseModule, Tenant, Vendor, VendorAdmin |
| Loyalty | BaseModule, Currency, Notification, Order, Refund, Tenant, User |
| Notification | Admin, BaseModule, Core, TenantAdmin, User, VendorAdmin |
| Order | Admin, BaseModule, Cart, Coupon, GiftCard, Inventory, Loyalty, Product, Shipping, Tenant, TenantAdmin, User, Vendor, VendorAdmin, Wallet |
| OrderReturn | BaseModule, Cart, Inventory, Order, Payment, Product, Refund, Shipping, Tenant, TenantAdmin, User, Vendor |
| Payment | BaseModule, Order, Refund, Tenant, TenantAdmin, User |
| PriceList | BaseModule, Currency, Tenant, User |
| Pricing | BaseModule, Coupon, FlashSale, PriceList, Product, Promotion, Tax, Tenant, TenantAdmin, Vendor, VendorAdmin |
| Product | Admin, BaseModule, Brand, Category, Core, Tax, Tenant, TenantAdmin, User, Vendor, VendorAdmin |
| Promotion | Admin, BaseModule, Tenant, TenantAdmin, User |
| RecommendationEngine | BaseModule, Order, Product, Tenant, User, Vendor |
| Refund | BaseModule, Cart, Currency, GiftCard, Order, Payment, Product, Tenant, TenantAdmin, User, Vendor |
| Reports | BaseModule |
| Review | Admin, BaseModule, Notification, Order, Product, Tenant, TenantAdmin, User, Vendor |
| Search | Admin, BaseModule, Brand, Category, Product, Tenant, TenantAdmin, User |
| Seo | BaseModule, Brand, Category, Cms, Currency, Product, Tenant, Vendor |
| Settings | Admin, BaseModule, Core, Tenant, TenantAdmin, Vendor, VendorAdmin |
| SettlementPayout | BaseModule, Commission, Currency, Notification, Tenant, Vendor |
| Shipping | Area, BaseModule, Cart, Order, Tenant, Vendor, VendorAdmin |
| ShippingProvider | BaseModule, Currency, Shipping, Tenant, Vendor, VendorAdmin |
| Storefront | Admin, Banner, BaseModule, Cms, Inventory, Product, RecommendationEngine, Review, Seo, Settings, Tenant, TenantAdmin, Vendor |
| SupportTicket | Admin, BaseModule, Tenant, User |
| Tax | Area, BaseModule, Core, Tenant |
| Tenant | Admin, BaseModule, Core, TenantAdmin, User |
| TenantAdmin | Admin, BaseModule, Core, Tenant |
| User | Admin, BaseModule, Tenant, TenantAdmin |
| Vendor | Admin, BaseModule, Tenant, TenantAdmin, VendorAdmin |
| VendorAdmin | Admin, BaseModule, Tenant, TenantAdmin, Vendor |
| Wallet | BaseModule, Cart, Currency, Order, Payment, Refund, Tenant, User |
| Webhook | BaseModule, Inventory, Order, OrderReturn, Payment, Refund, Review, Shipping, Tenant, TenantAdmin, User |
| Wishlist | BaseModule, Cart, Product, Tenant, User |

## Strongly coupled clusters

The dependency graph is **not a pure DAG**. Two clusters of modules are mutually
reachable (each references at least one other in the cluster) and must be
treated as a single coupled unit when ordering work, refactoring, or releases.
Detected via Tarjan strongly-connected-component analysis over the live
`use` graph.

### 1. Platform identity cluster (9 modules)

`Admin ↔ Core ↔ Notification ↔ SupportTicket ↔ Tenant ↔ TenantAdmin ↔ User ↔ Vendor ↔ VendorAdmin`

Why it exists: the identity/actor modules reference each other bidirectionally
(e.g. `Tenant` has tenant admins; `User` belongs to a tenant; `Core`'s shared
helpers touch all actor types). `Core` also registers `SupportTicket` in its
presigned-upload `ModelRegistry`.

### 2. Commerce core cluster (10 modules)

`Cart ↔ Coupon ↔ GiftCard ↔ Loyalty ↔ Order ↔ Payment ↔ Pricing ↔ Refund ↔ Shipping ↔ Wallet`

Why it exists: an order touches every money-and-fulfilment aggregate at once.
`Order` imports `Shipping`, `Payment`, `Wallet`, `Coupon`, etc.; and `Shipping`
imports `Cart`/`Order`, `Payment` imports `Refund`, `Pricing` imports
`Coupon`/`Promotion`, and so on. These references are inherent to a checkout
flow in a modular monolith — decoupling them would require domain events or
anti-corruption layers that the codebase does not currently use.

> **Practical rule:** changes inside either cluster should be assumed to affect
> the whole cluster. Cross-cluster dependencies are fine (e.g. `Order` is in the
> commerce cluster and also imports catalog/foundation modules); the cluster only
> describes internal mutual coupling.

## Dependency-direction policy (for new modules)

- **New modules import upward only** — depend on lower tiers, never on
  `Storefront` or a sibling in a higher tier.
- **Foundation modules (`BaseModule`, `Admin`, `Core`, `Tenant`, `User`,
  `Currency`) must not gain new inbound cycles.** If a foundation module needs
  to know about a feature module, prefer an event/listener or a registry
  (the `Core` → `SupportTicket` edge in the presigned-upload `ModelRegistry`
  is the existing sanctioned exception).
- **Commerce cluster modules may reference each other**, but new external
  consumers of the cluster should depend on `Order` (the aggregate root), not on
  its siblings, to keep the fan-in narrow.

## Build order (respects tiers; clusters built together)

```
1.  BaseModule
2.  Admin · AuditLog · Reports · Currency
3.  Tenant · TenantAdmin · User · Area
4.  Vendor · VendorAdmin · Auth · Core
5.  Brand · Category · Tax
6.  Product
7.  Banner · ContactMessage · Faqs · FlashSale · Promotion · SupportTicket ·
    Notification · Settings · Dashboard · PriceList · Inventory
8.  Cms · Search · Seo
9.  Commerce cluster (build/modify together):
    Pricing · Coupon · Cart · Loyalty · GiftCard · Order · Shipping ·
    Payment · Refund · Wallet
10. Commission · SettlementPayout · OrderReturn · Review · RecommendationEngine
11. ShippingProvider · Webhook
12. Storefront
```

> The order above is a **tier order**, not a strict topological sort — the two
> strongly coupled clusters cannot be linearised, so their members are grouped
> on the same line. Within a line, order is interchangeable.

## Regenerating this graph

`Modules/<Name>/module.json` declares no dependencies, so the graph must be
re-derived from code. Re-run this one-liner whenever modules are added or
imports change (PHP, no escaping pitfalls):

```bash
php -r '
$pattern = "/^\s*use\s+Modules[\\\\]([A-Za-z0-9_]+)/m";
foreach (glob("Modules/*", GLOB_ONLYDIR) as $dir) {
    $m = basename($dir); $deps = [];
    $rii = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($rii as $f) {
        if ($f->getExtension() !== "php") continue;
        if (preg_match_all($pattern, file_get_contents($f->getPathname()), $mm)) {
            foreach ($mm[1] as $d) { if ($d !== $m) $deps[$d] = true; }
        }
    }
    ksort($deps); echo "$m -> " . ($deps ? implode(", ", array_keys($deps)) : "none") . "\n";
}'
```

This matches only real `use Modules\…` import statements (not comments or
config prose), which is what produced the matrix and graph above.
