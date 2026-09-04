# Reviews — Support (oversight + platform hide)

Cross-tenant product-review moderation: list, detail, and one write — **hide**, wired to a
`reviews.reject` permission, with no body and no delete. Verified against source 2026-09-04.

## Backend contract (verified against source)

`Modules/Review/routes/admin-api.php` — three routes; permissions in the controller constructor:

| Verb | Path | Permission | Purpose |
|---|---|---|---|
| GET    | `/api/admin/v1/reviews`          | `reviews.show`   | Cross-tenant list |
| GET    | `/api/admin/v1/reviews/{review}` | `reviews.show`   | Detail with images + responses |
| DELETE | `/api/admin/v1/reviews/{review}` | `reviews.reject` | **Hide** (soft takedown) |

ACL (`config/acl.php`): exactly `reviews.show` and `reviews.reject`. `per_page` read (default
15); fixed `latest()` order; unknown id → **404** (`findGlobal` + `abort`) on both show and
destroy.

## Response shape

The admin surface reuses the **User-namespace** `ReviewResource`: `id`, `product_id`, `user_id`,
`rating` (int 1–5), `title`, `body`, `status` (int) + `status_label` (localized), 
`is_verified_purchase` (bool), `helpful_count` (int), `created_at`, `updated_at`; show adds
`images[]` and `responses[]` (whenLoaded). Standard `data` + `pagination` envelope. No money.

`ReviewStatus` (int): 1 pending, 2 approved, 3 rejected, 4 **hidden** — note hide sets `4`, a
distinct value from `rejected (3)`, so the UI can show "hidden by platform" vs "rejected by
tenant".

Filters (`ReviewFilter`, camelCase): `search`, `status`, `tenantId`, `productId`, `userId`,
`rating`, `isVerifiedPurchase`, `dateRange`.

## The write: hide, not delete

`DELETE /reviews/{review}` calls the moderation service's `hide()` → status `HIDDEN`, and
returns **200 with the updated resource — not 204**. Consequences:

- Confirm dialog states "This hides the review from the storefront" — it is reversible in
  principle (status change) but **no admin un-hide endpoint exists**; reversal is tenant-side.
  Say so in the dialog.
- No FormRequest, no body, no reason field — the audit trail is the permission gate itself.
- The row should stay visible in the list (status `hidden`) — do not remove it client-side.

## Constraints

1. Approval/rejection workflow is **tenant-owned**; the platform only has the visibility veto.
   No approve button here.
2. `status`/`status_label` follow the usual rule: chip colour from the int, text from the label.
3. `body`/`title` are user input — render as plain text, never `innerHTML`.
4. `documentation/modules/review.md` drifts: it omits the `show` route and the `/v1` prefix; the
   code above is authoritative.
