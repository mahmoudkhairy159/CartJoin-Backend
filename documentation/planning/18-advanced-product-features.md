# 18 — Advanced Product Features

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

## Overview

Real e-commerce platforms support product capabilities well beyond simple/variable
products. This document covers: pre-orders, backorders, product bundles, digital
products, volume/bulk pricing, min/max order quantity, recently viewed, and
product comparison.

---

## 1. Pre-Order & Backorder Support

### Extension to: Product Module

### Data Model Changes

```sql
-- Add to product_variants table:
allow_backorder       UNSIGNED TINYINT DEFAULT 0
backorder_limit       INT NULLABLE                -- max units on backorder
pre_order_message     VARCHAR(255) NULLABLE       -- "Ships Feb 2026"
pre_order_release_at  TIMESTAMP NULLABLE          -- expected availability date
```

### Business Rules

| State | `on_hand` | `allow_backorder` | Purchasable? | Display |
|---|---|---|---|---|
| In stock | > 0 | any | Yes | "In Stock" |
| Out of stock | 0 | false | No | "Out of Stock" |
| Backorder | 0 | true | Yes (up to limit) | "Ships in X days" |
| Pre-order | 0 | true + `pre_order_release_at` set | Yes | "Pre-order — Ships [date]" |

### Checkout Handling
- Pre-order / backorder items get an `inventory_reservation` like normal items
  but with `type = backorder` so they are tracked separately
- Order item carries a `is_preorder` flag and `expected_at` snapshot
- Order confirmation email includes pre-order notice for applicable items

---

## 2. Product Bundles

### Module: `ProductBundle` (or extend Product module)
**Dependencies**: Product, Cart, Order, Inventory

### Concept
A bundle is a parent product containing 2+ component products/variants sold
together at a fixed bundle price or with a percentage discount.

### Data Model

```
product_bundles
  id, product_id (the parent bundle product — type = 'bundle')
  tenant_id
  pricing_type (fixed|percentage_discount)
  discount_percentage (decimal, nullable)
  created_at, updated_at

product_bundle_items
  id, bundle_id, variant_id,
  quantity (int, default 1)
  is_optional (unsignedTinyInteger, default 0)   -- user can toggle some components
  sort_order
```

### Bundle Pricing Logic

```
if pricing_type = fixed:
    bundle_price = product.price (set directly on the bundle product)

if pricing_type = percentage_discount:
    individual_total = Σ(variant.price × quantity)
    bundle_price = individual_total × (1 - discount_percentage/100)
```

### Cart/Inventory Handling
- Adding a bundle to cart adds ONE cart_item referencing the bundle product
- At checkout, inventory is reserved for each component variant individually
- `OrderItem` for a bundle stores the bundle product name + price snapshot;
  component items stored as `order_bundle_items` sub-table (optional)

---

## 3. Digital / Downloadable Products

### Module: `DigitalProduct`
**Dependencies**: Product, Order, User

### Concept
After a confirmed payment for a digital product, the User receives a
download link (time-limited, download-count-limited).

### Data Model

```
digital_assets
  id, product_id, tenant_id,
  file_path (stored encrypted path / S3 signed key)
  file_name, file_size, file_type
  created_at, updated_at

digital_entitlements (granted to Users after purchase)
  id, tenant_id, order_item_id, user_id, digital_asset_id,
  download_limit (int, nullable)
  download_count (int, default 0)
  expires_at (timestamp, nullable)
  last_downloaded_at
  created_at

-- Add to products table:
is_digital (unsignedTinyInteger, default 0)
```

### Delivery Flow

```
OrderConfirmed event
  → If order contains digital products:
      → CreateDigitalEntitlementsJob
      → For each digital product order_item:
          → Create digital_entitlement record
          → Generate time-limited signed download URL (valid 48h by default)
          → Email download link to User
```

### Download URL Generation

```
GET /api/user/downloads/{entitlement_token}
  → Validate: token not expired, download_count < download_limit
  → Generate S3 pre-signed URL (valid 5 minutes) or serve file stream
  → Increment download_count
  → Return redirect to signed URL
```

### Key Rules
- Digital products have no physical shipping — shipping is skipped at checkout
- No inventory tracking for digital products (`is_digital = true` bypasses inventory)
- Download links are per-order, not permanent
- Admin can re-issue download links manually

---

## 4. Volume / Bulk Pricing

### Extension to: Product Module (`product_prices` table)

### Concept
Price tiers based on quantity — buy more, pay less. Common in B2B and wholesale.

### Data Model (existing `product_prices` table extended)

```sql
-- product_prices already has:
-- variant_id, tenant_id, type, price, min_quantity, start_at, end_at

-- Ensure the right type values:
-- type = 'bulk' for quantity-based discounts
-- min_quantity = the minimum quantity to trigger this price
```

### Tier Examples

| Min Qty | Price Per Unit |
|---|---|
| 1 | EGP 100.00 |
| 5 | EGP 90.00 |
| 10 | EGP 80.00 |
| 50 | EGP 70.00 |

### Price Resolution Update

Add bulk pricing as step 1.5 in the price resolution order:

```
1. Flash sale price (if active)
1.5. Bulk price tier (if quantity qualifies) ← NEW
2. User group / tier price
3. Regular price
```

`BulkPricingService::resolve(int $variantId, int $quantity, int $tenantId): float`

---

## 5. Min/Max Order Quantity

### Extension to: `product_variants` table

```sql
-- Add to product_variants:
min_order_quantity   INT DEFAULT 1
max_order_quantity   INT NULLABLE    -- NULL = no limit
```

### Enforcement

In `CartService::addItem()` and `CartService::updateItem()`:
```php
if ($qty < $variant->min_order_quantity)
    throw new ValidationException("Minimum order quantity is {$variant->min_order_quantity}");

if ($variant->max_order_quantity && $qty > $variant->max_order_quantity)
    throw new ValidationException("Maximum order quantity is {$variant->max_order_quantity}");
```

Also validate at checkout in `CheckoutService::validateCart()`.

---

## 6. Recently Viewed Products

### Storage: Redis (not DB)

```
Key: recently_viewed:{tenant_id}:{user_id}   (sorted set, score = timestamp)
Max items: 20 (ZREMRANGEBYRANK)
TTL: 30 days
```

For guests: use `session_id` instead of `user_id`.

### API

```
GET  /api/user/recently-viewed         (returns up to 10 product slugs/resources)
POST /api/user/recently-viewed/{slug}  (record view event — called by frontend)
```

### Product Recommendation — "You May Also Like"

Phase 1 (simple co-purchase):
```sql
SELECT oi2.product_id, COUNT(*) as frequency
FROM order_items oi1
JOIN order_items oi2 ON oi1.order_id = oi2.order_id AND oi2.product_id != oi1.product_id
WHERE oi1.product_id = :pid AND oi1.tenant_id = :tid
GROUP BY oi2.product_id
ORDER BY frequency DESC
LIMIT 6
```

Cached per product: `recommendations:{tenant_id}:{product_id}`, TTL 1 hour.

Phase 2: ML-based collaborative filtering (out of scope for now).

---

## 7. Product Comparison

### Storage: Redis (session-based)

Users can compare up to 4 products:
```
Key: product_compare:{tenant_id}:{session_id}   (list, max 4)
```

### API

```
POST   /api/user/compare/add     { product_id }  → 422 if > 4 items
DELETE /api/user/compare/remove  { product_id }
GET    /api/user/compare          → products with specs merged for comparison table
DELETE /api/user/compare          → clear list
```

The comparison response includes a merged attribute table showing all
attributes side-by-side, with null/dash for missing values.

---

## 8. Product Q&A (Questions & Answers)

### Extension to: Review Module

```
product_questions
  id, tenant_id, product_id, user_id (nullable),
  question (text), status (pending|published|rejected)
  created_at, updated_at

product_answers
  id, question_id, responder_id, responder_type (user|tenant_admin)
  answer (text), is_official (unsignedTinyInteger, default 0), helpful_count (int)
  created_at, updated_at
```

Public Users can ask questions on product pages. Tenant admins answer officially.
Other Users can also answer (marked non-official).

---

## 9. Restock Notifications

### Extension to: Inventory + Wishlist Modules

```
restock_subscriptions
  id, tenant_id, variant_id, user_id, email (for guests),
  notified_at (nullable), created_at
  UNIQUE(tenant_id, variant_id, user_id)
```

Flow:
```
User on out-of-stock product page
  → POST /api/user/products/{variant}/restock-notify  { email? }
  → Record in restock_subscriptions

InventoryService::confirmReservation() or ::addStock()
  → If new available > 0 AND subscriptions exist:
      → Dispatch NotifyRestockSubscribersJob
      → Job sends email to each subscriber
      → Sets notified_at, prevents duplicate notifications
```
