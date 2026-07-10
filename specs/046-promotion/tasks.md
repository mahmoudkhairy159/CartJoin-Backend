# Tasks: Promotion Module — Implementation

**Input**: Design documents from `/specs/046-promotion/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — net-new business logic layer, Constitution Principle VII requires coverage from day one; this module also carries a live-bug regression test (the `status = true` fix).

**Organization**: US1 = Promotion CRUD, US2 = Activation & Overlap Validation, US3 = Promotion Resolution (Pricing integration), US4 = Status Comparison Fix, US5 = Stacking Policy, US6 = Redemption Tracking, US7 = RBAC and Wrong-Actor Cleanup, US8 = Test Coverage.

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [ ] T001 Confirm current branch is `046-promotion` and working tree is clean (`git status`)
- [ ] T002 Add `Modules/Promotion/tests` test suite entry to `phpunit.xml` (currently absent — confirmed via `grep -n "Promotion" phpunit.xml`)

---

## Phase 2: US5 — Stacking Policy (foundational)

**Goal**: Close the dead-config gap before building the resolver on top of it.

- [ ] T003 [US5] Write migration `add_is_stackable_to_promotions_table.php`: adds `is_stackable` boolean, `default(true)`, with a correct `down()`
- [ ] T004 [US5] Add `is_stackable` to `Promotion::$fillable` and `$casts` (boolean)

**Checkpoint**: US5 complete — a real column now backs stacking configuration.

---

## Phase 3: US4 — Status Comparison Fix (foundational)

**Goal**: Introduce the typed enum that both the CRUD layer and the resolver will rely on, closing the root cause of the live bug.

- [ ] T005 [US4] Create `Modules/Promotion/App/Enums/PromotionStatus.php` — backed string enum (`Draft`, `Active`, `Ended`, `Cancelled`) with the standard helper set (`getValues`, `getNames`, `toArray`, `isValidValue`, `isValidName`, `label()`)
- [ ] T006 [US4] Add a `status` cast to `PromotionStatus::class` on the `Promotion` model

**Checkpoint**: US4 complete — the enum exists; the actual query-side bug fix lands in US3 (T014), the one place `status` is queried.

---

## Phase 4: US1 — Promotion CRUD

- [ ] T007 [US1] Create `Modules/Promotion/App/Contracts/PromotionServiceInterface.php`
- [ ] T008 [US1] Create `Modules/Promotion/App/Repositories/PromotionRepository.php` extending `CustomBaseRepository`, tenant-scoped queries
- [ ] T009 [US1] Create `Modules/Promotion/App/Services/PromotionService.php` implementing CRUD (create/update/delete with rules + rewards, tenant-scoped)
- [ ] T010 [P] [US1] Create `Modules/Promotion/App/Http/Requests/Tenant/Promotion/{Store,Update}PromotionRequest.php` with `failedValidation()` override, validating `status`/`type`/`priority`/nested `rules[]`/`rewards[]`
- [ ] T011 [US1] Create `Modules/Promotion/App/Http/Controllers/Tenant/PromotionController.php`
- [ ] T012 [US1] Create `Modules/Promotion/App/resources/Tenant/Promotion/{PromotionResource,PromotionCollection}.php`
- [ ] T013 [US1] Wire real routes in `tenant-api.php` (replacing the empty file); register `PromotionServiceInterface` binding in `PromotionServiceProvider`
- [ ] T014 [US1] Feature test: cross-tenant promotion ID returns 404, own-tenant CRUD succeeds, in `Modules/Promotion/tests/Feature/PromotionControllerTest.php` (depends on T007-T013)

**Checkpoint**: US1 complete.

---

## Phase 5: US2 — Activation & Overlap Validation

- [ ] T015 [US2] Add `activate(Promotion $promotion): Promotion` to `PromotionServiceInterface`/`PromotionService`, transitioning `draft` → `active` via the `PromotionStatus` enum
- [ ] T016 [US2] Implement the overlap check inside `activate()`: `DB::transaction()` + `lockForUpdate()` on candidate conflicting rows (same `tenant_id`, same `priority`, overlapping `starts_at`/`ends_at` window, either promotion `is_stackable = false`); throw a named exception identifying the conflicting promotion when found
- [ ] T017 [US2] Add `POST /promotions/{id}/activate` route and controller action calling `activate()`, mapping the conflict exception to a 422 naming the conflicting promotion
- [ ] T018 [US2] Feature test: activating a conflicting promotion is rejected with the conflicting promotion identified; activating a non-conflicting one succeeds; concurrent activation race is handled by the lock, in `Modules/Promotion/tests/Feature/PromotionActivationTest.php` (depends on T015-T017)

**Checkpoint**: US2 complete.

---

## Phase 6: US3 — Promotion Resolution (Pricing integration)

**Goal**: Replace Pricing's direct model query with a contract call, fixing the status bug as part of the same change.

- [ ] T019 [US3] Create `Modules/Promotion/App/DTOs/{PromotionCartContext,PromotionResolution}.php` matching the field shape `PromotionStage` already produces via `withSource('promotion', [...])`
- [ ] T020 [US3] Create `Modules/Promotion/App/Contracts/PromotionResolverInterface.php` — `resolve(PromotionCartContext $ctx): PromotionResolution`
- [ ] T021 [US3] Implement `Modules/Promotion/App/Services/PromotionResolver.php`: query `where('status', PromotionStatus::Active)` (the bug fix — never `true`), date window, `orderByDesc('priority')->first()` selection (single-best per Clarifications), reusing `PromotionStage`'s existing `isVariantEligible()`/reward-computation logic moved into this class
- [ ] T022 [US3] Bind `PromotionResolverInterface` to `PromotionResolver` in `PromotionServiceProvider`
- [ ] T023 [US3] Update `Modules/Pricing/App/Services/Stages/PromotionStage.php` to resolve `PromotionResolverInterface` via DI and call `resolve()` instead of querying `Promotion`/`PromotionRule`/`PromotionReward` directly
- [ ] T024 [US3] Remove all `Modules\Promotion\App\Models\*` imports from `Modules/Pricing/App/Services/Stages/PromotionStage.php` (depends on T023)
- [ ] T025 [US3] Feature test: a `draft` promotion is never applied, an `active` in-window eligible promotion is applied correctly (regression test for the fixed bug), in `Modules/Promotion/tests/Feature/PromotionResolverTest.php` (depends on T019-T022)
- [ ] T026 [US3] Run `Modules/Pricing/tests` to confirm no regression in the pricing pipeline after the stage refactor (depends on T023-T024)

**Checkpoint**: US3 complete — the Module-First Architecture gap and the live status bug are both closed in one coherent change.

---

## Phase 7: US6 — Redemption Tracking

- [ ] T027 [US6] Create `Modules/Promotion/App/Repositories/PromotionRedemptionRepository.php`
- [ ] T028 [US6] Add `recordRedemption(PromotionRedemptionData $data): PromotionRedemption` to `PromotionServiceInterface`/`PromotionService`
- [ ] T029 [US6] Feature test: calling `recordRedemption()` writes a row with the correct `tenant_id`/`promotion_id`/`user_id`/`order_id`/`discount_amount`, in `Modules/Promotion/tests/Feature/PromotionRedemptionTest.php` (depends on T027-T028)

**Checkpoint**: US6 complete — Order (050, not yet specced) will call `recordRedemption()` on confirmation.

---

## Phase 8: US7 — RBAC and Wrong-Actor Cleanup

- [ ] T030 [US7] Create `Modules/Promotion/config/tenant_acl.php` registering `promotions.show/create/update/destroy`
- [ ] T031 [US7] Register the config in `PromotionServiceProvider::registerConfig()` (depends on T030)
- [ ] T032 [US7] Wire `tenantPermission:<key>` middleware on all Tenant routes from T013/T017
- [ ] T033 [US7] Remove `Modules/Promotion/App/Http/Controllers/User/PromotionController.php` and its `Route::apiResource` in `user-api.php` (wrong actor per the doc's own actor table)
- [ ] T034 [US7] Feature test: Tenant Admin without `promotions.create` permission gets 403; with permission gets 201, in `Modules/Promotion/tests/Feature/PromotionControllerTest.php` (depends on T030-T032)

**Checkpoint**: US7 complete.

---

## Phase 9: US8 — Test Coverage

- [ ] T035 [P] [US8] Consolidate all feature tests into a coherent suite; confirm `php artisan test Modules/Promotion` passes end-to-end
- [ ] T036 [US8] Confirm `php artisan test Modules/Pricing` still passes after the `PromotionStage` refactor (consolidates T026)

**Checkpoint**: US8 complete.

---

## Phase 10: Polish & Cross-Cutting Concerns

- [ ] T037 [P] Run `./vendor/bin/pint` against all new `Modules/Promotion` files and the modified `Modules/Pricing` file
- [ ] T038 Run `specs/046-promotion/quickstart.md` scenarios 1–5 end-to-end
- [ ] T039 Correct the stale "Scaffolded — stubs" status banner in `documentation/modules/promotion.md`; mark the doc's "Define stacking policy" TODO as resolved
- [ ] T040 Update `specs/SPEC-KIT-BACKLOG.md` row for `046-promotion` to `issued` once GitHub issues are created

---

## Dependencies & Execution Order

- **Setup (Phase 1)**: No dependencies.
- **US5 (Phase 2)**: Foundational — must land before US3 builds the resolver on top of a real `is_stackable` column.
- **US4 (Phase 3)**: Foundational — the enum must exist before US3's resolver query uses it; independent of US5.
- **US1 (Phase 4)**: Depends on US4/US5 existing (uses the enum cast and `is_stackable` field in requests/resources).
- **US2 (Phase 5)**: Depends on US1 (needs the Service/Repository to activate against).
- **US3 (Phase 6)**: Depends on US1/US2 (needs a working Service to build the resolver alongside) and US4/US5 (the enum and column it queries).
- **US6 (Phase 7)**: Independent of US2/US3 — can proceed in parallel once US1 lands.
- **US7 (Phase 8)**: Depends on US1/US2 (routes must exist before middleware/cleanup).
- **US8 (Phase 9)**: Depends on all prior test tasks.
- **Polish (Phase 10)**: Depends on all desired stories being complete.

## Implementation Strategy

### MVP First

1. Setup → US5 (stacking column) → US4 (status enum) → US1 (CRUD) — the foundational schema/enum work plus basic CRUD.
2. **STOP and VALIDATE** with quickstart.md scenario 1.
3. US2 (activation/overlap) → US3 (resolver + Pricing refactor + bug fix) — the core business-value and architecture-fix path.
4. **STOP and VALIDATE** with quickstart.md scenarios 2–3; this is the most important checkpoint, since it proves the live bug is actually fixed.
5. US6 (redemption) → US7 (RBAC/cleanup) → US8 (consolidated coverage) — can proceed in any order once US1–US3 are verified.
