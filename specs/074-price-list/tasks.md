# Tasks: PriceList Module — Implementation

**Input**: Design documents from `/specs/074-price-list/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — net-new business logic; Constitution Principle VII requires coverage from day one.

**Organization**: US1 = User Group Management, US2 = Price List Resolution, US3 = Minimum Quantity Gating, US4 = Segment-Leakage Prevention, US5 = Bulk Item Management.

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [ ] T001 Confirm current branch is `074-price-list` and working tree is clean (`git status`)
- [ ] T002 Add `Modules/PriceList/tests` test suite entry to `phpunit.xml`
- [ ] T003 Create migration adding `min_quantity` (nullable, default `1`) to `price_list_items`
- [ ] T004 Remove `Modules/PriceList/App/Http/Controllers/User/PriceListController.php` and empty `Modules/PriceList/routes/user-api.php` (no User surface per Brief's Actors table); confirm `vendor-api.php` stays empty (Phase 2)

---

## Phase 2: US1 — User Group Management

**Goal**: Groups and membership are tenant-scoped and correctly resolved per user.

- [ ] T005 [US1] Create `Modules/PriceList/App/Contracts/PriceListServiceInterface.php`
- [ ] T006 [US1] Create `Modules/PriceList/App/Repositories/UserGroupRepository.php` extending `CustomBaseRepository`
- [ ] T007 [US1] Implement `PriceListService::createGroup()`/`addMembers()`/`getGroupForUser()`
- [ ] T008 [US1] Feature test: `getGroupForUser()` returns the correct group for a member; a user with no membership resolves to no group, in `Modules/PriceList/tests/Feature/UserGroupTest.php` (depends on T005-T007)

**Checkpoint**: US1 complete.

---

## Phase 3: US2 — Price List Resolution (New Pricing Stage)

**Goal**: An active, valid, group-matching price list overrides the base price; an expired one never applies.

- [ ] T009 [US2] Create `Modules/PriceList/App/Repositories/{PriceListRepository,PriceListItemRepository}.php`
- [ ] T010 [US2] Implement `PriceListService::resolvePrice()` — matches user's group(s), checks `is_active`/`valid_from`/`valid_to`, returns the override price or `null`
- [ ] T011 [US2] Create `Modules/Pricing/App/Services/Stages/PriceListStage.php` — calls `PriceListServiceInterface::resolvePrice()`, positioned after `FlashSaleStage`
- [ ] T012 [US2] Wire `PriceListStage` into `Modules/Pricing/App/Services/PriceResolver.php`'s constructor/pipeline, immediately after `FlashSaleStage`
- [ ] T013 [US2] Feature test: an expired list never applies, immediately upon expiry; a user outside the list's group never sees the override, in `Modules/PriceList/tests/Feature/PriceListResolutionTest.php` (depends on T009-T012)

**Checkpoint**: US2 complete.

---

## Phase 4: US3 — Minimum Quantity Gating

**Goal**: An override price never applies below its configured quantity threshold.

- [ ] T014 [US3] Extend `resolvePrice()` to accept a `$quantity` parameter, comparing against `min_quantity` before returning an override
- [ ] T015 [US3] Feature test: an item with `min_quantity = 10` never applies at quantity 5, applies at 10+, in `Modules/PriceList/tests/Feature/MinQuantityTest.php` (depends on T014)

**Checkpoint**: US3 complete.

---

## Phase 5: US4 — Segment-Leakage Prevention

**Goal**: No response ever exposes which list/group produced a price.

- [ ] T016 [US4] Audit `PriceListStage`'s quote output and all PriceList-related Resources to confirm no `price_list_id`/`user_group_id`/list name is ever serialized in a client-facing response
- [ ] T017 [US4] Feature test: a resolved price response contains only the numeric price, no list/group identifiers, in `Modules/PriceList/tests/Feature/SegmentLeakageTest.php` (depends on T011-T016)

**Checkpoint**: US4 complete.

---

## Phase 6: US5 — Bulk Item Management

**Goal**: Many items can be set in one call without duplication.

- [ ] T018 [US5] Implement `PriceListService::syncPriceListItems()` — bulk upsert on `(price_list_id, variant_id)`
- [ ] T019 [US5] Feature test: submitting 50 items in one call results in exactly 50 rows, no duplicates on a repeat call, in `Modules/PriceList/tests/Feature/UserGroupTest.php` (depends on T018)

**Checkpoint**: US5 complete.

---

## Phase 7: RBAC and Surfaces (cross-cutting)

- [ ] T020 Create `Modules/PriceList/config/{acl,tenant_acl}.php` registering the doc's 10 listed permission keys
- [ ] T021 Register configs + bind `PriceListServiceInterface` in `PriceListServiceProvider`
- [ ] T022 Create `Modules/PriceList/App/Http/Controllers/{Admin,Tenant}/{UserGroupController,PriceListController}.php` and wire `admin-api.php`/`tenant-api.php`
- [ ] T023 Create `Modules/PriceList/App/Http/Requests/Tenant/{UserGroup,PriceList}/*Request.php` with `failedValidation()` overrides
- [ ] T024 Create `Modules/PriceList/App/resources/{Admin,Tenant}/{UserGroup,PriceList}/*Resource*.php`
- [ ] T025 Feature test: guard + permission matrix across both surfaces, in `Modules/PriceList/tests/Feature/PriceListControllerTest.php` (depends on T020-T024)

---

## Phase 8: Polish & Cross-Cutting Concerns

- [ ] T026 [P] Run `./vendor/bin/pint` against all new `Modules/PriceList` and `Modules/Pricing` files
- [ ] T027 Run `specs/074-price-list/quickstart.md` scenarios end-to-end
- [ ] T028 Run `Modules/Pricing/tests/Feature/` in full to confirm the new `PriceListStage` doesn't regress `FlashSaleStage`/`PromotionStage`/`CouponStage`/`TaxStage`/`GiftCardStage`/`LoyaltyStage`
- [ ] T029 Update `documentation/modules/price-list.md`'s stale "Scaffolded" status banner; note the resolved `min_quantity` gap and deferred quantity-tier/vendor-funding decisions
- [ ] T030 Update `specs/SPEC-KIT-BACKLOG.md` row for `074-price-list` to `issued` once GitHub issues are created; mark the Tier 10 checkpoint complete and note this closes the full rollout

---

## Dependencies & Execution Order

- **Setup (Phase 1)**: No dependencies.
- **US1 (Phase 2)**: Foundational — group resolution underlies price-list resolution.
- **US2 (Phase 3)**: Depends on US1.
- **US3 (Phase 4)**: Depends on US2.
- **US4 (Phase 5)**: Depends on US2 (audits its output).
- **US5 (Phase 6)**: Independent of US2-US4, can run in parallel after US1.
- **RBAC/Surfaces (Phase 7)**: Depends on US1-US5.
- **Polish (Phase 8)**: Depends on all desired stories being complete.

## Implementation Strategy

### MVP First

1. Setup → US1 (groups) → US2 (price-list resolution/pipeline stage) — the core.
2. **STOP and VALIDATE** with quickstart.md scenarios 1–2.
3. US3 (min quantity) → US4 (segment-leakage audit) → US5 (bulk items) → RBAC/Surfaces — validate with quickstart.md scenario 3; this closes out PriceList, Tier 10, and the entire spec-kit rollout.
