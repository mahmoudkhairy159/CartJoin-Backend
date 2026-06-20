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
  end

  subgraph Catalog
    Category
    Brand
    Vendor
    VendorAdmin
    Product
    ProductVariant
    Pricing
    Search
    RecommendationEngine
  end

  subgraph Promotions
    Banner
    FlashSale
    Promotion
    FAQs
    CMS
    ContactMessage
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
    Branch
  end

  subgraph Finance
    Tax
    Commission
    SettlementPayout
    StoreCreditWallet
  end

  subgraph Operations
    SupportTicket
    Dashboard
    CommerceReport
    AuditLog
    MediaUpload
    ImportExport
    Localization
    MarketplaceOperations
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
  ProductVariant --> Product
  Pricing     --> Product
  Pricing     --> Coupon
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
  Promotion   --> Pricing

  FAQs        --> Core
  FAQs        --> Tenant
  CMS         --> Core
  CMS         --> Tenant

  ContactMessage --> Core
  ContactMessage --> Tenant
  ContactMessage --> User
  ContactMessage --> Notification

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
  Order       --> Cart
  Order       --> Inventory
  Order       --> Coupon
  Order       --> Shipping
  Order       --> Notification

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
  Branch      --> Tenant
  Branch      --> Address

  Tax         --> Area
  Tax         --> Product
  Tax         --> Order
  Commission  --> Vendor
  Commission  --> Order
  SettlementPayout --> Commission
  SettlementPayout --> Payment
  StoreCreditWallet --> User
  StoreCreditWallet --> Order

  CommerceReport --> Core
  CommerceReport --> Tenant
  CommerceReport --> Order
  CommerceReport --> Inventory
  CommerceReport --> Payment
  CommerceReport --> Coupon
  CommerceReport --> Shipping
  CommerceReport --> User
  CommerceReport --> Product
  Dashboard   --> CommerceReport
  Dashboard   --> AuditLog
  SupportTicket --> User
  SupportTicket --> Vendor
  SupportTicket --> Order
  AuditLog    --> Core
  MediaUpload --> Core
  ImportExport --> Core
  Localization --> Tenant
  MarketplaceOperations --> Vendor
  MarketplaceOperations --> Order
  MarketplaceOperations --> SupportTicket
  MarketplaceOperations --> SettlementPayout
```

## Dependency Summary Table

| Module | Direct Dependencies |
|---|---|
| Admin | Core, Tenant, User, Notification |
| Auth | Admin, Tenant, User, Vendor, Core |
| Area | *(none — base infrastructure)* |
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
| ProductVariant | Product, Pricing, Inventory |
| Pricing | Product, Coupon, FlashSale, Tax |
| Search | Product, Category, Brand, CMS |
| RecommendationEngine | Product, Search, Order, Wishlist |
| Banner | Core, Tenant, Product, Category |
| FlashSale | Core, Tenant, Product, Notification |
| Promotion | Product, Coupon, Pricing |
| FAQs | Core, Tenant |
| CMS | Core, Tenant, SEO, Localization |
| ContactMessage | Core, Tenant, User, Notification |
| Wishlist | Core, Tenant, User, Product, Notification |
| Coupon | Core, Tenant, Product, Category |
| Cart | Core, Tenant, User, Product, Coupon, Shipping |
| Order | Core, Tenant, User, Product, Cart, Inventory, Coupon, Shipping, Notification |
| Inventory | Core, Tenant, Product, Area, Notification |
| Payment | Core, Tenant, User, Order, Notification |
| Refund | Payment, Order, StoreCreditWallet, AuditLog |
| Shipping | Core, Tenant, Area, Order, Notification |
| ShippingProvider | Shipping, Notification |
| Address | Area, User, Order, Branch |
| Branch | Tenant, Address, Inventory, Shipping |
| Tax | Area, Product, Order |
| Commission | Vendor, Order, Product |
| SettlementPayout | Commission, Payment, Refund, Vendor |
| StoreCreditWallet | User, Order, Refund, Loyalty |
| SupportTicket | Core, Tenant, User, Vendor, Order, Notification |
| Dashboard | CommerceReport, AuditLog, Order, Inventory, Payment |
| CommerceReport | Core, Tenant, Order, Inventory, Payment, Coupon, Shipping, User, Product |
| AuditLog | Core, Admin, Tenant, User, Vendor |
| MediaUpload | Core, Tenant, Vendor |
| ImportExport | Core, Product, Inventory, Order, Reports |
| Localization | Tenant, CMS, Product, Notification |
| MarketplaceOperations | Vendor, Order, SupportTicket, Commission, SettlementPayout, AuditLog |

## Shared Infrastructure

| Location | Contents |
|---|---|
| `app/Traits/` | `ApiResponseTrait`, `UploadFileTrait`, export formatting |
| `app/Support/` | Import preview, phone normalizer, datetime normalizer |
| `app/Helpers/` | `tenant('id')`, `tenant()` (from `stancl/tenancy`) |
| `bootstrap/app.php` | Middleware aliases, service providers, scheduler, exception rendering |
| `config/` | auth guards, cache, queue, filesystems, modules, notifications, services |
