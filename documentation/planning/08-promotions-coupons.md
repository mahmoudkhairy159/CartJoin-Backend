# 08 — Coupons & Promotions

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

## Coupon Types

| Type | Behavior | Example |
|---|---|---|
| `percentage` | Discount = subtotal × (value/100), capped at max_discount_amount | 20% off, max $50 |
| `fixed` | Discount = MIN(value, subtotal) | $15 off |
| `free_shipping` | Discount = shipping_total | Free delivery |

---

## Coupon Eligibility Rules

All rules are AND-combined. A coupon is valid only if ALL applicable
rules pass.

| Rule Field | Description |
|---|---|
| `is_active` | Must be true |
| `starts_at / ends_at` | Current time within the window |
| `usage_limit_global` | Total redemptions < limit (if set) |
| `usage_limit_per_customer` | This customer's redemptions < limit (if set) |
| `min_order_amount` | Cart subtotal ≥ threshold (if set) |
| `coupon_products` | At least one cart item is in the allowed product set (if any rows exist) |
| `coupon_categories` | At least one cart item's product is in the allowed category set (if any rows exist) |
| `first_order_only` | Customer has zero prior completed orders (if true) |

---

## Coupon Application Flow

```
Customer submits coupon code at cart
    │
    ▼
CouponService::validate($code, $cart, $user)
    ├── Fetch coupon by (tenant_id, code) → 404 if not found
    ├── Check each eligibility rule → return specific error per rule failure
    └── Return CouponValidationResult (valid + calculated discount)
    │
    ▼
CouponService::apply($coupon, $cart)
    ├── Set cart.coupon_id, cart.coupon_code, cart.coupon_discount
    └── Recalculate cart totals
    │
    ▼
At checkout (re-validate — always):
    CouponService::validate() again → if now invalid, abort checkout
    │
    ▼
Order placed:
    ├── Snapshot coupon_id, coupon_code, coupon_discount into order
    ├── Create coupon_redemptions (status = pending)
    └── Increment coupons.used_count (optimistic, use DB atomic increment)
    │
    ▼
Payment confirmed:
    └── Update coupon_redemptions.status = confirmed
```

---

## Flash Sales

Flash sales are time-limited price overrides on specific variants.

### Business Rules
1. Only one active flash sale can apply to a variant at a time.
2. Flash sale price MUST be less than the variant's regular price.
3. Flash sales have an optional `stock_limit` per variant — when `sold_count`
   reaches `stock_limit`, the sale price no longer applies even if the campaign
   is still active.
4. Flash sale pricing is applied BEFORE coupon discounts.
5. Flash sale status transitions: `draft → active → ended | cancelled`

### Price Resolution with Flash Sale
```
FlashSalePriceResolver::resolve($variantId, $tenantId):
  sale = flash_sale_products
            .join flash_sales
            .where tenant_id = tenantId
            .where variant_id = variantId
            .where flash_sales.status = 'active'
            .where flash_sales.starts_at <= NOW()
            .where flash_sales.ends_at >= NOW()
            .where (stock_limit IS NULL OR sold_count < stock_limit)
            .where is_active = true
            .first()
  return sale ? sale.sale_price : variant.price
```

### Flash Sale stock_limit Increment
When an order is confirmed (payment paid), increment `flash_sale_products.sold_count`
for the relevant variants. This uses `DB::table(...)->increment()` for atomicity.

---

## Promotional Banners

Banners are content items, not discount rules. They are shown to customers
on the storefront based on placement and schedule. No business-logic gating —
they are purely informational/CTA.

### Placement Identifiers (configurable)
```
homepage_hero       — main hero carousel
homepage_promo      — secondary promo section
category_top        — above category listing
product_page_side   — product detail sidebar
popup               — modal overlay
sidebar_sticky      — persistent sidebar
```

### Active Banner Query
```sql
SELECT * FROM banners
WHERE tenant_id = ?
  AND placement = ?
  AND is_active = 1
  AND (starts_at IS NULL OR starts_at <= NOW())
  AND (ends_at IS NULL OR ends_at >= NOW())
ORDER BY sort_order ASC
```

---

## Future: Automatic Cart Promotions (Post-MVP)

For "buy 2 get 1 free" or tiered-discount rules, a `promotion_rules` feature
set can be added to the Coupon module:

```
promotion_rules
  id, tenant_id, name, type (buy_x_get_y|spend_x_get_y|tiered_discount),
  conditions (json), actions (json), priority (int),
  starts_at, ends_at, is_active
```

The `CartPricingService` evaluates all active rules at cart recalculation time.
Rule priority determines order of application. This is a Phase 3+ feature.
