# Data Model: Review Module Implementation

## New Migration

### `tenant_settings` — add `review_auto_approve`

| Column | Type | Notes |
|---|---|---|
| `review_auto_approve` | boolean, default `false` | New. Mirrors `vendor_product_auto_publish`'s naming convention |

`down()` drops the column.

## Entities (existing schema, enum casts added)

### Review (`reviews` table)

| Field | Type | Notes |
|---|---|---|
| `status` | enum → **new `ReviewStatus` backed enum cast** | pending/approved/rejected/hidden |
| `is_verified_purchase` | boolean | Always `false` in this pass (research.md R2) |
| `helpful_count` | integer | Maintained by `ReviewVote` aggregation (REQ-071-007) |

### ProductQuestion (`product_questions` table)

| Field | Type | Notes |
|---|---|---|
| `status` | enum → **new `ProductQuestionStatus` backed enum cast** | pending/published/hidden |

### ReviewVote (`review_votes` table)

| Field | Type | Notes |
|---|---|---|
| `vote` | enum → **new `ReviewVoteType` backed enum cast** | helpful/not_helpful |

### ReviewImage, ReviewResponse, ProductRatingSummary, ProductAnswer — unchanged

No field changes; consumed as-is by the new Service layer.

## New Backed Enums

- **`ReviewStatus`**, **`ProductQuestionStatus`**, **`ReviewVoteType`** — all with the standard helper set.

## New Contracts (no additional schema)

- **`ReviewServiceInterface`**: `submit()`, `update()`, `delete()`, `voteHelpful()`, `respond()`, `askQuestion()`, `answerQuestion()`, `uploadImage()`.
- **`ReviewModerationServiceInterface`**: `approve()`, `reject()`, `publishQuestion()`.

## Observer

### `ReviewObserver`

Hooks `Review`'s `updated` event: whenever `status` changes to/from
`approved`, recomputes the affected product's `ProductRatingSummary`
(`avg_rating`, `review_count`, `rating_{1-5}_count`) atomically within a
transaction — never left stale or double-counted (REQ-071-003).

## State / Lifecycle

`Review.status`: `pending` → `approved`/`rejected` (Tenant Admin action, or
immediate `approved` if `review_auto_approve` is on) → `hidden` (later
takedown, e.g. abuse). `ProductQuestion.status`: `pending` → `published`/
`hidden`.
