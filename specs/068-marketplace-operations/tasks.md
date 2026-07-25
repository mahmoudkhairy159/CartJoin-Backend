# Tasks: MarketplaceOperations Module — Implementation

**Input**: Design documents from `/specs/068-marketplace-operations/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — net-new business logic; Constitution Principle VII requires coverage from day one.

**Organization**: US1 = Product Moderation Queue, US2 = SLA Breach Tracking, US3 = Dispute Recording and Resolution, US4 = Double-Resolution Race Protection, US5 = Bulk Vendor Suspension, US6 = Vendor Dual-Scoped Visibility.

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [ ] T001 Confirm current branch is `068-marketplace-operations` and working tree is clean (`git status`)
- [ ] T002 Add `Modules/MarketplaceOperations/tests` test suite entry to `phpunit.xml`
- [ ] T003 Create `Modules/MarketplaceOperations/App/Enums/{ModerationStatus,DisputeStatus,DisputeResolutionType}.php` — backed enums with the standard helper set
- [ ] T004 Remove `Modules/MarketplaceOperations/App/Http/Controllers/User/MarketplaceOperationsController.php` and empty `Modules/MarketplaceOperations/routes/user-api.php`

---

## Phase 2: US1 — Product Moderation Queue

**Goal**: A queue item is created only when auto-publish is off; approve/reject/resubmit work correctly.

- [ ] T005 [US1] Create migration `moderation_queue_items`
- [ ] T006 [US1] Create `Modules/MarketplaceOperations/App/Contracts/MarketplaceOperationsServiceInterface.php`
- [ ] T007 [US1] Create `Modules/MarketplaceOperations/App/Repositories/ModerationQueueItemRepository.php` extending `CustomBaseRepository`
- [ ] T008 [US1] Implement `MarketplaceOperationsService::submitForModeration()` — checks `tenant_settings.vendor_product_auto_publish`, creates a `pending` item (with computed `sla_due_at`) only if moderation is required
- [ ] T009 [US1] Implement `approve()`/`reject()` — publishes/notifies; `reject()` requires a reason; resubmission creates a fresh queue item with a new SLA
- [ ] T010 [US1] Feature test: auto-publish-on tenant creates no queue item; auto-publish-off tenant always does; resubmission gets a fresh SLA, in `Modules/MarketplaceOperations/tests/Feature/ModerationQueueTest.php` (depends on T005-T009)

**Checkpoint**: US1 complete.

---

## Phase 3: US2 — SLA Breach Tracking

**Goal**: A breach is flagged exactly once per overdue item.

- [ ] T011 [US2] Create migration `sla_breach_logs` (unique on `queue_item_id`)
- [ ] T012 [US2] Create `Modules/MarketplaceOperations/App/Repositories/SlaBreachLogRepository.php`
- [ ] T013 [US2] Create `Modules/MarketplaceOperations/App/Jobs/CheckModerationSlaJob.php` (scheduled) — flags overdue `pending` items, writes `SlaBreachLog`, transitions to `escalated`
- [ ] T014 [US2] Feature test: an overdue item is flagged exactly once across repeated job runs; a resolved-before-SLA item is never flagged, in `Modules/MarketplaceOperations/tests/Feature/SlaBreachTest.php` (depends on T011-T013)

**Checkpoint**: US2 complete.

---

## Phase 4: US3 — Dispute Recording and Resolution

**Goal**: A dispute's resolution is always recorded immediately, regardless of Refund's readiness.

- [ ] T015 [US3] Create migration `marketplace_disputes`
- [ ] T016 [US3] Create `Modules/MarketplaceOperations/App/Repositories/MarketplaceDisputeRepository.php`
- [ ] T017 [US3] Implement dispute mirroring from `SupportTicket` (reference-only, per research.md R5) and `MarketplaceOperationsService::resolveDispute()` — records `resolution_type`/note immediately; for `refund`, resolves `Modules\Refund\App\Contracts\RefundServiceInterface` lazily, wrapping resolution failure in `FeatureUnavailableException`
- [ ] T018 [US3] Feature test: a dispute resolution is recorded immediately even when `Refund` isn't bound; `FeatureUnavailableException` surfaces cleanly only on the actual refund-execution attempt, not on the resolution recording itself, in `Modules/MarketplaceOperations/tests/Feature/DisputeResolutionTest.php` (depends on T015-T017)

**Checkpoint**: US3 complete.

---

## Phase 5: US4 — Double-Resolution Race Protection

**Goal**: Two concurrent resolution attempts on the same item never both succeed.

- [ ] T019 [US4] Add optimistic locking (`updated_at` check, affected-row-count verification) to `approve()`/`reject()`/`resolveDispute()`
- [ ] T020 [US4] Feature test: two simultaneous approve/reject (or dispute-resolve) requests against the same item result in exactly one success and one conflict, never both applying, in `Modules/MarketplaceOperations/tests/Feature/OptimisticLockingTest.php` (depends on T019)

**Checkpoint**: US4 complete.

---

## Phase 6: US5 — Bulk Vendor Suspension

**Goal**: A vendor suspension affects every one of its tenant links in one action, with a full audit trail.

- [ ] T021 [US5] Implement `MarketplaceOperationsService::bulkSuspendVendor()` — transitions every `tenant_vendors` row for the vendor to `suspended`, returns the affected row list
- [ ] T022 [US5] Feature test: suspending a vendor present in 3 tenants transitions all 3 rows; the response accurately lists every affected tenant, in `Modules/MarketplaceOperations/tests/Feature/BulkVendorSuspensionTest.php` (depends on T021)

**Checkpoint**: US5 complete.

---

## Phase 7: US6 — Vendor Dual-Scoped Visibility

**Goal**: A Vendor Admin's visibility never crosses vendor or tenant boundaries.

- [ ] T023 [US6] Add dual-scoping (`vendor_id` + resolved `tenant_id` + `tenant_vendors.approved`) to Vendor-guard read endpoints
- [ ] T024 [US6] Feature test: a Vendor Admin's request for another vendor's moderation item or dispute returns 404, not 403, in `Modules/MarketplaceOperations/tests/Feature/VendorScopingTest.php` (depends on T023)

**Checkpoint**: US6 complete.

---

## Phase 8: RBAC and Surfaces (cross-cutting)

- [ ] T025 Create `Modules/MarketplaceOperations/config/{acl,tenant_acl,vendor_acl}.php` registering `marketplace.moderate`, `marketplace.disputes.manage`, `marketplace.sla.view`, `marketplace.vendors.bulk-suspend`
- [ ] T026 Register configs + bind `MarketplaceOperationsServiceInterface` in `MarketplaceOperationsServiceProvider`
- [ ] T027 Create `Modules/MarketplaceOperations/App/Http/Controllers/{Admin,Tenant,Vendor}/{ModerationQueueController,DisputeController}.php` and wire all three route files
- [ ] T028 Create `Modules/MarketplaceOperations/App/resources/{Admin,Tenant,Vendor}/{ModerationQueueItem,MarketplaceDispute}/*Resource*.php`
- [ ] T029 Feature test: guard + permission matrix across all three surfaces, in `Modules/MarketplaceOperations/tests/Feature/MarketplaceOperationsControllerTest.php` (depends on T025-T028)

---

## Phase 9: Polish & Cross-Cutting Concerns

- [ ] T030 [P] Run `./vendor/bin/pint` against all new `Modules/MarketplaceOperations` files
- [ ] T031 Run `specs/068-marketplace-operations/quickstart.md` scenarios end-to-end
- [ ] T032 Update `documentation/modules/marketplace-operations.md`'s stale "Scaffolded" status banner; note the resolved open decisions
- [ ] T033 Update `specs/SPEC-KIT-BACKLOG.md` row for `068-marketplace-operations` to `issued` once GitHub issues are created

---

## Dependencies & Execution Order

- **Setup (Phase 1)**: No dependencies.
- **US1 (Phase 2)**: Foundational — the moderation queue itself.
- **US2 (Phase 3)**: Depends on US1.
- **US3 (Phase 4)**: Independent of US1/US2, can run in parallel.
- **US4 (Phase 5)**: Depends on US1/US3 (locking applies to both status-transition paths).
- **US5 (Phase 6)**: Independent, can run in parallel.
- **US6 (Phase 7)**: Depends on US1/US3.
- **RBAC/Surfaces (Phase 8)**: Depends on US1-US6.
- **Polish (Phase 9)**: Depends on all desired stories being complete.

## Implementation Strategy

### MVP First

1. Setup → US1 (moderation queue) → US2 (SLA tracking) — the core moderation workflow.
2. **STOP and VALIDATE** with quickstart.md scenario 1.
3. US3 (dispute recording) → US4 (optimistic locking) — validate with quickstart.md scenarios 2–3.
4. US5 (bulk suspension) → US6 (vendor scoping) → RBAC/Surfaces — validate with quickstart.md scenario 4; this closes out MarketplaceOperations end to end.
