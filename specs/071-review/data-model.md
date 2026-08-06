# Data Model: Review Module Implementation

> **Revised 2026-08-06** — `is_verified_purchase` is now real (verified
> via `order_items → orders`), and the post-delivery review-request job
> + notification wiring are in scope.

## New Migration

### `tenant_settings` — add `review_auto_approve`

| Column | Type | Notes |
|---|---|---|
| `review_auto_approve` | boolean, default `false` | New. Mirrors `vendor_product_auto_publish`'s naming convention |

`down()` drops the column. No new tables — Review's own 7 existing
migrations already match the doc's schema exactly.

## Entities (existing schema, enum casts + verified-purchase semantics added)

### Review (`reviews` table)

| Field | Type | Notes |
|---|---|---|
| `order_item_id` | bigint unsigned, nullable | Required for submission — validated against a delivered `order_items` row owned by the user in the resolved tenant (REQ-071-001) |
| `status` | tinyInteger → **new int-backed `ReviewStatus` enum cast** | 1=pending (default), 2=approved, 3=rejected, 4=hidden (project convention: tinyInteger, never DB-native enum, 0 never a value) |
| `is_verified_purchase` | tinyint unsigned | Set `true` on successful submission after the delivered-order-line check passes; never fabricated |
| `helpful_count` | integer | Maintained by `ReviewVote` aggregation (REQ-071-007) |
| — | unique | `(tenant_id, product_id, user_id)` — one review per product per user |

### ProductQuestion (`product_questions` table)

| Field | Type | Notes |
|---|---|---|
| `status` | tinyInteger → **new int-backed `ProductQuestionStatus` enum cast** | 1=pending (default), 2=published, 3=hidden |

### ReviewVote (`review_votes` table)

| Field | Type | Notes |
|---|---|---|
| `vote` | tinyInteger → **new int-backed `ReviewVoteType` enum cast** | 1=helpful (default), 2=not_helpful |
| — | unique | `(review_id, user_id)` — one vote per user per review |

### ReviewImage, ReviewResponse, ProductRatingSummary, ProductAnswer — unchanged

No field changes; consumed as-is by the new Service layer.

- `ReviewResponse.replier_{id,type}` (nullableMorphs) — Vendor Admin
  replies morph to `VendorAdmin`; Tenant Admin "respond as store"
  replies morph to `TenantAdmin`.
- `ProductAnswer.responder_{id,type}` (nullableMorphs) — morph to
  `TenantAdmin` / `VendorAdmin` / `Admin`; `is_official` set by which
  guard answered.

## New Backed Enums

- **`ReviewStatus`** (int-backed: 1=pending, 2=approved, 3=rejected, 4=hidden),
  **`ProductQuestionStatus`** (int-backed: 1=pending, 2=published, 3=hidden),
  **`ReviewVoteType`** (int-backed: 1=helpful, 2=not_helpful) — all
  int-backed and 1-indexed (project constitution: 0 is never an enum value),
  persisted as `tinyInteger`, with the standard helper set
  (`getValues`/`getNames`/`toArray`/`isValidValue`/`isValidName`/`label()`).

## New Contracts (no additional schema)

- **`ReviewServiceInterface`**: `submit()` (verified-purchase enforced),
  `update()`, `delete()`, `voteHelpful()`, `respond()`, `askQuestion()`,
  `answerQuestion()`, `uploadImage()`.
- **`ReviewModerationServiceInterface`**: `approve()` (updates summary),
  `reject($reason)`, `publishQuestion()`.

## Observer

### `ReviewObserver`

Hooks `Review`'s `created`/`updated`/`deleted` events: whenever a
review's `status` changes to/from `approved`, recomputes the affected
product's `ProductRatingSummary` (`avg_rating`, `review_count`,
`rating_{1-5}_count`) atomically within a transaction — never left stale
or double-counted (REQ-071-003). Registered in
`ReviewServiceProvider::boot()` (currently not registered — gap fixed).

## Events, Listeners, Jobs, Notifications (new)

- **Listens**: `Modules\Order\App\Events\OrderDelivered` → queues
  `SendReviewRequestJob` (3-day delay; idempotent per order; skips
  already-reviewed `order_item_id`s).
- **Dispatches** (to `Modules/Notification`): `ReviewSubmitted`
  (→ Tenant Admin, db + push), `ReviewModerated` (approve/reject →
  reviewer, db), `ReviewReplied` (→ reviewer, email).
- **Queue**: `SendReviewRequestJob` runs on the `default` queue with a
  3-day delayed release, per the constitution's "long-running /
  scheduled work goes through a queued Job" rule (Principle VII).

## State / Lifecycle

- `Review.status`: `pending` → `approved`/`rejected` (Tenant Admin
  action, or immediate `approved` if `review_auto_approve` is on) →
  `hidden` (later takedown, e.g. abuse). `ProductRatingSummary` is
  recomputed on every to/from-`approved` transition.
- `ProductQuestion.status`: `pending` → `published`/`hidden`.
- `ReviewResponse`: one per review per replier type (Vendor Admin: one
  per review, dual-scoped; Tenant Admin: one "store" reply per review).
