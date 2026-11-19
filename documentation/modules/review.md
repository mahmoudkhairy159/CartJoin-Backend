# Review Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Implemented (2026-08-06) — full Controller→Service→Repository→Contract stack across Admin/Tenant/Vendor/User/public surfaces; verified-purchase enforced against real `order_items → orders` (status = delivered) data; atomic `ProductRatingSummary` via a bound `ReviewObserver`; vendor dual-scoped replies; Q&A; helpful voting; 5-image cap; post-delivery review-request email on `OrderDelivered`; moderation/reply notifications. See the [Module Status Matrix](../README.md#module-status-matrix).

**Namespace**: `Modules\Review`
**Guards**: `auth:admin-api`, `auth:tenant-api`, `auth:vendor-api`, `auth:user-api`, public
**Route files**: `admin-api.php`, `tenant-api.php`, `vendor-api.php`, `user-api.php`
**Priority**: P1 (post-order) — build after Order module is live

## Responsibility

Manages product reviews and star ratings submitted by Users. Supports
verified-purchase badges, photo uploads, helpful votes, merchant replies,
Q&A, and review moderation. Maintains a real-time `product_rating_summaries`
table for fast storefront display.

## Durable post-delivery requests (18 November 2026)

`OrderDelivered` synchronously records one tenant/order request while the Order
publication can still retry a failed subscriber. Sending remains queued. The
request stores its due time, retry availability, attempts and sent/skipped
acknowledgement in `review_delivery_requests`; cache expiry is not delivery
permission. Duplicate events/jobs cannot move the due date or send early.

The minimum delay is three days. A trusted immutable delivery receipt supplies
actual delivery time when available; otherwise scheduling starts when the event
is handled, without inventing historical delivery evidence. Future or
pre-placement times are rejected. Test delivery events and immutable test
receipts are excluded, including from verified-purchase lookup.

Before notification creation, the worker locks tenant, fresh order and request,
then rechecks delivered status, the active global buyer and unreviewed lines.
Cancelled/refunded orders, missing buyers and fully reviewed purchases are
marked skipped. Notification email/database records and the request's sent mark
commit together; a failed write rolls both back. Copy follows the buyer's
English/Arabic preference and the worker locale is restored afterward. `sent_at`
means Notification accepted the records, not confirmed external email delivery.

A tenant-aware five-minute maintenance job recovers due requests even if initial
queue dispatch failed. Failures retain exception class only, bounded backoff and
an attention condition after five attempts. An operator attention UI and generic
Notification transport recovery remain separate work; no live delivery claim is
made. Existing serialized review jobs enter the same durable service.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `Review` | `reviews` | `tenant_id`, `product_id`, `user_id`, `order_item_id`, `rating` (1–5), `title`, `body`, `status` (pending\|approved\|rejected\|hidden), `is_verified_purchase`, `helpful_count` |
| `ReviewImage` | `review_images` | `review_id`, `path`, `sort_order` |
| `ReviewVote` | `review_votes` | `review_id`, `user_id`, `vote` (helpful\|not_helpful) |
| `ReviewResponse` | `review_responses` | `review_id`, `tenant_id`, `replier_id`, `replier_type`, `body` |
| `ProductRatingSummary` | `product_rating_summaries` | `product_id`, `tenant_id`, `avg_rating`, `review_count`, `rating_1_count`…`rating_5_count` |
| `ProductQuestion` | `product_questions` | `tenant_id`, `product_id`, `user_id`, `question`, `status` |
| `ProductAnswer` | `product_answers` | `question_id`, `responder_id`, `responder_type`, `answer`, `is_official`, `helpful_count` |

## Database Tables

### `reviews`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `product_id` | bigint unsigned | soft ref (no FK) |
| `user_id` | bigint unsigned | FK → users, cascade |
| `order_item_id` | bigint unsigned | nullable; soft ref (no FK) |
| `rating` | tinyint | — |
| `title` | varchar | nullable |
| `body` | text | nullable |
| `status` | tinyInteger | default `1` (pending). Int-backed: 1=pending, 2=approved, 3=rejected, 4=hidden (`ReviewStatus` enum). Never DB-native enum per constitution. |
| `is_verified_purchase` | tinyint unsigned | default `0` |
| `helpful_count` | integer | default `0` |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Unique: `(tenant_id, product_id, user_id)`. Indexes: `INDEX(tenant_id, product_id)`, `INDEX(tenant_id, status)`

---

### `review_images`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `review_id` | bigint unsigned | FK → reviews, cascade |
| `path` | varchar | — |
| `sort_order` | integer | default `0` |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(review_id)`

---

### `review_votes`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `review_id` | bigint unsigned | FK → reviews, cascade |
| `user_id` | bigint unsigned | FK → users, cascade |
| `vote` | tinyInteger | default `1` (helpful). Int-backed: 1=helpful, 2=not_helpful (`ReviewVoteType` enum). Never DB-native enum per constitution. |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Unique: `(review_id, user_id)`

---

### `review_responses`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `review_id` | bigint unsigned | FK → reviews, cascade |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `replier_id` | bigint unsigned | nullable (nullableMorphs) |
| `replier_type` | varchar | nullable (nullableMorphs) |
| `body` | text | — |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(review_id)`

---

### `product_rating_summaries`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `product_id` | bigint unsigned | soft ref (no FK) |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `avg_rating` | decimal(3,2) | default `0` |
| `review_count` | integer | default `0` |
| `rating_1_count` | integer | default `0` |
| `rating_2_count` | integer | default `0` |
| `rating_3_count` | integer | default `0` |
| `rating_4_count` | integer | default `0` |
| `rating_5_count` | integer | default `0` |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Unique: `(product_id, tenant_id)`. Indexes: `INDEX(tenant_id, product_id)`

---

### `product_questions`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `product_id` | bigint unsigned | soft ref (no FK) |
| `user_id` | bigint unsigned | FK → users, cascade |
| `question` | text | — |
| `status` | tinyInteger | default `1` (pending). Int-backed: 1=pending, 2=published, 3=hidden (`ProductQuestionStatus` enum). Never DB-native enum per constitution. |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id, product_id)`, `INDEX(tenant_id, status)`

---

### `product_answers`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `question_id` | bigint unsigned | FK → product_questions, cascade |
| `responder_id` | bigint unsigned | nullable (nullableMorphs) |
| `responder_type` | varchar | nullable (nullableMorphs) |
| `answer` | text | — |
| `is_official` | tinyint unsigned | default `0` |
| `helpful_count` | integer | default `0` |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(question_id)`

---

## Services & Contracts

| Interface | Implementation |
|---|---|
| `ReviewServiceInterface` | `ReviewService` |
| `ReviewModerationServiceInterface` | `ReviewModerationService` |

### Key Service Methods
- `submit(array $data, User $user): Review`
- `approve(Review $review): Review` — updates rating summary
- `reject(Review $review, string $reason): Review`
- `respond(Review $review, string $body, $replier): ReviewResponse`
- `voteHelpful(Review $review, User $user, string $vote): void`
- `updateRatingSummary(int $productId, int $tenantId): void` — called by observer

## Business Rules

- Verified purchase: `order_item_id IS NOT NULL` AND order status = delivered
- One review per `(tenant_id, product_id, user_id)` — UNIQUE constraint
- `review_auto_approve` setting in `tenant_settings` bypasses moderation queue (added 2026-08-06; the doc's original `auto_approve` name was a column that did not exist)
- Rating summary updated atomically by `ReviewObserver` on every status change
- Minimum 3 days after delivery before review request email fires
- Review photos: max 5, stored via `UploadFileTrait`

## ACL Permission Keys (`config/acl.php`)

```
reviews.show
reviews.approve
reviews.reject
reviews.respond
reviews.export
review_settings.manage
```

## API Endpoints

Vendor review and question reads require `reviews.show`. Posting a review
response or a product answer requires `reviews.respond`. Both operations are
scoped to the authenticated vendor and the selected approved workspace.

```
// Public (storefront — no auth)
GET  /api/user/products/{slug}/reviews          (approved only, paginated)
GET  /api/user/products/{slug}/reviews/summary  (avg, distribution)
GET  /api/user/products/{slug}/questions        (published questions + answers)

// User (auth required)
POST   /api/user/products/{productId}/reviews
PUT    /api/user/products/{productId}/reviews/{review}
DELETE /api/user/products/{productId}/reviews/{review}
POST   /api/user/reviews/{review}/helpful
POST   /api/user/reviews/{review}/images
POST   /api/user/products/{productId}/questions

// Tenant admin
GET    /api/tenant/reviews
PUT    /api/tenant/reviews/{review}/approve
PUT    /api/tenant/reviews/{review}/reject
POST   /api/tenant/reviews/{review}/respond
GET    /api/tenant/reviews/export
GET|POST /api/tenant/questions
PUT    /api/tenant/questions/{question}/publish
POST   /api/tenant/questions/{question}/answer

// Admin (platform moderation)
GET    /api/admin/reviews
DELETE /api/admin/reviews/{review}
```

## Notifications

| Trigger | Recipient | Channel |
|---|---|---|
| Review submitted (pending) | Tenant admin | database, push |
| Review approved | User | database |
| Merchant replies | Reviewer | email |
| Post-delivery review request | User | email (3 days after delivery) |

## Dependencies

`Core`, `Tenant`, `Product`, `User`, `Order`, `Notification`

## Durable reminder transport and operations — November 2026

The new default-off workflow replaces the reminder's generic email dispatch with transactional inbox availability and a separately guarded local/testing SMS acceptance adapter. SMS requires the independent `purchase_feedback` consent purpose, current explicit phone proof and the original eligible contact snapshot. Email remains unsupported; historical `sent_at` remains transport-unknown and is never replayed or backfilled into test acceptance.

New requests preserve immutable source/recipient/baseline provenance, the minimum three-day delay, a fixed expiry seven days after the original due time and a shared five-attempt budget. Tenant operator list/detail/reasoned retry APIs use `review-reminders.show` and `review-reminders.retry`, return wrong-tenant 404, and expose no recipient or message payload. Product/customer review uniqueness is rechecked across all prior orders/statuses. See [the full transport, schema, privacy and operations contract](../planning/31-review-reminder-operations.md).

---

## Review — Business Feature Brief

### Problem & outcome

Marketplace trust is built on credible reviews — and destroyed by fake ones. Outcome: verified-purchase reviews with ratings, media, tenant moderation, vendor responses, and abuse reporting; aggregates cached per product and per vendor.

### Primary actors & permissions

| Actor | Guard | Capabilities | Data scope |
|-------|-------|--------------|------------|
| User | `auth:user-api` | Write one review per delivered order line; edit window; report abuse | Own purchases |
| Tenant Admin | `auth:tenant-api` | Moderate (approve/reject), respond as store | Own tenant |
| Vendor Admin | `auth:vendor-api` | Public reply to reviews on own products; flag abusive reviews | Own vendor + current tenant |
| Platform Admin | `auth:admin-api` | Cross-tenant abuse patterns | All tenants |

### User stories (MVP)

- As a **buyer**, I want to review only what I actually received, so that ratings mean something.
  - Acceptance: review requires a delivered order line reference; one review per line; verified badge automatic.
- As a **vendor admin**, I want to reply publicly to reviews on my products, so that my side is visible.
  - Acceptance: one reply per review, dual-scoped, edit-audited; cannot delete the buyer review.
- As a **tenant admin**, I want pre- or post-moderation configurable, so that trust/safety matches my market.

### Marketplace scenarios

Vendor aggregate rating = weighted product ratings per tenant workspace; suspended vendor hides product reviews from storefront but preserves data. Review of a multi-vendor order targets the specific line's vendor.

### Notifications & audit / KPIs / risks

Notify vendor on new review; buyer on reply/moderation outcome. Audit: moderation decisions with reason. KPIs: review rate per delivered order, average rating per vendor, moderation SLA. Risks: incentivized-review abuse (disclosure flag), rating-bomb attacks (velocity anomaly detection Phase 2), media storage costs (size/count caps).

### Open decisions

1. Default moderation mode (pre vs post) per tenant?
2. Are anonymous display names allowed (store full identity internally)?

## Tenancy Ownership (Feature 077)

Reviews, responses, questions, and rating summaries are `T`; images, votes, and answers are `P→T`.
