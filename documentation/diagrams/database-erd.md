# Database ERD

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

## Foundation Relationships

```mermaid
erDiagram
  TENANTS ||--o{ TENANT_ADMINS : has
  TENANTS ||--o{ TENANT_BRANCHES : has
  TENANTS ||--o{ TENANT_SETTINGS : configures
  TENANTS ||--o{ USERS : owns_Users
  ADMINS }o--o{ ROLES : assigned
  TENANT_ADMINS }o--o{ TENANT_ROLES : assigned
  USERS ||--o{ USER_ADDRESSES : has
  USERS ||--o{ USER_AUTH_PROVIDERS : linked
  TENANT_BRANCHES ||--o{ INVENTORY_LOCATIONS : maps_to
```

## Catalog Relationships

```mermaid
erDiagram
  TENANTS ||--o{ CATEGORIES : owns
  TENANTS ||--o{ BRANDS : owns
  TENANTS }o--o{ VENDORS : approved_via_tenant_vendors
  TENANTS ||--o{ TENANT_VENDORS : approves
  VENDORS ||--o{ TENANT_VENDORS : joins
  VENDORS ||--o{ VENDOR_ADMINS : employs
  VENDOR_ADMINS }o--o{ VENDOR_ROLES : assigned
  VENDORS ||--o{ VENDOR_PAYOUT_ACCOUNTS : configures_per_tenant
  TENANTS ||--o{ PRODUCTS : owns
  CATEGORIES ||--o{ CATEGORIES : parent_child
  CATEGORIES ||--o{ CATEGORY_CLOSURES : tree_index
  VENDORS ||--o{ PRODUCTS : supplies
  BRANDS ||--o{ PRODUCTS : labels
  PRODUCTS }o--o{ CATEGORIES : classified_in
  PRODUCTS ||--o{ PRODUCT_VARIANTS : has
  PRODUCT_VARIANTS ||--o{ PRODUCT_PRICES : priced_by
  PRODUCTS ||--o{ PRODUCT_IMAGES : has
  PRODUCT_VARIANTS }o--o{ ATTRIBUTE_VALUES : defined_by
  ATTRIBUTE_VALUES }o--|| ATTRIBUTES : belongs_to
  ATTRIBUTES }o--|| ATTRIBUTE_GROUPS : grouped_in
```

## Shopping Relationships

```mermaid
erDiagram
  USERS ||--o{ WISHLISTS : owns
  WISHLISTS ||--o{ WISHLIST_ITEMS : contains
  WISHLIST_ITEMS }o--|| PRODUCT_VARIANTS : references
  USERS ||--o{ CARTS : owns
  CARTS ||--o{ CART_ITEMS : contains
  CART_ITEMS }o--|| PRODUCT_VARIANTS : references
  CARTS }o--o| COUPONS : applies
  USERS ||--o{ WALLET_ACCOUNTS : owns
  WALLET_ACCOUNTS ||--o{ WALLET_LEDGER_ENTRIES : records
  TENANTS ||--o{ COUPONS : owns
  COUPONS }o--o{ PRODUCTS : restricted_to
  COUPONS }o--o{ CATEGORIES : restricted_to
  COUPONS ||--o{ COUPON_REDEMPTIONS : tracks
```

## Order Relationships

```mermaid
erDiagram
  USERS ||--o{ ORDERS : places
  TENANTS ||--o{ ORDERS : owns
  ORDERS ||--o{ ORDER_ITEMS : contains
  ORDERS ||--o{ ORDER_ADDRESSES : has
  ORDERS ||--o{ ORDER_STATUS_HISTORY : tracks
  ORDERS ||--o{ ORDER_NOTES : annotated_by
  ORDER_ITEMS }o--o| PRODUCT_VARIANTS : references_variant
  ORDER_ITEMS }o--o| PRODUCTS : references_product
  ORDERS }o--o| COUPONS : applied_coupon
  COUPON_REDEMPTIONS }o--|| ORDERS : linked_to
```

## Inventory Relationships

```mermaid
erDiagram
  TENANTS ||--o{ INVENTORY_LOCATIONS : has
  INVENTORY_LOCATIONS ||--o{ INVENTORY_BALANCES : tracks
  PRODUCT_VARIANTS ||--o{ INVENTORY_BALANCES : stocked_at
  INVENTORY_BALANCES ||--o{ INVENTORY_RESERVATIONS : reserves
  INVENTORY_RESERVATIONS ||--o| CARTS : for_cart
  INVENTORY_RESERVATIONS ||--o| ORDERS : for_order
  INVENTORY_LOCATIONS ||--o{ INVENTORY_MOVEMENTS : records
  PRODUCT_VARIANTS ||--o{ INVENTORY_MOVEMENTS : moved
  TENANTS ||--o{ INVENTORY_ADJUSTMENTS : initiates
  INVENTORY_ADJUSTMENTS ||--o{ INVENTORY_ADJUSTMENT_ITEMS : details
```

## Payment & Shipping Relationships

```mermaid
erDiagram
  TENANTS ||--o{ PAYMENT_GATEWAYS : configures
  ORDERS ||--o{ PAYMENT_INTENTS : creates
  ORDERS ||--o{ PAYMENTS : receives
  PAYMENTS ||--o{ REFUNDS : can_have
  REFUNDS ||--o{ REFUND_ITEMS : itemizes
  REFUNDS ||--o{ REFUND_EVENTS : tracks
  PAYMENT_INTENTS }o--|| PAYMENT_GATEWAYS : uses
  TENANTS ||--o{ PAYMENT_EVENTS : receives_webhooks

  TENANTS ||--o{ SHIPPING_ZONES : defines
  SHIPPING_ZONES ||--o{ SHIPPING_ZONE_REGIONS : covers
  SHIPPING_ZONES ||--o{ SHIPPING_METHODS : has
  SHIPPING_METHODS ||--o{ SHIPPING_RATES : priced_by
  ORDERS ||--o{ SHIPMENTS : fulfilled_by
  SHIPMENTS ||--o{ SHIPMENT_EVENTS : tracked_by
  SHIPPING_PROVIDERS ||--o{ TENANT_SHIPPING_PROVIDERS : configured_by
  SHIPMENTS ||--o{ SHIPMENT_LABELS : labels
```

## Promotions Relationships

```mermaid
erDiagram
  TENANTS ||--o{ BANNERS : owns
  TENANTS ||--o{ FLASH_SALES : runs
  FLASH_SALES ||--o{ FLASH_SALE_PRODUCTS : includes
  FLASH_SALE_PRODUCTS }o--|| PRODUCT_VARIANTS : discounts
  TENANTS ||--o{ PROMOTIONS : runs
  PROMOTIONS ||--o{ PROMOTION_RULES : checks
  PROMOTIONS ||--o{ PROMOTION_REWARDS : grants
  TENANTS ||--o{ FAQS : owns
  FAQS ||--o{ FAQ_TRANSLATIONS : translates
  TENANTS ||--o{ CMS_PAGES : owns
  CMS_PAGES ||--o{ CMS_PAGE_TRANSLATIONS : translates
  TENANTS ||--o{ FAQ_CATEGORIES : has
  FAQ_CATEGORIES ||--o{ FAQ_CATEGORY_TRANSLATIONS : translates
  FAQS }o--o| FAQ_CATEGORIES : categorized_in
  TENANTS ||--o{ CONTACT_MESSAGES : receives
  CONTACT_MESSAGES ||--o{ CONTACT_MESSAGE_REPLIES : has
```

## Marketplace Finance & Operations Relationships

```mermaid
erDiagram
  TENANTS ||--o{ COMMISSION_RULES : defines
  VENDORS ||--o{ COMMISSION_RULES : may_override
  ORDER_ITEMS ||--o{ ORDER_ITEM_COMMISSIONS : calculates
  VENDORS ||--o{ SETTLEMENTS : receives
  SETTLEMENTS ||--o{ SETTLEMENT_LINES : contains
  SETTLEMENTS ||--o{ PAYOUTS : pays
  PAYOUTS ||--o{ PAYOUT_EVENTS : tracks

  TENANTS ||--o{ SUPPORT_TICKETS : owns
  SUPPORT_TICKETS ||--o{ SUPPORT_TICKET_MESSAGES : contains
  SUPPORT_TICKETS ||--o{ SUPPORT_TICKET_ATTACHMENTS : attaches
  TENANTS ||--o{ AUDIT_LOGS : records
  TENANTS ||--o{ MEDIA : stores
  TENANTS ||--o{ IMPORT_JOBS : imports
  TENANTS ||--o{ EXPORT_JOBS : exports
  TENANTS ||--o{ SEARCH_EVENTS : analyzes
  TENANTS ||--o{ RECOMMENDATION_SNAPSHOTS : recommends
```
