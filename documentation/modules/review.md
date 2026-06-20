# Review Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\Review`
**Guards**: `auth:admin`, `auth:tenant-admin`, `auth:vendor`, `auth:api`, public
**Route files**: `admin-api.php`, `tenant-api.php`, `vendor-api.php`, `api.php`, `public-api.php`
**Priority**: P1 (post-order) — build after Order module is live

## Responsibility

Manages product reviews and star ratings submitted by customers. Supports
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
GET  /api/public/products/{slug}/reviews          (approved only, paginated)
GET  /api/public/products/{slug}/reviews/summary  (avg, distribution)
GET  /api/public/products/{slug}/questions        (published questions + answers)

// Customer (auth required)
POST   /api/products/{productId}/reviews
PUT    /api/products/{productId}/reviews/{review}
DELETE /api/products/{productId}/reviews/{review}
POST   /api/reviews/{review}/helpful
POST   /api/reviews/{review}/images
POST   /api/products/{productId}/questions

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
| Review approved | Customer | database |
| Merchant replies | Reviewer | email |
| Post-delivery review request | Customer | email (3 days after delivery) |

## Dependencies

`Core`, `Tenant`, `Product`, `User`, `Order`, `Notification`
