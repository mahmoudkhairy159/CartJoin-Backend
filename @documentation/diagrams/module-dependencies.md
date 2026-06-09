# Module Dependencies

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

## Dependency Graph

```mermaid
flowchart TD
  subgraph Infrastructure["Infrastructure (no dependencies)"]
    Core
    Notification
    Area
  end

  subgraph Foundation["Foundation"]
    Admin
    Auth
    Tenant
    User
    Settings
  end

  subgraph Catalog["Catalog"]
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

  subgraph Promotions["Promotions & Content"]
    Banner
    FlashSale
    Promotion
    FAQs
    CMS
    ContactMessage
  end

  subgraph Shopping["Shopping"]
    Wishlist
    Cart
    Coupon
  end

  subgraph Commerce["Commerce"]
    Branch
    Address
    Order
    Inventory
    Payment
    Refund
    Shipping
    ShippingProvider
  end

  subgraph Finance["Finance"]
    Tax
    Commission
    SettlementPayout
    StoreCreditWallet
  end

  subgraph Operations["Operations"]
    SupportTicket
    Dashboard
    CommerceReport
    AuditLog
    MediaUpload
    ImportExport
    Localization
    MarketplaceOperations
  end

  Admin       --> Core & Tenant & User & Notification
  Auth        --> Admin & Tenant & User & Vendor
  Tenant      --> Core & User & Notification
  User        --> Core & Tenant & Notification
  Settings    --> Core & Tenant & Vendor

  Category    --> Core & Tenant
  Brand       --> Core & Tenant
  Vendor      --> Core & Notification
  VendorAdmin --> Vendor & Notification
  Product     --> Core & Tenant & Category & Brand & Vendor
  ProductVariant --> Product
  Pricing     --> Product & Coupon & Tax
  Search      --> Product & Category & Brand & CMS
  RecommendationEngine --> Product & Search & Order

  Banner      --> Core & Tenant & Product & Category
  FlashSale   --> Core & Tenant & Product & Notification
  Promotion   --> Product & Coupon & Pricing
  FAQs        --> Core & Tenant
  CMS         --> Core & Tenant & Localization
  ContactMessage --> Core & Tenant & User & Notification

  Wishlist    --> Core & Tenant & User & Product & Notification
  Coupon      --> Core & Tenant & Product & Category
  Cart        --> Core & Tenant & User & Product & Coupon & Shipping

  Branch      --> Tenant & Address
  Address     --> Area & User & Order
  Inventory   --> Core & Tenant & Product & Area & Notification
  Order       --> Core & Tenant & User & Product & Cart & Inventory & Coupon & Shipping & Notification
  Payment     --> Core & Tenant & User & Order & Notification
  Refund      --> Payment & Order & StoreCreditWallet
  Shipping    --> Core & Tenant & Area & Order & Notification
  ShippingProvider --> Shipping

  Tax         --> Area & Product & Order
  Commission  --> Vendor & Order & Product
  SettlementPayout --> Commission & Payment & Refund
  StoreCreditWallet --> User & Order & Refund

  SupportTicket --> User & Vendor & Order & Notification
  Dashboard   --> CommerceReport & AuditLog
  CommerceReport --> Core & Tenant & Order & Inventory & Payment & Coupon & Shipping & User & Product
  AuditLog    --> Core
  MediaUpload --> Core & Tenant & Vendor
  ImportExport --> Core & Product & Inventory & Order
  Localization --> Tenant
  MarketplaceOperations --> Vendor & Order & SupportTicket & SettlementPayout
```

## Dependency Rule

```
Infrastructure (Core, Notification, Area)
  ← all modules depend on infrastructure
  → infrastructure MUST NOT depend on any other module

Commerce modules follow the graph above only.
No circular dependencies allowed.
```

## Build Order (respects dependency graph)

```
1.  Core
2.  Notification
3.  Area
4.  Admin
5.  Tenant
6.  User
7.  Auth
8.  Settings
9.  Vendor
10. VendorAdmin
11. Branch / Address
12. Category / Brand
13. Product / ProductVariant / Pricing
14. Search / RecommendationEngine
15. Banner / FlashSale / Promotion / FAQs / CMS / ContactMessage
16. Wishlist / Coupon / Cart
17. Inventory
18. Order
19. Payment / Refund
20. Shipping / ShippingProvider
21. Tax / Commission / SettlementPayout / StoreCreditWallet
22. SupportTicket / Dashboard / CommerceReport / AuditLog
23. MediaUpload / ImportExport / Localization / MarketplaceOperations
```
