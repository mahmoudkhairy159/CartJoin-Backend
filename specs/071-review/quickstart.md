# Quickstart: Verifying the Review Implementation

> **Revised 2026-08-06** — scenarios reflect enforced
> verified-purchase against the real `order_items`/`orders` data.

## REQ-071-001 — Submission with verified-purchase enforced

```bash
# Valid: a delivered order line owned by this user for product 42.
curl -X POST /api/user/v1/products/42/reviews -H "Authorization: Bearer <user-jwt>" \
  -d '{"order_item_id": 9001, "rating": 5, "title": "Great", "body": "Loved it"}'
# Expect: 201; is_verified_purchase = true (real, validated against order_items → orders.delivered).

# Reject: missing order_item_id.
curl -X POST /api/user/v1/products/42/reviews -H "Authorization: Bearer <user-jwt>" \
  -d '{"rating": 4}'
# Expect: 422 — verified purchase (delivered order line) required.

# Reject: order_item_id belongs to a non-delivered (e.g. shipped) order.
curl -X POST /api/user/v1/products/42/reviews -H "Authorization: Bearer <user-jwt>" \
  -d '{"order_item_id": 9002, "rating": 4}'
# Expect: 422 — order not yet delivered.

# Reject: second review for the same product by the same user (unique constraint).
curl -X POST /api/user/v1/products/42/reviews -H "Authorization: Bearer <user-jwt>" \
  -d '{"order_item_id": 9001, "rating": 4}'
# Expect: 422 — one review per product per user.
```

## REQ-071-002 — Tenant-configurable moderation

```bash
curl -X PUT /api/tenant/v1/review-settings -H "Authorization: Bearer <tenant-admin-jwt>" \
  -d '{"review_auto_approve": true}'
# Then submit a fresh review for a delivered line of product 43:
curl -X POST /api/user/v1/products/43/reviews -H "Authorization: Bearer <user-jwt>" \
  -d '{"order_item_id": 9050, "rating": 3}'
curl /api/user/v1/products/43/reviews
# Expect: the new review appears immediately (no moderation wait).
```

## REQ-071-003 — Atomic rating summary

```bash
curl -X PUT /api/tenant/v1/reviews/{id}/approve -H "Authorization: Bearer <tenant-admin-jwt>"
curl /api/user/v1/products/42/reviews/summary
# Expect: review_count and rating_{n}_count immediately reflect the approval.
```

## REQ-071-004 — Vendor dual-scoped reply

```bash
curl -X POST /api/vendor/v1/reviews/{another-vendors-review-id}/respond \
  -H "Authorization: Bearer <vendor-jwt>" -H "X-Tenant-Id: 1" -d '{"body": "..."}'
# Expect: 404, not 403 (no existence enumeration across vendor boundaries).

# A second reply on the same review by the same vendor:
curl -X POST /api/vendor/v1/reviews/{own-review-id}/respond \
  -H "Authorization: Bearer <vendor-jwt>" -d '{"body": "again"}'
# Expect: 422 — one vendor reply per review.
```

## REQ-071-008 — Post-delivery review-request email

```bash
# An order transitioning to delivered fires OrderDelivered → a 3-day-delayed
# SendReviewRequestJob. Fast-forward the queue (tests) or wait 3 days (real):
php artisan queue:work --queue=default
# Expect: exactly one reminder email per delivered order, no duplicates on
# event re-dispatch, and lines already reviewed are skipped.
```

## Regression check

```bash
php artisan test Modules/Review/tests/Feature/
```
