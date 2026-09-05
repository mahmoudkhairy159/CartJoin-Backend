# Dependency Map

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

## Dependency Rule

Shared infrastructure modules (Core, Notification, Area) must never import
classes from commerce modules. Commerce modules may import from infrastructure
and from other commerce modules following only the approved dependency graph below.

## Full Dependency Graph

```mermaid
flowchart TD
  subgraph Infrastructure
    Core
    Notification
    Area
  end

  subgraph Foundation
    Admin
    Auth
    Tenant
    User
    Settings
    Currency
  end

  Area --> Currency

  subgraph Catalog
    Category
    Brand
    Vendor
    VendorAdmin
    Product
    Pricing
    PriceList
    Search
    RecommendationEngine
  end

  subgraph Promotions
    Banner
    FlashSale
    Promotion
    FAQs
    CMS
  end

  subgraph Shopping
    Wishlist
    Cart
    Coupon
  end

  subgraph Commerce
    Order
    Inventory
    Payment
    Refund
    Shipping
    ShippingProvider
    Address
  end

  subgraph Finance
    Tax
    Commission
    SettlementPayout
    StoreCreditWallet
    Invoice
  end

  subgraph Operations
    SupportTicket
    Dashboard
    Reports
    AuditLog

  end

  Admin       --> Core
  Admin       --> Tenant
  Admin       --> User
  Admin       --> Notification

  Tenant      --> Core
  Tenant      --> User
  Tenant      --> Notification

  User        --> Core
  User        --> Tenant
  User        --> Notification

  Category    --> Core
  Category    --> Tenant

  Brand       --> Core
  Brand       --> Tenant

  Vendor      --> Core
  Vendor      --> Notification
  VendorAdmin --> Vendor
  VendorAdmin --> Notification
  %% Vendor has NO dependency on Tenant — it is a global org
  %% tenant_vendors pivot is owned by the Vendor module but links to Tenant

  Product     --> Core
  Product     --> Tenant
  Product     --> Category
  Product     --> Brand
  Product     --> Vendor
  Pricing     --> Product
  Pricing     --> Tenant
  Pricing     --> Vendor
  Pricing     --> Coupon
  Pricing     --> FlashSale
  Pricing     --> Promotion
  Pricing     --> PriceList
  Pricing     --> Tax
  Search      --> Product
  RecommendationEngine --> Product
  RecommendationEngine --> Search

  Banner      --> Core
  Banner      --> Tenant
  Banner      --> Product
  Banner      --> Category

  FlashSale   --> Core
  FlashSale   --> Tenant
  FlashSale   --> Product
  FlashSale   --> Notification
  Promotion   --> Product
  Promotion   --> Coupon
  %% Promotion does NOT depend on Pricing — the arrow ran the wrong way.
  %% Pricing reads promotions (via PromotionPriceResolverInterface); nothing
  %% in Modules/Promotion references Modules\Pricing. Corrected by 036.

  FAQs        --> BaseModule
  FAQs        --> Core
  FAQs        --> Tenant
  CMS         --> Core
  CMS         --> Tenant

  Wishlist    --> Core
  Wishlist    --> Tenant
  Wishlist    --> User
  Wishlist    --> Product
  Wishlist    --> Notification

  Coupon      --> Core
  Coupon      --> Tenant
  Coupon      --> Product
  Coupon      --> Category

  Cart        --> Core
  Cart        --> Tenant
  Cart        --> User
  Cart        --> Product
  Cart        --> Coupon
  Cart        --> Shipping

  Order       --> Core
  Order       --> Tenant
  Order       --> User
  Order       --> Product
  Order       --> Inventory
  Order       --> Coupon
  Order       --> Notification
  %% Cart and Shipping edges removed — they existed only for checkout, which
  %% now lives in Invoice. Inventory (cancellation releases reservations) and
  %% Coupon (OrderService::releaseCouponRedemptions) remain.

  Inventory   --> Core
  Inventory   --> Tenant
  Inventory   --> Product
  Inventory   --> Area
  Inventory   --> Notification

  Payment     --> Core
  Payment     --> Tenant
  Payment     --> User
  Payment     --> Order
  Payment     --> Notification
  Refund      --> Payment
  Refund      --> Order
  Refund      --> StoreCreditWallet

  Shipping    --> Core
  Shipping    --> Tenant
  Shipping    --> Area
  Shipping    --> Order
  Shipping    --> Notification
  ShippingProvider --> Shipping
  Address     --> Area
  Address     --> User

  Tax         --> Area
  Tax         --> Product
  Tax         --> Order
  Commission  --> Vendor
  Commission  --> Order
  SettlementPayout --> Commission
  SettlementPayout --> Payment
  StoreCreditWallet --> User
  StoreCreditWallet --> Order
  Invoice     --> Order
  Invoice     --> Payment
  Invoice     --> Refund
  Invoice     --> Tax
  Invoice     --> Currency
  %% Invoice owns checkout end-to-end (CheckoutService, OrderGroupingService),
  %% so it fans out to every module checkout touches.
  Invoice     --> Cart
  Invoice     --> Inventory
  Invoice     --> Coupon
  Invoice     --> Shipping
  Invoice     --> Product
  Invoice     --> GiftCard
  Invoice     --> Loyalty
  Invoice     --> StoreCreditWallet
  %% Payment still depends on Invoice: PaymentService implements the
  %% Invoice-owned PaymentInitiatorInterface port and is bound to it in
  %% PaymentServiceProvider.
  Payment     --> Invoice
  %% Order does NOT depend on Invoice for checkout any more. It only carries
  %% the `orders.invoice_id` FK and an `Order::invoice()` relation.
  Order       -.->|orders.invoice_id FK only| Invoice

  Reports --> Core
  Reports --> Tenant
  Reports --> Order
  Reports --> Inventory
  Reports --> Payment
  Reports --> Coupon
  Reports --> Shipping
  Reports --> User
  Reports --> Product
  Dashboard   --> Reports
  Dashboard   --> AuditLog
  SupportTicket --> User
  SupportTicket --> Vendor
  SupportTicket --> Order
  AuditLog    --> Core
```

## Dependency Summary Table

| Module | Direct Dependencies |
|---|---|
| Admin | Core, Tenant, User, Notification |
| Auth | Admin, Tenant, User, Vendor, Core |
| Area | Currency *(nullable `countries.currency_id` FK; Eloquent `Country::currency()`)* |
| Core | *(none — base infrastructure)* |
| Notification | *(none — base infrastructure)* |
| Settings | Core, Tenant, Vendor |
| Tenant | Core, User, Notification |
| User | Core, Tenant, Notification |
| Category | Core, Tenant |
| Brand | Core, Tenant |
| Vendor | Core, Notification *(global org — no Tenant dependency; linked via `tenant_vendors` pivot)* |
| VendorAdmin | Vendor, Notification |
| Product | Core, Tenant, Category, Brand, Vendor |
| Pricing | Product, Tenant, Vendor, Coupon, FlashSale, Promotion, PriceList, Tax *(Coupon, FlashSale, Promotion and PriceList are read through their `*ResolverInterface` contracts, not their Eloquent models)* |
| Search | Product *(via `ProductServiceInterface` contract; no Category/Brand/CMS import)* |
| RecommendationEngine | Product, Search, Order, Wishlist |
| Banner | Core, Tenant, Product, Category |
| FlashSale | Core, Tenant, Product, Notification |
| PriceList | Tenant, User *(plus FK-level links to `currencies` and `product_variants`; no PHP import of Currency or Product)* |
| Promotion | Product, Coupon *(Pricing removed — nothing in Modules/Promotion references Modules\Pricing; the dependency runs the other way)* |
| FAQs | BaseModule, Core, Tenant |
| CMS | Core, Tenant, SEO |
| Wishlist | Core, Tenant, User, Product, Notification |
| Coupon | Core, Tenant, Product, Category |
| Cart | Core, Tenant, User, Product, Coupon, Shipping |
| Order | Core, Tenant, User, Product, Inventory, Coupon, Notification *(post-checkout lifecycle only — Cart and Shipping dropped with the checkout move to Invoice; Inventory stays for cancellation reservation release, Coupon for `OrderService::releaseCouponRedemptions()`. Invoice is an `orders.invoice_id` FK + `Order::invoice()` relation, not a checkout dependency)* |
| Inventory | Core, Tenant, Product, Area, Notification |
| Payment | Core, Tenant, User, Order, **Invoice** *(spec `079-multi-vendor-checkout`; `PaymentService` implements the Invoice-owned `PaymentInitiatorInterface` and is bound to it in `PaymentServiceProvider`)*, Notification |
| Refund | Payment, Order, StoreCreditWallet, AuditLog |
| Shipping | Core, Tenant, Area, Order, Notification |
| ShippingProvider | Shipping, Notification |
| Address | Area, User, Order |
| Tax | Area, Product, Order |
| Invoice *(implemented — spec `078-invoice-module`; checkout-time issuance added by spec `079-multi-vendor-checkout`, and checkout orchestration itself now lives here: `CheckoutService`, `OrderGroupingService`, `CheckoutData`/`CheckoutResult`/`PaymentInitiationResult`, `CheckoutServiceInterface` and the `PaymentInitiatorInterface` port, all moved out of `Modules/Order`)* | Order, Payment, Refund, Tax, Currency, Tenant, Core, Cart, Inventory, Coupon, Shipping, Product, GiftCard, Loyalty, StoreCreditWallet |
| Commission | Vendor, Order, Product |
| SettlementPayout | Commission, Payment, Refund, Vendor |
| StoreCreditWallet | User, Order, Refund, Loyalty |
| SupportTicket | BaseModule, Tenant, User, Admin |
| Dashboard | Reports, AuditLog, Order, Inventory, Payment |
| Reports | Core, Tenant, Order, Inventory, Payment, Coupon, Shipping, User, Product |
| AuditLog | Core, Admin, Tenant, User, Vendor |


## Shared Infrastructure

| Location | Contents |
|---|---|
| `app/Traits/` | `ApiResponseTrait`, `UploadFileTrait`, export formatting |
| `app/Support/` | Import preview, phone normalizer, datetime normalizer |
| `app/Helpers/` | `tenant('id')`, `tenant()` (from `stancl/tenancy`) |
| `bootstrap/app.php` | Middleware aliases, service providers, scheduler, exception rendering |
| `config/` | auth guards, cache, queue, filesystems, modules, notifications, services |
