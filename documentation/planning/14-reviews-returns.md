# 14 — Reviews, Ratings & Returns

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

---

## Part A: Review & Rating System

### Why It Matters
Reviews are the single biggest conversion driver on any e-commerce platform.
Amazon's research shows products with reviews convert 3-4× better than those
without. For a multitenant platform, each tenant's storefront needs its own
review ecosystem scoped to their products.

### Module: `Review`
**Namespace**: `Modules\Review`
**Dependencies**: Product, User, Order, Notification

### Data Model

```
reviews
  id, tenant_id, product_id, user_id, order_item_id (nullable)
  rating (tinyint 1–5)
  title (varchar, nullable)
  body (text, nullable)
  status (pending|approved|rejected|hidden)
  is_verified_purchase (unsignedTinyInteger, default 0) — 1 if order_item_id is set
  helpful_count (int, default 0)
  not_helpful_count (int, default 0)
  approved_by_id, approved_at
  created_at, updated_at
  UNIQUE(tenant_id, product_id, user_id)
  INDEX(tenant_id, product_id, status)
  INDEX(tenant_id, user_id)

review_images
  id, review_id, path, sort_order

review_votes (helpful/not-helpful)
  id, review_id, user_id, vote (helpful|not_helpful)
  UNIQUE(review_id, user_id)

review_responses (merchant reply)
  id, review_id, tenant_id, replier_id, replier_type, body
  created_at, updated_at

product_rating_summaries (cache table)
  product_id, tenant_id
  avg_rating (decimal 2,1)
  review_count (int)
  rating_1_count … rating_5_count
  updated_at
  UNIQUE(tenant_id, product_id)
```

### Business Rules

1. Only users who purchased a product via a completed order can post a **verified** review.
   Non-purchasers CAN review (unverified) if tenant enables `allow_unverified_reviews`.
2. One review per `(tenant_id, product_id, user_id)`.
3. Reviews are `pending` by default. They become visible only after `approved`.
   Tenant can set `auto_approve = true` in settings to skip moderation.
4. Review images limited to 5 per review (configurable).
5. Merchant reply is visible to all; only one reply per review per tenant admin.
6. `product_rating_summaries` is updated by an observer after any review status change.
7. Minimum review window: User can only review after order `delivered` status.
8. `is_verified_purchase` is set by checking `order_items WHERE user_id AND product_id AND order.status = delivered`.

### Rating Summary Update

Updated atomically using `DB::table('product_rating_summaries')->updateOrInsert()` inside
a `ReviewObserver` after each review create/update/delete.

Storefront product listing queries can JOIN `product_rating_summaries` for
`avg_rating` and `review_count` display.

### API Endpoints

```
// Public storefront (no auth)
GET  /api/user/products/{slug}/reviews          { sort, rating_filter, page }
GET  /api/user/products/{slug}/reviews/summary  { avg, distribution }

// User (auth required)
POST /api/user/products/{productId}/reviews            write review
PUT  /api/user/products/{productId}/reviews/{review}   update own review
DELETE /api/user/products/{productId}/reviews/{review}
POST /api/user/reviews/{review}/helpful                vote helpful
POST /api/user/reviews/{review}/images                 upload review photo

// Tenant admin
GET|PUT /api/tenant/reviews                       list + moderate
PUT     /api/tenant/reviews/{review}/approve
PUT     /api/tenant/reviews/{review}/reject
POST    /api/tenant/reviews/{review}/respond      merchant reply
GET     /api/tenant/reviews/export

// Admin (platform moderation)
GET     /api/admin/reviews
DELETE  /api/admin/reviews/{review}               hard-delete abuse
```

### ACL Keys
```
reviews.show / approve / reject / respond / export
```

### Events & Jobs

| Event | Trigger | Action |
|---|---|---|
| `ReviewPublished` | Status → approved | Notify User their review is live |
| `ReviewSubmitted` | New review created | Notify tenant admin to moderate |
| `MerchantReplied` | Merchant adds response | Notify reviewer |

### Notification Prompt (Post-Delivery)

`SendReviewRequestJob` fires 3 days after `OrderDelivered` event:
- Sends email to User with "How was your order?" CTA
- Respects `user_notification_settings` opt-out

---

## Part B: Returns & RMA Management

### Why It Matters
Returns are inevitable. A clear, trackable return flow protects the tenant's
reputation, automates inventory restocking, and connects to refund processing.

### Module: `Return`
**Namespace**: `Modules\Return`
**Dependencies**: Order, Inventory, Payment, Notification, Shipping

### Data Model

```
return_requests
  id, tenant_id, order_id, user_id
  status (pending|approved|rejected|received|restocked|refunded|exchanged)
  return_number (varchar, unique per tenant)
  reason (defective|wrong_item|changed_mind|damaged|other)
  notes (text, nullable)
  User_notes (text, nullable)
  approved_by_id, approved_at
  received_at, restocked_at
  refund_method (original_payment|store_credit|exchange)
  created_at, updated_at
  UNIQUE(tenant_id, return_number)
  INDEX(tenant_id, order_id)
  INDEX(tenant_id, status)

return_items
  id, return_request_id, order_item_id, variant_id
  quantity_requested (int)
  quantity_received (int, nullable)
  condition (new|good|damaged|unusable)
  restock (unsignedTinyInteger, default 1)

return_shipments (carrier tracking for return)
  id, return_request_id, carrier, tracking_number, tracking_url
  shipped_at, received_at

return_policy_settings (per tenant, stored in tenant_settings or own table)
  tenant_id, return_window_days (int, default 30)
  allow_exchange (unsignedTinyInteger, default 0)
  restocking_fee_percentage (decimal, default 0)
  require_original_packaging (unsignedTinyInteger, default 0)
  non_returnable_categories (json — category IDs)
```

### Return Status Lifecycle

```
pending
  ├── approved   (tenant reviews and accepts)
  └── rejected   (tenant rejects with reason)

approved
  └── received   (tenant marks physical return received)

received
  ├── restocked  (items added back to inventory)
  └── (if unusable: write-off movement)

restocked / received
  └── refunded   (cash refund or store credit issued)
  └── exchanged  (replacement order created)
```

### Business Rules

1. Return request allowed only within `return_window_days` of `order.delivered_at`.
2. Only items from `delivered` orders can be returned.
3. Non-returnable categories (e.g. perishables, intimate wear) enforced at validation.
4. On `received` → `restocked`: `InventoryService::addStock(variantId, quantity, 'return', returnRequest)`.
5. On refund: `RefundService::initiate()` called with refund method (original payment or store credit).
6. Exchange creates a new order with `$0` payment (exchange_order_id FK on return_request).
7. Return number format: `{TENANT_CODE}-RTN-{YYYYMM}-{SEQUENCE}`.

### API Endpoints

```
// user surface
GET   /api/user/orders/{order}/return-eligibility    { eligible, window_expires_at, items }
POST  /api/user/orders/{order}/returns               { items: [{order_item_id, qty, reason}] }
GET   /api/user/returns
GET   /api/user/returns/{return}

// Tenant admin surface
GET   /api/tenant/returns
GET|PUT /api/tenant/returns/{return}
POST  /api/tenant/returns/{return}/approve
POST  /api/tenant/returns/{return}/reject       { reason }
POST  /api/tenant/returns/{return}/mark-received
POST  /api/tenant/returns/{return}/restock
POST  /api/tenant/returns/{return}/refund       { method, amount }
GET   /api/tenant/returns/export
PUT   /api/tenant/return-policy                 { window_days, restocking_fee, ... }

// Admin surface
GET   /api/admin/returns
```

### ACL Keys
```
returns.show / approve / reject / mark_received / restock / refund / export
return_policy.manage
```

### Events

| Event | Trigger | Action |
|---|---|---|
| `ReturnRequested` | User submits return | Notify tenant admin |
| `ReturnApproved` | Tenant approves | Email instructions to User |
| `ReturnRejected` | Tenant rejects | Email rejection reason to User |
| `ReturnReceived` | Tenant marks received | Update status, trigger restock/refund |
| `ReturnRestocked` | Inventory added back | Update inventory balance |
| `ReturnRefunded` | Refund processed | Notify User |
