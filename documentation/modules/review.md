# Review Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\Review`
**Guards**: `auth:admin-api`, `auth:tenant-api`, `auth:vendor-api`, `auth:user-api`, public
**Route files**: `admin-api.php`, `tenant-api.php`, `vendor-api.php`, `user-api.php`
**Priority**: P1 (post-order) — build after Order module is live

## Responsibility

Manages product reviews and star ratings submitted by Users. Supports
verified-purchase badges, photo uploads, helpful votes, merchant replies,
Q&A, and review moderation. Maintains a real-time `product_rating_summaries`
table for fast storefront display.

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
| `status` | enum(pending, approved, rejected, hidden) | default `pending` |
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
| `vote` | enum(helpful, not_helpful) | default `helpful` |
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
| `status` | enum(pending, published, hidden) | default `pending` |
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
- `auto_approve` setting in tenant_settings bypasses moderation queue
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
