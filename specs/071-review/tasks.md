# Tasks: Review Module — Implementation

**Input**: Design documents from `/specs/071-review/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — net-new business logic; Constitution Principle VII requires coverage from day one.

**Organization**: US1 = Review Submission (verified-purchase enforced), US2 = Tenant-Configurable Moderation, US3 = Atomic Rating Summary, US4 = Vendor Dual-Scoped Reply, US5 = Q&A, US6 = Photo Upload, US7 = Helpful Voting, US8 = Post-Delivery Review Request & Notifications.

**Revision (2026-08-06)**: US1 is corrected to enforce verified-purchase against the real `order_items → orders` (`status = delivered`) data (the prior draft's "always-false" relaxation is retracted — `Order` is implemented). US8 is new — the post-delivery review-request email and the moderation/reply notifications that the prior draft wrongly deferred are now in scope.

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [x] T001 Confirm current branch is `071-review` and working tree is clean (`git status`)
- [x] T002 Add `Modules/Review/tests` test suite entry to `phpunit.xml`
- [x] T003 Create `Modules/Review/App/Enums/{ReviewStatus,ProductQuestionStatus,ReviewVoteType}.php` — backed enums with the standard helper set
- [x] T004 Add enum casts to `Review`/`ProductQuestion`/`ReviewVote` models

---

## Phase 2: US2 — Tenant-Configurable Moderation (foundational)

**Goal**: A per-tenant moderation mode exists before submission logic depends on it.

- [x] T005 [US2] Create migration `Modules/Tenant/Database/migrations/2026_08_06_xxxxxx_add_review_auto_approve_to_tenant_settings_table.php` (boolean, default `false`)
- [x] T006 [US2] Feature test: a tenant with `review_auto_approve = false` never auto-publishes a review; one with it `true` does, in `Modules/Review/tests/Feature/ReviewSubmissionTest.php` (depends on T005)

**Checkpoint**: US2 foundation complete.

---

## Phase 3: US1 — Review Submission (verified-purchase enforced)

**Goal**: One review per user per product; every review is backed by a real delivered order line.

- [x] T007 [US1] Create `Modules/Review/App/Contracts/{ReviewServiceInterface,ReviewModerationServiceInterface}.php`
- [x] T008 [US1] Create `Modules/Review/App/Repositories/ReviewRepository.php` extending `CustomBaseRepository`, including a `findDeliverableOrderItem(int $orderItemId, int $userId, int $tenantId, int $productId): ?object` helper that joins `order_items → orders` and requires `orders.status = delivered` (uses `Modules\Order\App\Enums\OrderStatus::DELIVERED`)
- [x] T009 [US1] Implement `ReviewService::submit()` — requires `order_item_id`, validates it via the helper (reject with 422 if missing/undelivered/wrong user/tenant/product), sets `is_verified_purchase = true` on success, enforces `(tenant_id, product_id, user_id)` uniqueness, respects `review_auto_approve`
- [x] T010 [US1] Feature tests in `Modules/Review/tests/Feature/ReviewSubmissionTest.php`: (a) valid delivered line → 201 + `is_verified_purchase = true`; (b) missing `order_item_id` → 422; (c) non-delivered line → 422; (d) another user's/tenant's line → 422; (e) duplicate review for same product → 422 (depends on T005-T009)

**Checkpoint**: US1 complete.

---

## Phase 4: US3 — Atomic Rating Summary

**Goal**: `ProductRatingSummary` never drifts from its own approved-review data.

- [x] T011 [US3] Create `Modules/Review/App/Repositories/ProductRatingSummaryRepository.php`
- [x] T012 [US3] Implement `ReviewObserver` — recomputes `ProductRatingSummary` atomically (DB transaction) on every `status` change to/from `approved`, and on hard delete
- [x] T013 [US3] Register `ReviewObserver` in `ReviewServiceProvider::boot()` (currently unregistered — gap fixed)
- [x] T014 [US3] Implement `ReviewModerationService::approve()`/`reject()`
- [x] T015 [US3] Feature test: approving/rejecting a review correctly updates the summary with no drift or double-counting; summary is exactly recomputable from approved reviews, in `Modules/Review/tests/Feature/RatingSummaryAtomicityTest.php` (depends on T011-T014)

**Checkpoint**: US3 complete.

---

## Phase 5: US4 — Vendor Dual-Scoped Reply

**Goal**: A Vendor Admin can reply exactly once per review on their own products, never crossing scope.

- [x] T016 [US4] Create `Modules/Review/App/Repositories/ReviewResponseRepository.php`
- [x] T017 [US4] Implement `ReviewService::respond()` — resolves `vendor_id` via `reviews.product_id → products.vendor_id` join, dual-scoped with resolved `tenant_id` + `tenant_vendors.approved`, enforces one reply per review; morph-attributes the replier (`replier_type`)
- [x] T018 [US4] Create `Modules/Review/App/Http/Controllers/Vendor/ReviewResponseController.php`
- [x] T019 [US4] Feature test: cross-vendor reply attempt returns **404, not 403**; a second reply attempt on the same review is rejected (422), in `Modules/Review/tests/Feature/VendorReplyScopingTest.php` (depends on T016-T018)

**Checkpoint**: US4 complete.

---

## Phase 6: US5 — Q&A

**Goal**: Questions and answers flow correctly with attribution.

- [x] T020 [US5] Create `Modules/Review/App/Repositories/{ProductQuestionRepository,ProductAnswerRepository}.php`
- [x] T021 [US5] Implement `ReviewService::askQuestion()`/`answerQuestion()` and `ReviewModerationService::publishQuestion()`; `is_official` set by which guard answered
- [x] T022 [US5] Create `Modules/Review/App/Http/Controllers/Vendor/ProductAnswerController.php` (own products only)
- [x] T023 [US5] Feature test: an unpublished question never appears publicly; an answer is attributable to its responder (Tenant/Vendor/Admin), in `Modules/Review/tests/Feature/QaTest.php` (depends on T020-T022)

**Checkpoint**: US5 complete.

---

## Phase 7: US6 — Photo Upload

**Goal**: A review never accumulates more than 5 images.

- [x] T024 [US6] Implement `ReviewService::uploadImage()` — enforces a 5-image cap per review via `UploadFileTrait`
- [x] T025 [US6] Feature test: a 6th image upload is rejected with a specific reason, in `Modules/Review/tests/Feature/PhotoUploadTest.php` (depends on T024)

**Checkpoint**: US6 complete.

---

## Phase 8: US7 — Helpful Voting

**Goal**: One vote per user per review; `helpful_count` stays accurate.

- [x] T026 [US7] Implement `ReviewService::voteHelpful()` — upserts on `(review_id, user_id)`, updates `Review.helpful_count` to stay reconcilable with `review_votes`
- [x] T027 [US7] Feature test: a second vote by the same user updates rather than duplicates; `helpful_count` reflects the current tally, in `Modules/Review/tests/Feature/HelpfulVotingTest.php` (depends on T026)

**Checkpoint**: US7 complete.

---

## Phase 9: US8 — Post-Delivery Review Request & Notifications

**Goal**: A delivered order triggers exactly one review-request reminder after 3 days; moderation/reply events notify the right recipients.

- [x] T028 [US8] Create `Modules/Review/App/Listeners/QueueReviewRequestListener.php` — listens on `Modules\Order\App\Events\OrderDelivered`, dispatches `SendReviewRequestJob` with a 3-day delay
- [x] T029 [US8] Create `Modules/Review/App/Jobs/SendReviewRequestJob.php` — queued on `default`, idempotent per order (no duplicate on re-dispatch), skips lines already reviewed (by `order_item_id`), sends via `Modules/Notification`
- [x] T030 [US8] Create domain events `Modules/Review/App/Events/{ReviewSubmitted,ReviewModerated,ReviewReplied}.php` and dispatch from the relevant Service methods
- [x] T031 [US8] Wire listeners in `EventServiceProvider` that emit the documented notifications through `Modules/Notification`: submitted → Tenant Admin (db + push); moderated (approve/reject) → reviewer (db); replied → reviewer (email)
- [x] T032 [US8] Feature test in `Modules/Review/tests/Feature/ReviewRequestReminderTest.php`: a delivered order queues exactly one reminder; re-dispatching `OrderDelivered` is a no-op; already-reviewed lines are skipped (depends on T028-T031)

**Checkpoint**: US8 complete.

---

## Phase 10: RBAC and Surfaces (cross-cutting)

- [x] T033 Create `Modules/Review/config/{acl,tenant_acl,vendor_acl}.php` registering the doc's permission keys
- [x] T034 Register configs + bind `ReviewServiceInterface`/`ReviewModerationServiceInterface` in `ReviewServiceProvider`
- [x] T035 Create `Modules/Review/App/Http/Controllers/{Admin,Tenant,User}/*Controller.php` and replace the `User/ReviewController` stub; wire all four route files (public routes unauthenticated)
- [x] T036 Create `Modules/Review/App/Http/Requests/{Tenant,User}/*/*Request.php` with `failedValidation()` overrides; `StoreReviewRequest` must require `order_item_id`
- [x] T037 Create `Modules/Review/App/resources/{Admin,Tenant,Vendor,User}/*/*Resource*.php`
- [x] T038 Feature test: guard + permission matrix across all surfaces; public endpoints work unauthenticated, in `Modules/Review/tests/Feature/ReviewControllerTest.php` (depends on T033-T037)

---

## Phase 11: Polish & Cross-Cutting Concerns

- [x] T039 [P] Run `./vendor/bin/pint` against all new `Modules/Review` and `Modules/Tenant` files
- [x] T040 Run `specs/071-review/quickstart.md` scenarios end-to-end
- [x] T041 Update `documentation/modules/review.md`: correct the `auto_approve` column claim to `review_auto_approve`; update the stale "Scaffolded" status banner; note verified-purchase is now enforced against real `Order` data
- [x] T042 Update `specs/SPEC-KIT-BACKLOG.md` row for `071-review` to reflect the revised (corrected) spec

---

## Dependencies & Execution Order

- **Setup (Phase 1)**: No dependencies.
- **US2 (Phase 2)**: Foundational — the config column must exist before submission logic reads it.
- **US1 (Phase 3)**: Depends on US2; reads real `order_items`/`orders` (no dependency on `Order`'s internals beyond the schema + `OrderStatus::DELIVERED`).
- **US3 (Phase 4)**: Depends on US1 (needs reviews to summarize).
- **US4 (Phase 5)**: Depends on US1.
- **US5 (Phase 6)**: Independent of US1/US3/US4, can run in parallel.
- **US6 (Phase 7)**: Depends on US1.
- **US7 (Phase 8)**: Depends on US1.
- **US8 (Phase 9)**: Depends on US1 (needs `reviews.order_item_id` populated to detect already-reviewed lines); consumes the real `OrderDelivered` event.
- **RBAC/Surfaces (Phase 10)**: Depends on US1-US8.
- **Polish (Phase 11)**: Depends on all stories being complete.

## Implementation Strategy

### MVP First

1. Setup → US2 (moderation config) → US1 (submission, verified-purchase) → US3 (rating summary) — the core review lifecycle.
2. **STOP and VALIDATE** with quickstart.md scenarios 1–3.
3. US4 (vendor reply) — validate with quickstart.md scenario 4.
4. US8 (post-delivery reminder + notifications) → US5 (Q&A) → US6 (photos) → US7 (voting) → RBAC/Surfaces — this closes out Review end to end.
