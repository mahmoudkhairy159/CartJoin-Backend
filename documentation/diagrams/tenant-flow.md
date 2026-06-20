# Tenant Flow

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

## Tenant Data Hierarchy

```mermaid
flowchart TD
  Tenant["Tenant\n(business / store)"]

  Tenant --> Settings["tenant_settings\ncurrency, tax, payment, shipping origin"]
  Tenant --> Admins["TenantAdmins\n+ TenantRoles"]
  Tenant --> Branches["TenantBranches\n(physical locations)"]

  subgraph Catalog["Store Catalog"]
    Tenant --> Categories["Categories\n(tree, translated)"]
    Tenant --> Brands["Brands"]
    Tenant --- TenantVendors["tenant_vendors pivot\n(approval + commission)"]
    TenantVendors --- Vendors["Vendors\n(global org — no tenant_id)\n managed by auth:vendor guard"]
    Vendors --> VendorAdmins["VendorAdmins\n(own guard, multi-tenant)"]
    Tenant --> Products["Products + Variants\n(vendor_id + tenant_id)"]
    Categories --> Products
    Brands --> Products
    Vendors --> Products
  end

  subgraph Promotions["Promotions & Content"]
    Tenant --> Banners["Banners\n(scheduled placements)"]
    Tenant --> FlashSales["Flash Sales\n(timed campaigns)"]
    Tenant --> FAQs["FAQs\n(help content)"]
    Tenant --> ContactMessages["Contact Messages\n(support routing)"]
  end

  subgraph Customers["Customer Activity"]
    Tenant --> Users["Users\n(customers)"]
    Users --> Addresses["User Addresses"]
    Users --> Wishlists["Wishlists"]
    Users --> Carts["Carts\n(+ coupon)"]
    Users --> Orders["Orders\n(immutable snapshot)"]
  end

  subgraph Commerce["Commerce Operations"]
    Tenant --> Coupons["Coupons\n(discount rules)"]
    Tenant --> Inventory["Inventory\n(per variant per location)"]
    Branches --> InventoryLocations["Inventory Locations"]
    InventoryLocations --> Inventory
    Tenant --> PaymentGateways["Payment Gateways\n(per-tenant credentials)"]
    Tenant --> ShippingZones["Shipping Zones\n(+ Methods + Rates)"]
  end

  subgraph Reporting["Analytics"]
    Orders --> CommerceReport["Commerce Reports\n(tenant-scoped)"]
    Inventory --> CommerceReport
    Coupons --> CommerceReport
    PaymentGateways --> CommerceReport
    ShippingZones --> CommerceReport
  end
```

## Tenant Resolution Flow

```mermaid
flowchart TD
  Request --> Strategy1{Authenticated\ntenant-admin?}
  Strategy1 -->|yes| S1[tenant_id from\ntenant_admin.tenant_id]
  Strategy1 -->|no| Strategy2{Subdomain\nor custom domain?}
  Strategy2 -->|yes| S2[Match tenant_domains table]
  Strategy2 -->|no| Strategy3{X-Tenant-ID\nheader?}
  Strategy3 -->|yes| S3[Use header value]
  Strategy3 -->|no| Strategy4{URL prefix?}
  Strategy4 -->|yes| S4[Extract from /tenant/{code}/]
  Strategy4 -->|no| FAIL[404 — tenant not resolved]

  S1 & S2 & S3 & S4 --> Validate{Tenant\nstatus = active?}
  Validate -->|no| Suspended[503 — tenant suspended]
  Validate -->|yes| SetContext[tenancy initialize Tenant\nBelongsToTenant active]
```

## Tenant Isolation Enforcement

```mermaid
flowchart LR
  TenantA_Request --> BelongsToTenant_A[BelongsToTenant\ntenant_id = A]
  TenantB_Request --> BelongsToTenant_B[BelongsToTenant\ntenant_id = B]
  BelongsToTenant_A --> DB[(Shared DB)]
  BelongsToTenant_B --> DB
  DB --> DataA[Tenant A rows only]
  DB --> DataB[Tenant B rows only]
```

Tenant A can never see Tenant B's data because the `BelongsToTenant` trait automatically
appends `WHERE tenant_id = A` to every query on tenant-owned models.
Platform admins bypass tenant scope explicitly via `withoutTenancy()`.
