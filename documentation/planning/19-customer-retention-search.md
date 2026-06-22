# 19 — User Retention, Search & Discovery

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

---

## Part A: Abandoned Cart Recovery

### Extension to: Cart Module

### Why It Matters
Shopify data shows 70%+ of carts are abandoned. Even recovering 5-10% has
significant revenue impact. Abandoned cart recovery emails are one of the
highest-ROI marketing automations in e-commerce.

### Flow

```
User adds items to cart, then leaves
    ↓
AbandonedCartJob fires after configurable idle time (default: 1 hour)
    ↓
If cart.user_id is set (authenticated) AND cart has items AND no order placed:
    → Send "You left something behind" email
    → Include cart items summary, total, and "Complete Purchase" CTA
    → Record notification sent timestamp on cart (abandoned_notified_at)
    ↓
After second idle period (default: 24 hours) → second reminder (optional)
```

### Data Model Changes

```sql
-- Add to carts table:
abandoned_notified_at    TIMESTAMP NULLABLE
abandoned_at             TIMESTAMP NULLABLE
recovery_token           VARCHAR(64) NULLABLE UNIQUE   -- magic link token
```

Recovery link: `GET /cart/recover/{token}` — restores cart and logs User in
via one-time token (valid 7 days).

### Configuration (per tenant in `storefront_settings`)

```
abandoned_cart_recovery_enabled  (unsignedTinyInteger, default 0)
abandoned_cart_delay_1_hours     (int, default 1)
abandoned_cart_delay_2_hours     (int, default 24)
abandoned_cart_discount_enabled  (unsignedTinyInteger, default 0)  -- offer coupon in recovery email
abandoned_cart_discount_code     (varchar, nullable) -- auto-created coupon
```

### API

```
POST  /api/user/cart/recover        { token }   → restore cart + auto-login
GET   /api/tenant/reports/abandoned-carts  → rate, recovery rate, revenue recovered
```

---

## Part B: Price Drop Alerts

### Extension to: Product Module (Wishlist integration)

```
price_drop_subscriptions
  id, tenant_id, variant_id, user_id,
  subscribed_price (decimal)  -- price at time of subscription
  notified_at (nullable)
  created_at
  UNIQUE(tenant_id, variant_id, user_id)
```

`ProductObserver` watches for price decreases on variants:
- If `new price < old price`:
  - Query `price_drop_subscriptions WHERE variant_id = ? AND subscribed_price > new_price`
  - Dispatch `NotifyPriceDropSubscribersJob`

API:
```
POST   /api/user/products/{variant}/price-alert
DELETE /api/user/products/{variant}/price-alert
```

---

## Part C: User Groups & Price Lists

### Module: `PriceList`
**Namespace**: `Modules\PriceList`
**Dependencies**: User, Product, Coupon, Tenant

### Why

B2B commerce requires wholesale pricing. Retail stores need VIP/premium User
pricing. Without User groups, the only tool is coupons — which are not designed
for permanent price overrides.

### Data Model

```
user_groups
  id, tenant_id, name, description, is_default (unsignedTinyInteger, default 0)
  INDEX(tenant_id)

user_group_members
  user_group_id, user_id
  PRIMARY KEY(user_group_id, user_id)

price_lists
  id, tenant_id, user_group_id, name
  currency, is_active (unsignedTinyInteger, default 1)
  valid_from, valid_to (nullable)
  created_at, updated_at

price_list_items
  id, price_list_id, variant_id,
  price (decimal 10,2)
  INDEX(price_list_id, variant_id)
```

### Price Resolution Update (Full Order)

```
1. Active flash sale for this variant
2. Price list for User's group (if active price list exists)
3. Bulk pricing tier (based on quantity)
4. Regular product_variants.price
```

`PriceListService::resolvePrice(int $variantId, ?User $user, int $tenantId): float`

### API Endpoints

```
// Tenant admin
GET|POST         /api/tenant/user-groups
GET|PUT|DELETE   /api/tenant/user-groups/{group}
POST             /api/tenant/user-groups/{group}/members     { user_ids[] }
DELETE           /api/tenant/user-groups/{group}/members/{user}

GET|POST         /api/tenant/price-lists
GET|PUT|DELETE   /api/tenant/price-lists/{list}
GET|POST         /api/tenant/price-lists/{list}/items           (bulk set prices)
```

### ACL Keys
```
user_groups.manage
price_lists.manage
```

---

## Part D: Full-Text Search & Faceted Filtering

### Why Make Search P1

Search is how Users find products. DB `LIKE` queries don't scale.
Moving Scout + Meilisearch from Phase 8 to Phase 1.5 is strongly recommended.

### Search Architecture

**Laravel Scout** with **Meilisearch** as the engine.

Index per tenant: `products_{tenant_id}` — enforces tenant isolation in search.

#### Indexed Fields per Product
```json
{
  "id": 1,
  "name": "Red Running Shoes",          // translated, current locale
  "description": "...",
  "sku": "SHOES-001-RED",
  "slug": "red-running-shoes",
  "category_ids": [5, 12],
  "brand_id": 3,
  "vendor_id": null,
  "attributes": { "color": "Red", "size": "42" },
  "price_min": 299.00,
  "price_max": 399.00,
  "avg_rating": 4.5,
  "review_count": 120,
  "is_in_stock": true,
  "is_featured": false,
  "published_at": "2026-01-01T00:00:00Z",
  "tags": ["running", "sports", "nike"]
}
```

#### Faceted Filtering
Meilisearch `filterableAttributes`: `category_ids`, `brand_id`, `attributes.*`,
`price_min`, `price_max`, `is_in_stock`, `avg_rating`.

Storefront request:
```
GET /api/user/search?q=shoes&filter=category_ids=5&filter=attributes.color=Red
                        &filter=price_min>=100&filter=price_max<=500
                        &sort=avg_rating:desc&page=1&hitsPerPage=24
```

Returns: hits, facet distribution, total hits count.

#### Auto-complete / Suggestions

```
GET /api/user/search/suggest?q=sho
→ Meilisearch prefix search on name field
→ Return top 5 product names + category suggestions
```

#### Search Analytics (Phase 3+)

```
search_logs
  id, tenant_id, query, results_count, clicked_product_id (nullable), created_at
  INDEX(tenant_id, query, created_at)
```

`GET /api/tenant/reports/search` — top queries, zero-result queries, click-through rate.

#### Scout Index Sync

`ProductObserver` dispatches `SyncProductSearchIndexJob` on:
- Product create/update/delete
- Status change (publish/unpublish)
- Variant price change
- Inventory balance update (is_in_stock flip)

---

## Part E: Outbound Webhooks (Tenant-Configured)

### Module: `Webhook` (or extend Core)
**Namespace**: `Modules\Webhook`

### Why
Tenants need to integrate their store with external systems (ERP, CRM, accounting).
Instead of building all integrations internally, expose outbound webhooks.

### Data Model

```
tenant_webhooks
  id, tenant_id, url (varchar), secret (varchar, encrypted)
  events (json)   -- ["order.placed", "order.confirmed", "payment.succeeded", ...]
  is_active (unsignedTinyInteger, default 1)
  last_triggered_at, last_status_code (int)
  created_at, updated_at
  INDEX(tenant_id, is_active)

tenant_webhook_deliveries
  id, tenant_webhook_id,
  event_type, payload (json)
  status (pending|delivered|failed)
  http_status_code (int, nullable)
  response_body (text, nullable)
  attempt_count (int, default 0)
  next_retry_at (timestamp, nullable)
  delivered_at (timestamp, nullable)
  created_at
  INDEX(tenant_webhook_id, status)
```

### Supported Outbound Events

```
order.placed
order.confirmed
order.status_changed
order.cancelled
order.delivered
payment.succeeded
payment.failed
payment.refunded
shipment.dispatched
shipment.delivered
inventory.low_stock
review.published
return.approved
return.refunded
```

### Delivery Flow

```
DomainEvent fires (e.g. OrderPlaced)
  → WebhookDispatcherListener
      → Find active tenant_webhooks WHERE events CONTAINS 'order.placed'
      → For each: create tenant_webhook_delivery (status=pending)
      → Dispatch DeliverWebhookJob (queue: default)

DeliverWebhookJob:
  → POST to webhook.url with HMAC-signed payload
  → On success: status=delivered
  → On failure: increment attempt_count, schedule retry (exponential backoff)
  → After 3 failures: status=failed, notify tenant admin
```

### API Endpoints

```
// Tenant admin
GET|POST         /api/tenant/webhooks
GET|PUT|DELETE   /api/tenant/webhooks/{webhook}
POST             /api/tenant/webhooks/{webhook}/test   (send test payload)
GET              /api/tenant/webhooks/{webhook}/deliveries
POST             /api/tenant/webhooks/{webhook}/deliveries/{delivery}/retry
```

### ACL Keys
```
webhooks.manage
webhooks.deliveries.view
webhooks.deliveries.retry
```
