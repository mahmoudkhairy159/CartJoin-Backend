# Tasks: Review Module — Implementation

**Input**: Design documents from `/specs/071-review/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — net-new business logic; Constitution Principle VII requires coverage from day one.

**Organization**: US1 = Review Submission, US2 = Tenant-Configurable Moderation, US3 = Atomic Rating Summary, US4 = Vendor Dual-Scoped Reply, US5 = Q&A, US6 = Photo Upload, US7 = Helpful Voting.

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [ ] T001 Confirm current branch is `071-review` and working tree is clean (`git status`)
- [ ] T002 Add `Modules/Review/tests` test suite entry to `phpunit.xml`
- [ ] T003 Create `Modules/Review/App/Enums/{ReviewStatus,ProductQuestionStatus,ReviewVoteType}.php` — backed enums with the standard helper set
- [ ] T004 Add enum casts to `Review`/`ProductQuestion`/`ReviewVote` models

---

## Phase 2: US2 — Tenant-Configurable Moderation (foundational)

**Goal**: A per-tenant moderation mode exists before submission logic depends on it.

- [ ] T005 [US2] Create migration `Modules/Tenant/database/migrations/2026_07_11_xxxxxx_add_review_auto_approve_to_tenant_settings_table.php` (boolean, default `false`)
- [ ] T006 [US2] Feature test: a tenant with `review_auto_approve = false` never auto-publishes a review; one with it `true` does, in `Modules/Review/tests/Feature/ReviewSubmissionTest.php` (depends on T005)

**Checkpoint**: US2 foundation complete.

---

## Phase 3: US1 — Review Submission

**Goal**: One review per user per product; verified-purchase is always honest.

- [ ] T007 [US1] Create `Modules/Review/App/Contracts/{ReviewServiceInterface,ReviewModerationServiceInterface}.php`
- [ ] T008 [US1] Create `Modules/Review/App/Repositories/ReviewRepository.php` extending `CustomBaseRepository`
- [ ] T009 [US1] Implement `ReviewService::submit()` — enforces `(tenant_id, product_id, user_id)` uniqueness, sets `is_verified_purchase = false` always, respects `review_auto_approve`
- [ ] T010 [US1] Feature test: duplicate review rejected; `is_verified_purchase` always `false`, in `Modules/Review/tests/Feature/ReviewSubmissionTest.php` (depends on T005-T009)

**Checkpoint**: US1 complete.

---

## Phase 4: US3 — Atomic Rating Summary

**Goal**: `ProductRatingSummary` never drifts from its own approved-review data.

- [ ] T011 [US3] Create `Modules/Review/App/Repositories/ProductRatingSummaryRepository.php`
- [ ] T012 [US3] Create `Modules/Review/App/Observers/ReviewObserver.php` — recomputes `ProductRatingSummary` atomically on every `status` change to/from `approved`
- [ ] T013 [US3] Register `ReviewObserver` in `ReviewServiceProvider::boot()`
- [ ] T014 [US3] Implement `ReviewModerationService::approve()`/`reject()`
- [ ] T015 [US3] Feature test: approving/rejecting a review correctly updates the summary with no drift or double-counting, in `Modules/Review/tests/Feature/RatingSummaryAtomicityTest.php` (depends on T011-T014)

**Checkpoint**: US3 complete.

---

## Phase 5: US4 — Vendor Dual-Scoped Reply

**Goal**: A Vendor Admin can reply exactly once per review on their own products, never crossing scope.

- [ ] T016 [US4] Create `Modules/Review/App/Repositories/ReviewResponseRepository.php`
- [ ] T017 [US4] Implement `ReviewService::respond()` — resolves `vendor_id` via `reviews.product_id → products.vendor_id` join, dual-scoped with resolved `tenant_id` + `tenant_vendors.approved`, enforces one reply per review
- [ ] T018 [US4] Create `Modules/Review/App/Http/Controllers/Vendor/ReviewResponseController.php`
- [ ] T019 [US4] Feature test: cross-vendor reply attempt returns 404; a second reply attempt on the same review is rejected, in `Modules/Review/tests/Feature/VendorReplyScopingTest.php` (depends on T016-T018)

**Checkpoint**: US4 complete.

---

## Phase 6: US5 — Q&A

**Goal**: Questions and answers flow correctly with attribution.

- [ ] T020 [US5] Create `Modules/Review/App/Repositories/{ProductQuestionRepository,ProductAnswerRepository}.php`
- [ ] T021 [US5] Implement `ReviewService::askQuestion()`/`answerQuestion()` and `ReviewModerationService::publishQuestion()`
- [ ] T022 [US5] Create `Modules/Review/App/Http/Controllers/Vendor/ProductAnswerController.php` (own products only)
- [ ] T023 [US5] Feature test: an unpublished question never appears publicly; an answer is attributable to its responder (Tenant/Vendor/Admin), in `Modules/Review/tests/Feature/QaTest.php` (depends on T020-T022)

**Checkpoint**: US5 complete.

---

## Phase 7: US6 — Photo Upload

**Goal**: A review never accumulates more than 5 images.

- [ ] T024 [US6] Implement `ReviewService::uploadImage()` — enforces a 5-image cap per review via `UploadFileTrait`
- [ ] T025 [US6] Feature test: a 6th image upload is rejected with a specific reason, in `Modules/Review/tests/Feature/PhotoUploadTest.php` (depends on T024)

**Checkpoint**: US6 complete.

---

## Phase 8: US7 — Helpful Voting

**Goal**: One vote per user per review; `helpful_count` stays accurate.

- [ ] T026 [US7] Implement `ReviewService::voteHelpful()` — upserts on `(review_id, user_id)`, updates `Review.helpful_count`
- [ ] T027 [US7] Feature test: a second vote by the same user updates rather than duplicates; `helpful_count` reflects the current tally, in `Modules/Review/tests/Feature/HelpfulVotingTest.php` (depends on T026)

**Checkpoint**: US7 complete.

---

## Phase 9: RBAC and Surfaces (cross-cutting)

- [ ] T028 Create `Modules/Review/config/{acl,tenant_acl,vendor_acl}.php` registering the doc's permission keys
- [ ] T029 Register configs + bind `ReviewServiceInterface`/`ReviewModerationServiceInterface` in `ReviewServiceProvider`
- [ ] T030 Create `Modules/Review/App/Http/Controllers/{Admin,Tenant,User}/*Controller.php` and replace the `User/ReviewController` stub; wire all four route files (public routes unauthenticated)
- [ ] T031 Create `Modules/Review/App/Http/Requests/{Tenant,User}/*/*Request.php` with `failedValidation()` overrides
- [ ] T032 Create `Modules/Review/App/resources/{Admin,Tenant,Vendor,User}/*/*Resource*.php`
- [ ] T033 Feature test: guard + permission matrix across all surfaces; public endpoints work unauthenticated, in `Modules/Review/tests/Feature/ReviewControllerTest.php` (depends on T028-T032)

---

## Phase 10: Polish & Cross-Cutting Concerns

- [ ] T034 [P] Run `./vendor/bin/pint` against all new `Modules/Review` and `Modules/Tenant` files
- [ ] T035 Run `specs/071-review/quickstart.md` scenarios end-to-end
- [ ] T036 Update `documentation/modules/review.md`: correct the `auto_approve` column claim to `review_auto_approve`; note the relaxed verified-purchase state; update the stale "Scaffolded" status banner
- [ ] T037 Update `specs/SPEC-KIT-BACKLOG.md` row for `071-review` to `issued` once GitHub issues are created

---

## Dependencies & Execution Order

- **Setup (Phase 1)**: No dependencies.
- **US2 (Phase 2)**: Foundational — the config column must exist before submission logic reads it.
- **US1 (Phase 3)**: Depends on US2.
- **US3 (Phase 4)**: Depends on US1 (needs reviews to summarize).
- **US4 (Phase 5)**: Depends on US1.
- **US5 (Phase 6)**: Independent of US1/US3/US4, can run in parallel.
- **US6 (Phase 7)**: Depends on US1.
- **US7 (Phase 8)**: Depends on US1.
- **RBAC/Surfaces (Phase 9)**: Depends on US1-US7.
- **Polish (Phase 10)**: Depends on all desired stories being complete.

## Implementation Strategy

### MVP First

1. Setup → US2 (moderation config) → US1 (submission) → US3 (rating summary) — the core review lifecycle.
2. **STOP and VALIDATE** with quickstart.md scenarios 1–3.
3. US4 (vendor reply) — validate with quickstart.md scenario 4.
4. US5 (Q&A) → US6 (photos) → US7 (voting) → RBAC/Surfaces — this closes out Review end to end.
