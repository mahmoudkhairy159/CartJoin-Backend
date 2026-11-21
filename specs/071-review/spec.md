# Review Module — Implementation

> **Status**: Draft (revised 2026-08-06)
> **Spec Type**: IMPLEMENT
> **Phase**: Discovery, Growth, Storefront (Tier 10, per `specs/SPEC-KIT-BACKLOG.md`)
> **Feature ID**: 071
> **Module**: `Modules/Review/`

## Overview

Review manages product reviews and star ratings — verified-purchase
badges, photo uploads, helpful votes, merchant/vendor replies, Q&A,
moderation, and the post-delivery review-request email — maintaining a
real-time `product_rating_summaries` table for fast storefront display.

## Problem / Current State

`Modules/Review/` has real `Review`/`ReviewImage`/`ReviewVote`/
`ReviewResponse`/`ProductRatingSummary`/`ProductQuestion`/`ProductAnswer`
models with all 7 migrations matching the doc's schema exactly, plus
`ReviewFilter`/`ProductQuestionFilter` — but zero Contracts/Services/
Repositories/ACL. The only wired controller (User guard) is a default
Laravel resource-view stub; `vendor-api.php`, `tenant-api.php`, and
`admin-api.php` are empty. The `ReviewObserver` exists but is not bound
and performs no work.

### Correction to the prior draft of this spec (2026-08-06)

The previous draft (2026-07-11) asserted that *"`Order` (050) is
specced, not implemented — zero real delivered-order-line data exists"*
and on that basis relaxed verified-purchase enforcement to an always-
`false` `is_verified_purchase`, deferring the post-delivery review-
request email. **That assertion is factually wrong** and has been
retracted. The `Order` module is fully implemented:

- `Modules/Order/App/Models/OrderItem.php` — real model carrying
  `product_id`, `tenant_id`, `order_id` (`order_items.product_id →
  products.vendor_id` join is even documented in that model's docblock).
- `Modules/Order/App/Enums/OrderStatus.php` — real enum with
  `DELIVERED = 'delivered'`.
- `Modules/Order/App/Events/OrderDelivered.php` — real event, dispatched
  on the delivered transition.
- Full `Controller → ServiceInterface → Service → Repository → Model`
  stack across Admin/Tenant/Vendor/User surfaces, plus factories.

The doc's verified-purchase rule (*"`order_item_id IS NOT NULL` AND
order status = delivered"*) and its MVP acceptance criterion (*"review
requires a delivered order line reference"*) are therefore **fully
implementable today**, with no deferral required. This revision restores
verified-purchase as a first-class, enforced requirement (REQ-071-001)
and adds the post-delivery review-request email (new US8) that the
prior draft had wrongly deferred.

**Confirmed real schema gap (unchanged from prior draft).** The doc
claims an *"`auto_approve` setting in `tenant_settings` bypasses
moderation queue"* — but no such column exists in `Tenant`'s
`tenant_settings` migration (confirmed by reading it). This spec adds a
new column, `review_auto_approve`, mirroring the naming of the
already-real `vendor_product_auto_publish` column.

## Outcome

`Modules/Review` gains a full `Controller → Service → Repository →
Contract` stack (`ReviewServiceInterface`, `ReviewModerationServiceInterface`)
across Admin/Tenant/Vendor/User/public surfaces; enforced verified-
purchase via `order_items → orders` status lookup; atomic
`ProductRatingSummary` maintenance via a bound `ReviewObserver` on every
status change; one-review-per-`(tenant, product, user)` uniqueness;
tenant-configurable moderation; vendor dual-scoped reply capability;
Q&A; helpful-voting; photo upload (max 5, via the existing
`UploadFileTrait`); and the post-delivery review-request email — all
aligned to `documentation/modules/review.md`.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Guest | public | Browse approved reviews/Q&A and rating summaries | None (read-only) |
| Customer | `user-api` | Write/edit/delete own review (requires a delivered `order_item_id`), vote, ask questions, upload photos | Own reviews/questions/votes |
| Tenant Admin | `tenant-api` | Moderate (approve/reject), respond as store, configure `review_auto_approve`, publish questions, answer questions | Own tenant |
| Vendor Admin | `vendor-api` | Public reply to reviews on own products, answer questions on own products, flag abuse | Own vendor + active (approved) tenant workspace |
| Platform Admin | `admin-api` | Cross-tenant abuse pattern oversight, platform takedown | All tenants |

## User Stories

- As a **Customer**, I want to review only what I actually received, so that ratings mean something.
- As a **Customer**, I want a verified-purchase badge on my review, so that other buyers trust it.
- As a **Vendor Admin**, I want to publicly reply to a review on my own product, so that my side of the story is visible.
- As a **Tenant Admin**, I want to configure whether reviews auto-publish or require moderation, so that trust/safety matches my market.
- As a **Customer**, I want to ask a question about a product and see it answered, so that I can make an informed purchase decision.
- As a **Customer**, I want to be reminded to review my delivered order after a few days, so that I don't forget to share feedback.

## Functional Requirements

### Review Submission (Verified-Purchase Enforced)

**REQ-071-001**: `ReviewServiceInterface::submit(array $data, User $user, int $tenantId): Review`
creates a `pending` (or `approved`, per `review_auto_approve`) review,
enforcing the `(tenant_id, product_id, user_id)` uniqueness constraint
AND verified-purchase:

- The request must supply `order_item_id`, `rating` (1–5), and optional
  `title`/`body`.
- The service verifies the line belongs to the authenticated user, the
  resolved tenant, and the target product, by joining `order_items →
  orders` and requiring `orders.status = delivered` (per
  `Modules\Order\App\Enums\OrderStatus::DELIVERED`). A line that is not
  delivered, or belongs to another user/tenant, or is for a different
  product, is rejected with 422.
- `is_verified_purchase` is set to `true` on success — it is never
  fabricated, because the lookup is real.
- A review submitted for a product the user purchased via a different
  `order_item_id` is still one review per `(tenant, product, user)` —
  the uniqueness constraint enforces it.

- Acceptance:
  - A second review attempt for the same product by the same user is rejected.
  - A review attempt with no `order_item_id` is rejected with a specific error.
  - A review attempt whose `order_item_id` belongs to an order that is not `delivered` is rejected.
  - A review attempt whose `order_item_id` belongs to a different user or tenant is rejected (and surfaces as such, not as a 404 — the user owns the attempt and is told why it failed validation).
  - A successful review has `is_verified_purchase = true` with the verified badge.

### Tenant-Configurable Moderation

**REQ-071-002**: A new `tenant_settings.review_auto_approve` boolean
column (default `false` — pre-moderation is the safer default)
determines whether a submitted review starts `pending` (requires Tenant
Admin approval) or `approved` immediately.
- Acceptance: A tenant with `review_auto_approve = false` never has a
  review visible on the storefront until a Tenant Admin approves it; one
  with it `true` publishes immediately.

### Atomic Rating Summary Maintenance

**REQ-071-003**: A bound `ReviewObserver` updates
`ProductRatingSummary` (`avg_rating`, `review_count`,
`rating_{1-5}_count`) atomically within a DB transaction whenever a
`Review`'s `status` changes to/from `approved` — never left stale or
double-counted.
- Acceptance: Approving a review immediately reflects in the product's
  rating summary; rejecting a previously-approved review correctly
  decrements the summary, never leaving it out of sync. The summary is
  always exactly recomputable from the product's own `approved` reviews.

### Vendor Dual-Scoped Reply

**REQ-071-004**: A Vendor Admin can create exactly one `ReviewResponse`
per review on their own product, scoped by `vendor_id` (derived via the
established join pattern: `reviews.product_id → products.vendor_id`) +
resolved, `tenant_vendors`-approved `tenant_id`; a Vendor Admin can
never delete the underlying buyer review. The reply is morph-attributed
(`replier_type` = `VendorAdmin`).
- Acceptance: A Vendor Admin's reply attempt on another vendor's
  product review returns **404, not 403**; attempting a second reply on
  the same review is rejected (422).

### Q&A

**REQ-071-005**: A Customer can ask a `ProductQuestion` (`pending` by
default); a Tenant Admin can publish it; a Tenant Admin, Vendor Admin
(on own products), or Platform Admin can answer it (`is_official` flag
set based on which guard answered; answers are morph-attributed via
`responder_type`).
- Acceptance: An unpublished question never appears on the public
  product page; an answer is always attributable to its responder.

### Photo Upload

**REQ-071-006**: A review can include up to 5 images (`ReviewImage`, via
the existing `UploadFileTrait`); a 6th upload attempt is rejected.
- Acceptance: Uploading a 6th image to the same review is rejected with
  a specific reason, not silently truncated or accepted.

Photo uploads and review responses include a nullable `url` for image display.
Storage keys receive a temporary URL and existing absolute image URLs pass through.
The response also includes the stored `path` for compatibility.

### Helpful Voting

**REQ-071-007**: A Customer can vote `helpful`/`not_helpful` on a review
exactly once (`(review_id, user_id)` uniqueness, per schema);
`Review.helpful_count` reflects the current `helpful` vote count (a
re-vote upserts the row and adjusts the count, not duplicates).
- Acceptance: A second vote attempt by the same user on the same review
  updates their existing vote rather than creating a duplicate, and
  `helpful_count` stays reconcilable with `review_votes`.

### Post-Delivery Review Request (Notifications)

**REQ-071-008**: When an order transitions to `delivered` (the
`OrderDelivered` event, already dispatched by the Order module), a
queued job schedules a review-request notification to the buyer a
minimum of 3 days later (per the doc's Business Rules), reminding them
to review the delivered lines. The job is idempotent per order and
skips lines already reviewed (by `order_item_id`). The notification is
sent over the channels the doc specifies (email; the
`Modules/Notification` module is real).
- Acceptance: A delivered order queues exactly one review-request job;
  re-dispatching `OrderDelivered` for the same order does not create a
  duplicate notification; a line the user has already reviewed is not
  re-requested.

### Moderation & Reply Notifications

**REQ-071-009**: Per the doc's Notifications table, the module emits
database/push/email notifications for the documented triggers: review
submitted (→ Tenant Admin, database + push), review approved/rejected
(→ reviewer, database), merchant/vendor reply (→ reviewer, email).
Notifications go through the existing `Modules/Notification` machinery,
not bespoke dispatch.
- Acceptance: A pending review submission produces a Tenant-Admin
  notification; an approval produces a reviewer notification; a vendor
  reply produces a reviewer email.

## Compliance Gaps

| Gap | Source | Severity |
|---|---|---|
| Doc's claimed `tenant_settings.auto_approve` column doesn't exist anywhere | Missing schema | High — resolved via new migration |
| `vendor-api.php`/`tenant-api.php`/`admin-api.php` are empty and the User controller is a stub despite all four surfaces being in scope | Scope gap | High |
| No `ReviewStatus`/`ProductQuestionStatus`/`ReviewVoteType` backed enums exist despite the migrations defining exact enum value sets | Constitution Principle III | Medium |
| `ReviewObserver` exists but is not registered in `ReviewServiceProvider::boot()` and performs no `ProductRatingSummary` maintenance | Correctness gap | High |
| Verified-purchase enforcement, the post-delivery review-request email, and moderation/reply notifications were not built | Feature gap vs. doc | High |

## Success Criteria

- No user can submit more than one review for the same product.
- No review can be submitted without a real, delivered `order_item_id`
  owned by the submitting user in the resolved tenant.
- A product's rating summary is always exactly reconcilable from its own
  approved reviews.
- A Vendor Admin's reply capability never crosses vendor or tenant
  boundaries (404, not 403).
- `is_verified_purchase` is never fabricated — it is `true` only when a
  delivered order line backs the review, which is always the case for a
  successfully submitted review.
- A delivered order prompts exactly one review-request reminder after
  the documented delay, with no duplicates.

## Tenant Isolation Rules

- `reviews`/`review_responses`/`product_rating_summaries`/
  `product_questions` are tenant-scoped via `tenant_id`, always resolved
  from context, never the request body.
- The verified-purchase lookup is scoped by both `user_id` (the
  authenticated customer) and `tenant_id` (resolved context) — an
  `order_item_id` from another user or tenant never validates.
- Vendor-guard replies are dual-scoped (`vendor_id` derived via the
  `reviews.product_id → products.vendor_id` join + resolved `tenant_id`
  + `tenant_vendors.approved`), mirroring the pattern established in
  `OrderReturn` (`ReturnRequestRepository::whereOwnedByVendor`) and
  `Commission`.
- Cross-tenant resource access returns **404, not 403**.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| `Review` | A user's rating/review of a product, tied to a delivered `order_item_id` | Yes |
| `ReviewImage` | A photo attached to a review | Yes (via parent) |
| `ReviewVote` | A helpful/not-helpful vote on a review | Yes (via parent) |
| `ReviewResponse` | A tenant/vendor reply to a review (morph `replier`) | Yes |
| `ProductRatingSummary` | A product's aggregated rating stats | Yes |
| `ProductQuestion` | A customer's product question | Yes |
| `ProductAnswer` | An answer to a product question (morph `responder`) | Yes (via parent) |

## Reference Modules

- `Order` (`050-order`) — provides `OrderItem`, `OrderStatus::DELIVERED`,
  and the `OrderDelivered` event that REQ-071-001 and REQ-071-008 build
  on. (The prior draft wrongly listed `Order` as unbuilt; corrected
  here.)
- `OrderReturn` (`053-order-return`) / `Commission` (`057-commission`) —
  the Vendor dual-scoping-via-join pattern (`reviews.product_id →
  products.vendor_id`, no denormalized `vendor_id` column) that
  REQ-071-004 reuses, established in
  `ReturnRequestRepository::whereOwnedByVendor`.
- `Dashboard` (`063-dashboard`) — the "add the missing per-tenant config
  column, don't invent a workaround" precedent that this spec's
  `review_auto_approve` migration follows.
- `Notification` — the real notification machinery REQ-071-009 dispatches
  through.

## Documentation Sources

- `documentation/modules/review.md`
- `.specify/memory/constitution.md`
- `Modules/Tenant/Database/migrations/2026_06_20_010000_create_tenant_settings_table.php` (confirms the missing `auto_approve` column)
- `Modules/Order/App/Models/OrderItem.php`, `Modules/Order/App/Enums/OrderStatus.php`, `Modules/Order/App/Events/OrderDelivered.php` (the real verified-purchase + post-delivery plumbing)
- `Modules/OrderReturn/App/Repositories/ReturnRequestRepository.php` (the vendor dual-scoping-via-join reference)

## Edge Cases

- A review submitted for a product that's since been unpublished/deleted
  — moderation and rating-summary logic still function against the
  review's own stored `product_id` snapshot; the storefront simply won't
  display it since the product itself is unavailable.
- A vendor suspended after replying to reviews — per the doc's own
  "Marketplace scenarios" note, a suspended vendor's product reviews are
  hidden from the storefront but the underlying data (including the
  vendor's own replies) is preserved, not deleted.
- An `order_item_id` reused across reviews — impossible by construction:
  the `(tenant_id, product_id, user_id)` unique constraint prevents a
  second review for the same product regardless of which line is cited.
- `OrderDelivered` re-dispatched (e.g. idempotent retry) — the
  review-request job must be idempotent per order so no duplicate email
  is sent.
- A delivered order whose product was already reviewed — the reminder
  skips already-reviewed lines (by `order_item_id`).

## Assumptions

- Default moderation mode is pre-moderation (`review_auto_approve`
  default `false`), the safer option and the one matching the
  migration's own `status` default of `pending`.
- The verified-purchase query reads `order_items` joined to `orders` on
  `order_id` with `orders.status = 'delivered'`; `order_items` carries
  `tenant_id` and `product_id`, so the lookup is single-join + tenant
  + user scoped.
- The post-delivery review-request delay is 3 days (per the doc's
  Business Rules), implemented as a queued job with delayed release /
  a scheduled dispatch, not a synchronous request-time send.
- Anonymous display names are not built in this MVP — the doc's own
  open decision resolves toward showing the reviewer's real display
  name; full internal identity is already retained via the `user_id` FK
  regardless of what's shown publicly.

## Dependencies

- **Requires (all already real)**: `Product` (target of reviews),
  `Vendor` (supplies `tenant_vendors` for dual-scoping), `Tenant` (gains
  the new `review_auto_approve` column), `User` (reviewer), `Order`
  (`OrderItem` + `OrderStatus::DELIVERED` + `OrderDelivered` event for
  verification and the post-delivery reminder), `Notification` (the
  documented notification channels).
- **Enables**: `Storefront` (073) consumes Review's public read APIs and
  rating summary in its PDP aggregation.

## Out of Scope

- Anonymous display names — doc's own open decision resolved toward not
  building it in this MVP.
- Rating-bomb velocity anomaly detection — explicitly Phase 2 per the
  doc's own Risks section.
- Incentivized-review disclosure flag (mentioned in the doc's Risks) —
  not part of the documented MVP data model; deferred.
- Vendor aggregate (weighted) rating beyond per-product summaries — the
  doc describes it as a marketplace scenario but no schema/table is
  specified for it; deferred.

## Clarifications

### Session 2026-07-11 (superseded)

- The prior session's question about whether to block all review
  submission until `Order` exists was premised on `Order` being
  unbuilt. That premise is false (see "Correction to the prior draft").
  The relaxed `is_verified_purchase = false` resolution is **retracted**;
  verified-purchase is enforced per REQ-071-001.

### Session 2026-08-06

- Q: The doc requires verified-purchase, and `Order` is real — should
  the spec enforce it now? → A: Yes. Enforce it via
  `order_items → orders` (`status = delivered`) scoped by user +
  tenant + product, and set `is_verified_purchase = true` honestly.
- Q: Should the post-delivery review-request email be built now that
  `OrderDelivered` is real? → A: Yes, as a queued, idempotent,
  delayed (3-day) job listening on `OrderDelivered`, per the doc's
  Business Rules and Notifications table.
- Q: Default moderation mode (the doc's open decision #1)? → A:
  Pre-moderation (`review_auto_approve` default `false`) — safer and
  consistent with the `reviews.status` default of `pending`.
- Q: Anonymous display names (the doc's open decision #2)? → A: Not in
  this MVP; show the reviewer's real display name; internal identity is
  retained via the `user_id` FK regardless.
