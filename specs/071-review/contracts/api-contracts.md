# API Contract: Review Module — Implementation

> **Revised 2026-08-06** — verified-purchase is now enforced on submit;
> `is_verified_purchase` reflects a real delivered-order-line lookup, not
> a constant `false`.

## Public surface (`api/user/v1`) — no auth

| Route | Description |
|---|---|
| `GET /products/{slug}/reviews` | Approved only, paginated |
| `GET /products/{slug}/reviews/summary` | Avg, distribution |
| `GET /products/{slug}/questions` | Published questions + answers |

## User surface (`api/user/v1`) — auth required

| Route | Body / Notes |
|---|---|
| `POST /products/{productId}/reviews` | `{order_item_id, rating, title?, body?}` — `order_item_id` must reference a **delivered** line owned by the user in the resolved tenant for this product; on success `is_verified_purchase = true`. 422 otherwise. |
| `PUT /products/{productId}/reviews/{review}` | Own review only; rating/title/body editable |
| `DELETE /products/{productId}/reviews/{review}` | Own review only |
| `POST /reviews/{review}/helpful` | `{vote: helpful\|not_helpful}` — upsert, one per user |
| `POST /reviews/{review}/images` | Max 5 per review |
| `POST /products/{productId}/questions` | `{question}` |

## Tenant surface (`api/tenant/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `GET /reviews` | `tenantPermission:reviews.show` | List (own tenant) |
| `PUT /reviews/{review}/approve` | `tenantPermission:reviews.approve` | Approve → summary updated |
| `PUT /reviews/{review}/reject` | `tenantPermission:reviews.reject` | `{reason}` |
| `POST /reviews/{review}/respond` | `tenantPermission:reviews.respond` | Respond as store (`replier_type = TenantAdmin`) |
| `GET /reviews/export` | `tenantPermission:reviews.export` | xlsx — queued export |
| `GET\|PUT /review-settings` | `tenantPermission:review_settings.manage` | Read/write `review_auto_approve` |
| `GET\|POST /questions` | `tenantPermission:reviews.show` | List / manage questions |
| `PUT /questions/{question}/publish` | `tenantPermission:reviews.approve` | pending → published |
| `POST /questions/{question}/answer` | `tenantPermission:reviews.respond` | `responder_type = TenantAdmin` |

## Vendor surface (`api/vendor/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `POST /reviews/{review}/respond` | `vendorPermission:reviews.respond` | Own product only (`reviews.product_id → products.vendor_id`), one reply per review; `replier_type = VendorAdmin`. Wrong vendor → **404, not 403**. |
| `POST /questions/{question}/answer` | `vendorPermission:reviews.respond` | Own product only; `responder_type = VendorAdmin`, `is_official = 1` |

## Admin surface (`api/admin/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `GET /reviews` | `permission:reviews.show` | Cross-tenant abuse pattern oversight |
| `DELETE /reviews/{review}` | `permission:reviews.reject` | Platform-level takedown (sets `status = hidden`) |

## Background flows (not HTTP)

| Flow | Trigger | Effect |
|---|---|---|
| Review-request reminder | `OrderDelivered` event (from `Modules/Order`) | Queues `SendReviewRequestJob`, delayed 3 days; idempotent per order; skips already-reviewed `order_item_id`s; emails the buyer. |
| Submitted notification | Review `status = pending` on create | Notifies Tenant Admin (database + push). |
| Moderation outcome | Review approved/rejected | Notifies reviewer (database). |
| Reply notification | Vendor/Tenant reply created | Emails reviewer. |

## Response shape

`ReviewResource` exposes `rating`/`title`/`body`/`status`/
`is_verified_purchase` (truthful — `true` when a delivered line backed
the review)/`helpful_count`/`images[]`/`response` (nested, if any).
`ProductRatingSummaryResource` exposes `avg_rating`/`review_count`/
distribution counts.
