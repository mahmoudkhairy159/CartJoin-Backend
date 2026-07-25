# Review Module — Implementation

> **Status**: Draft
> **Spec Type**: IMPLEMENT
> **Phase**: Discovery, Growth, Storefront (Tier 10, per `specs/SPEC-KIT-BACKLOG.md`)
> **Feature ID**: 071
> **Module**: `Modules/Review/`

## Overview

Review manages product reviews and star ratings — verified-purchase
badges, photo uploads, helpful votes, merchant replies, Q&A, and
moderation — maintaining a real-time `product_rating_summaries` table for
fast storefront display.

## Problem / Current State

`Modules/Review/` has real `Review`/`ReviewImage`/`ReviewVote`/
`ReviewResponse`/`ProductRatingSummary`/`ProductQuestion`/`ProductAnswer`
models with all 7 migrations matching the doc's schema exactly, plus
filters — but zero Contracts/Services/Repositories/ACL. The only wired
controller (User guard) is a default Laravel resource-view stub.
`vendor-api.php` is empty despite the doc's own Actors table listing Vendor
Admin as a real MVP capability (reply to reviews on own products, flag
abuse) — a genuine gap to build, not a correctly-scoped exclusion.

**Confirmed real schema gap.** The doc claims "`auto_approve` setting in
`tenant_settings` bypasses moderation queue" — but no such column exists
anywhere in `Tenant`'s `tenant_settings` migration (confirmed via search).
This spec adds a new migration column, `review_auto_approve`, mirroring the
naming convention of the already-real `vendor_product_auto_publish` column.

**Critical dependency-reality conflict, resolved via clarification.** The
doc's own MVP acceptance criterion states: "review requires a delivered
order line reference" — verified purchase is framed as mandatory, not
optional. But `Order` (050) is specced, not implemented, in this rollout —
zero real delivered-order-line data exists anywhere. Building this
requirement literally would make the entire module inert (no review could
ever be submitted) despite every other part of it (moderation, Q&A, vendor
replies, rating summaries, photo uploads) being fully real and buildable
without `Order`. This spec relaxes the requirement: reviews can be
submitted now with `is_verified_purchase` always `false` (honestly, never
fabricated) — real order-line verification activates automatically once
`Order` exists, requiring no change to this spec's own submission flow.

## Outcome

`Modules/Review` gains a full Controller→Service→Repository→Contract
stack (`ReviewServiceInterface`, `ReviewModerationServiceInterface`) across
Admin/Tenant/Vendor/User/public surfaces; atomic `ProductRatingSummary`
maintenance via an Observer on every status change; one-review-per-
`(tenant, product, user)` uniqueness; vendor dual-scoped reply capability;
Q&A; helpful-voting; and photo upload (max 5, via the existing
`UploadFileTrait`) — with verified-purchase honestly reporting `false`
until `Order` is real.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Guest/Customer | public / `user-api` | Browse approved reviews/Q&A publicly; write/edit own review, vote, ask questions (auth required) | Own reviews/questions |
| Tenant Admin | `tenant-api` | Moderate (approve/reject), respond as store, configure `review_auto_approve` | Own tenant |
| Vendor Admin | `vendor-api` | Public reply to reviews on own products, flag abusive reviews | Own vendor + active (approved) tenant workspace |
| Platform Admin | `admin-api` | Cross-tenant abuse pattern oversight | All tenants |

## User Stories

- As a **Customer**, I want to leave a rating and review for a product, so that I can share my experience even before purchase-verification is fully wired up.
- As a **Vendor Admin**, I want to publicly reply to a review on my own product, so that my side of the story is visible.
- As a **Tenant Admin**, I want to configure whether reviews auto-publish or require moderation, so that trust/safety matches my market.
- As a **Customer**, I want to ask a question about a product and see it answered, so that I can make an informed purchase decision.

## Functional Requirements

### Review Submission (Verified-Purchase Relaxed)

**REQ-071-001**: `ReviewServiceInterface::submit(array $data, int $userId, int $tenantId): Review` creates a `pending` (or `approved`, per `review_auto_approve`) review, enforcing the `(tenant_id, product_id, user_id)` uniqueness constraint; `is_verified_purchase` is set to `true` only if a real, delivered `order_item_id` is provided and validated — since `Order` isn't real yet, this is always `false` in this MVP, never fabricated.
- Acceptance: A second review attempt for the same product by the same user is rejected; every review's `is_verified_purchase` is honestly `false` today, becoming enforceable automatically once `Order` provides real delivered-line data.

### Tenant-Configurable Moderation

**REQ-071-002**: A new `tenant_settings.review_auto_approve` boolean column (default `false` — pre-moderation is the safer default) determines whether a submitted review starts `pending` (requires Tenant Admin approval) or `approved` immediately.
- Acceptance: A tenant with `review_auto_approve = false` never has a review visible on the storefront until a Tenant Admin approves it; one with it `true` publishes immediately.

### Atomic Rating Summary Maintenance

**REQ-071-003**: A `ReviewObserver` updates `ProductRatingSummary` (`avg_rating`, `review_count`, `rating_{1-5}_count`) atomically whenever a `Review`'s `status` changes to/from `approved` — never left stale or double-counted.
- Acceptance: Approving a review immediately reflects in the product's rating summary; rejecting a previously-approved review correctly decrements the summary, never leaving it out of sync.

### Vendor Dual-Scoped Reply

**REQ-071-004**: A Vendor Admin can create exactly one `ReviewResponse` per review on their own product, scoped by `vendor_id` (derived via the established join pattern: `reviews.product_id → products.vendor_id`) + resolved, `tenant_vendors`-approved `tenant_id`; a Vendor Admin can never delete the underlying buyer review.
- Acceptance: A Vendor Admin's reply attempt on another vendor's product review returns 404, not 403; attempting a second reply on the same review is rejected.

### Q&A

**REQ-071-005**: A Customer can ask a `ProductQuestion` (`pending` by default); a Tenant Admin can publish it; a Tenant Admin, Vendor Admin (on own products), or Platform Admin can answer it (`is_official` flag set based on which guard answered).
- Acceptance: An unpublished question never appears on the public product page; an answer is always attributable to its responder.

### Photo Upload

**REQ-071-006**: A review can include up to 5 images (`ReviewImage`, via the existing `UploadFileTrait`); a 6th upload attempt is rejected.
- Acceptance: Uploading a 6th image to the same review is rejected with a specific reason, not silently truncated or accepted.

### Helpful Voting

**REQ-071-007**: A Customer can vote `helpful`/`not_helpful` on a review exactly once (`(review_id, user_id)` uniqueness, per schema); `Review.helpful_count` reflects the current `helpful` vote count.
- Acceptance: A second vote attempt by the same user on the same review updates their existing vote rather than creating a duplicate.

## Compliance Gaps

| Gap | Source | Severity |
|---|---|---|
| Doc's claimed `tenant_settings.auto_approve` column doesn't exist anywhere | Missing schema | High — resolved via new migration |
| `vendor-api.php` is empty despite the doc's own Actors table describing real Vendor Admin MVP capability | Scope gap | Medium |
| Doc's own MVP acceptance criterion ("review requires a delivered order line") is impossible to satisfy given `Order` isn't real | Dependency-reality gap | Resolved via Clarification — relaxed to honest `false` verified-purchase |
| No `ReviewStatus`/`ProductQuestionStatus`/`ReviewVoteType` backed enums exist despite the migrations defining exact enum value sets | Constitution Principle III | Medium |

## Success Criteria

- No user can submit more than one review for the same product.
- A product's rating summary is always exactly reconcilable from its own approved reviews.
- A Vendor Admin's reply capability never crosses vendor or tenant boundaries.
- `is_verified_purchase` is never fabricated — always an honest reflection of available order data (currently always `false`).

## Tenant Isolation Rules

- `reviews`/`review_responses`/`product_rating_summaries`/`product_questions`
  are tenant-scoped via `tenant_id`, always resolved from context, never
  the request body.
- Vendor-guard replies are dual-scoped (`vendor_id` derived via join +
  resolved `tenant_id` + `tenant_vendors.approved`), mirroring the pattern
  established throughout this rollout.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| `Review` | A user's rating/review of a product | Yes |
| `ReviewImage` | A photo attached to a review | Yes (via parent) |
| `ReviewVote` | A helpful/not-helpful vote on a review | Yes (via parent) |
| `ReviewResponse` | A tenant/vendor reply to a review | Yes |
| `ProductRatingSummary` | A product's aggregated rating stats | Yes |
| `ProductQuestion` | A customer's product question | Yes |
| `ProductAnswer` | An answer to a product question | Yes (via parent) |

## Reference Modules

- `OrderReturn` (`053-order-return`) / `Commission` (`057-commission`) — the Vendor dual-scoping-via-join pattern (no denormalized `vendor_id` column) this spec's REQ-071-004 reuses.
- `Dashboard` (`063-dashboard`) / `MarketplaceOperations` (`068-marketplace-operations`) — the "add the missing per-tenant config column, don't invent a workaround" precedent this spec's `review_auto_approve` migration follows.

## Documentation Sources

- `documentation/modules/review.md`
- `.specify/memory/constitution.md`
- `Modules/Tenant/Database/migrations/2026_06_20_010000_create_tenant_settings_table.php` (confirms the missing `auto_approve` column)

## Edge Cases

- A review submitted for a product that's since been unpublished/deleted —
  moderation and rating-summary logic still function against the review's
  own stored `product_id` snapshot; the storefront simply won't display it
  since the product itself is unavailable.
- A vendor suspended after replying to reviews — per the doc's own
  "Marketplace scenarios" note, a suspended vendor's product reviews are
  hidden from the storefront but the underlying data (including the
  vendor's own replies) is preserved, not deleted.

## Assumptions

- Per Clarifications, `is_verified_purchase` is always `false` in this MVP
  — this is a temporary, honest state, not a permanent design decision; no
  code changes to this spec's submission flow are needed once `Order`
  becomes real and a validation call site is added.
- Default moderation mode is pre-moderation (`review_auto_approve` default
  `false`), the safer option and the one matching the migration's own
  `status` default of `pending`.
- Anonymous display names are not built in this MVP — the doc's own open
  decision resolves toward showing the reviewer's real display name; full
  internal identity is already retained via the `user_id` FK regardless of
  what's shown publicly.
- The post-delivery review-request email (3 days after delivery, per the
  doc's own Notifications table) is deferred entirely — it depends on a
  real `Order`/delivery event that doesn't exist yet.

## Dependencies

- **Requires**: `Product` (already real), `Vendor` (already real, supplies `tenant_vendors` for dual-scoping), `Tenant` (already real — gains the new `review_auto_approve` column).
- **Enables**: Once `Order` (050) is implemented, verified-purchase enforcement and the post-delivery review-request email can be added without restructuring this spec's own submission/moderation flow.

## Out of Scope

- Real verified-purchase enforcement — deferred until `Order` is implemented, per Clarifications.
- The post-delivery review-request email — depends on a real delivery event that doesn't exist yet.
- Anonymous display names — doc's own open decision resolved toward not building it in this MVP.
- Rating-bomb velocity anomaly detection — explicitly Phase 2 per the doc's own Risks section.

## Clarifications

### Session 2026-07-11

- Q: The doc's own MVP acceptance criterion states a review requires a delivered order line reference, but `Order` isn't implemented in this rollout — should this spec (A) block all review submission until `Order` exists, making the module entirely inert for now, or (B) allow unverified review submission today, with verified-purchase enforcement activating automatically once `Order` is real? → A: (B) Allow unverified submission now; blocking the entire module on an unbuilt dependency would waste the substantial, genuinely-independent moderation/Q&A/vendor-reply/rating-summary machinery this spec builds — an honest `is_verified_purchase = false` today is a truthful interim state, not a fabrication, and matches this rollout's consistent "build what's real, defer what isn't, never fake data" philosophy applied throughout Tiers 9–10.
