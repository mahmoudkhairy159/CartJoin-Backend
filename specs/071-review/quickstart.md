# Quickstart: Verifying the Review Implementation

## REQ-071-001 — Submission with relaxed verified-purchase

```bash
curl -X POST /api/user/v1/products/42/reviews -H "Authorization: Bearer <user-jwt>" \
  -d '{"rating": 5, "title": "Great", "body": "Loved it"}'
# Expect: 201; is_verified_purchase = false in the response (honest, not fabricated).

curl -X POST /api/user/v1/products/42/reviews -H "Authorization: Bearer <user-jwt>" \
  -d '{"rating": 4}'
# Expect: 422 — a second review for the same product by the same user is rejected.
```

## REQ-071-002 — Tenant-configurable moderation

```bash
curl -X PUT /api/tenant/v1/review-settings -H "Authorization: Bearer <tenant-admin-jwt>" \
  -d '{"review_auto_approve": true}'
curl -X POST /api/user/v1/products/43/reviews -H "Authorization: Bearer <user-jwt>" -d '{"rating": 3}'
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
# Expect: 404, not 403.
```

## Regression check

```bash
php artisan test Modules/Review/tests/Feature/
```
