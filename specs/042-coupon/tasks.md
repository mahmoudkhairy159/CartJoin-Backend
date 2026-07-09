# Tasks: Coupon Module — Implementation

**Input**: Design documents from `/specs/042-coupon/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — net-new module, Constitution Principle VII requires coverage from day one.

**Organization**: US1 = Coupon CRUD, US2 = Coupon Redemption Resolution, US3 = Discount Types, US4 = Redemption Lifecycle, US5 = Cross-Module Contract Correction, US6 = Missing Column Fix, US7 = RBAC and Response Conventions, US8 = Test Coverage.

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [ ] T001 Confirm current branch is `042-coupon` and working tree is clean (`git status`)
- [ ] T002 Add `Modules/Coupon/tests` test suite entry to `phpunit.xml`
- [ ] T003 Verify actual `coupon_redemptions` migration for an existing `status` column; confirm whether T007 is needed

---

## Phase 2: US6 — Missing Column Fix (foundational)

**Goal**: Close the live cross-module schema-drift bug before building on top of it.

- [ ] T004 [US6] Write migration `add_is_stackable_to_coupons_table.php`
- [ ] T005 [US6] Update `documentation/modules/coupon.md`'s schema table to include `is_stackable`

**Checkpoint**: US6 complete.

---

## Phase 3: US1 — Coupon CRUD

- [ ] T006 [US1] Create `Modules/Coupon/App/Enums/CouponType.php` (`percentage`/`fixed`/`free_shipping`) with standard helper set
- [ ] T007 [US1] Write migration `add_status_to_coupon_redemptions_table.php` if T003 confirmed it's missing, and `Modules/Coupon/App/Enums/CouponRedemptionStatus.php`
- [ ] T008 [US1] Create `Modules/Coupon/App/Contracts/{CouponServiceInterface,CouponRepositoryInterface}.php`
- [ ] T009 [US1] Create `Modules/Coupon/App/Repositories/CouponRepository.php` extending `BaseRepository`, tenant-scoped queries
- [ ] T010 [US1] Create `Modules/Coupon/App/Services/CouponService.php` implementing CRUD with per-tenant code-uniqueness enforcement
- [ ] T011 [P] [US1] Create `Modules/Coupon/App/Http/Requests/Admin/Coupon/{Store,Update}CouponRequest.php` with `failedValidation()` override
- [ ] T012 [P] [US1] Create `Modules/Coupon/App/Http/Requests/Tenant/Coupon/{Store,Update}CouponRequest.php` with `failedValidation()` override
- [ ] T013 [P] [US1] Create `Modules/Coupon/App/Http/Controllers/Admin/CouponController.php`
- [ ] T014 [P] [US1] Create `Modules/Coupon/App/Http/Controllers/Tenant/CouponController.php`
- [ ] T015 [US1] Create `Modules/Coupon/App/Http/Resources/{Admin,Tenant}/Coupon/{CouponResource,BaseCouponResource,CouponCollection}.php`
- [ ] T016 [US1] Wire routes in `admin-api.php`/`tenant-api.php`; register bindings in `CouponServiceProvider`
- [ ] T017 [US1] Feature test: per-tenant code uniqueness (same code across tenants allowed, duplicate within a tenant rejected), in `Modules/Coupon/tests/Feature/CouponControllerTest.php` (depends on T004-T016)

**Checkpoint**: US1 complete.

---

## Phase 4: US2 — Coupon Redemption Resolution

**Goal**: A single-call resolver performs full eligibility validation.

- [ ] T018 [US2] Create `Modules/Coupon/App/DTOs/CouponDiscountResult.php` with `eligible`, `discountAmount`, `reasonCode` fields
- [ ] T019 [US2] Create `Modules/Coupon/App/Contracts/CouponPriceResolverInterface.php` — `resolve(string $code, int $tenantId, ?int $userId, array $cartLineItems, Money $subtotal, Money $shippingTotal): CouponDiscountResult`
- [ ] T020 [US2] Implement `Modules/Coupon/App/Services/CouponPriceResolver.php`: active-flag, window, global usage cap, per-user usage cap (via `CouponRedemptionRepository`), minimum order value checks, each producing the correct reason code (per Clarifications)
- [ ] T021 [US2] Implement product/category restriction check in the resolver, batch-loading `coupon_products`/`coupon_categories` for the cart's line items (no N+1)
- [ ] T022 [US2] Bind `CouponPriceResolverInterface` to `CouponPriceResolver` in `CouponServiceProvider`
- [ ] T023 [US2] Feature test: each rejection reason code individually (expired, not_started, usage_limit_reached, per_user_limit_reached, below_minimum_order, product_not_eligible), in `Modules/Coupon/tests/Feature/CouponResolverEligibilityTest.php` (depends on T018-T022)

**Checkpoint**: US2 complete.

---

## Phase 5: US3 — Discount Types

- [ ] T024 [US3] Implement percentage discount computation (capped by `max_discount_amount`) in `CouponPriceResolver`
- [ ] T025 [P] [US3] Implement fixed discount computation (never exceeding subtotal)
- [ ] T026 [P] [US3] Implement free-shipping discount computation (zeroes shipping line only)
- [ ] T027 [US3] Implement stacking: sum multiple stackable coupons' discounts (each respecting its own cap, total never exceeding subtotal); return `not_stackable` reason code for a non-stackable conflict
- [ ] T028 [US3] Feature test: all three discount types + stacking scenarios, in `Modules/Coupon/tests/Feature/CouponDiscountTypeTest.php` (depends on T024-T027)

**Checkpoint**: US3 complete.

---

## Phase 6: US4 — Redemption Lifecycle

- [ ] T029 [US4] Create `Modules/Coupon/App/Repositories/CouponRedemptionRepository.php`
- [ ] T030 [US4] Implement `pending` redemption creation + `used_count` increment on order placement (event listener, mirroring FlashSale's (040) `OrderConfirmed`-adjacent pattern for the `confirmed`/`released` transitions)
- [ ] T031 [US4] Implement `confirmed`/`released` transitions with correct `used_count` accounting (released reverts the count)
- [ ] T032 [US4] Create `Modules/Coupon/App/Http/Controllers/User/CouponController.php`'s `apply` action, wiring the resolver
- [ ] T033 [US4] Feature test: full lifecycle (pending→confirmed and pending→released with count reversion), in `Modules/Coupon/tests/Feature/CouponRedemptionLifecycleTest.php` (depends on T029-T032)

**Checkpoint**: US4 complete.

---

## Phase 7: US5 — Cross-Module Contract Correction

- [ ] T034 [US5] Update `Modules/Pricing/App/Services/Stages/CouponStage.php` to depend on `CouponPriceResolverInterface` instead of importing `Coupon`'s Eloquent models
- [ ] T035 [US5] Remove any remaining `Modules\Coupon\App\Models\*` imports from `Modules/Pricing`
- [ ] T036 [US5] Run `Modules/Pricing/tests` to confirm no regression in coupon-stage price resolution (depends on T034-T035, requires US1-US3 complete)

**Checkpoint**: US5 complete — the Module-First Architecture gap from Pricing's audit (036) is closed.

---

## Phase 8: US7 — RBAC and Response Conventions

- [ ] T037 [US7] Create `Modules/Coupon/config/acl.php` registering `coupons.show/create/update/destroy/export`
- [ ] T038 [P] [US7] Create `Modules/Coupon/config/tenant_acl.php` with the tenant-scoped equivalent keys
- [ ] T039 [US7] Register both configs in `CouponServiceProvider::registerConfig()` (depends on T037-T038)
- [ ] T040 [US7] Wire `permission:`/`tenantPermission:` middleware on all Admin/Tenant routes

**Checkpoint**: US7 complete.

---

## Phase 9: US8 — Test Coverage

- [ ] T041 [P] [US8] Write `Modules/Coupon/tests/Feature/CouponControllerTest.php` covering full Admin/Tenant CRUD (401/403/422/200/201/404) — extends T017's coverage
- [ ] T042 Consolidate all feature tests into a coherent suite; confirm `php artisan test Modules/Coupon` passes end-to-end

**Checkpoint**: US8 complete.

---

## Phase 10: Polish & Cross-Cutting Concerns

- [ ] T043 [P] Run `./vendor/bin/pint` against all new `Modules/Coupon` files and modified `Modules/Pricing` files
- [ ] T044 Run `specs/042-coupon/quickstart.md` scenarios 1–6 end-to-end
- [ ] T045 Update `specs/SPEC-KIT-BACKLOG.md` row for `042-coupon` to `issued` once GitHub issues are created

---

## Dependencies & Execution Order

- **Setup (Phase 1)**: No dependencies.
- **US6 (Phase 2)**: Foundational — must land before US1/US2 build on the corrected schema.
- **US1 (Phase 3)**: Depends on US6.
- **US2 (Phase 4)**: Depends on US1 (needs `CouponRepository`).
- **US3 (Phase 5)**: Depends on US2 (extends the resolver).
- **US4 (Phase 6)**: Depends on US1-US3.
- **US5 (Phase 7)**: Depends on US2-US3 (needs a working resolver to switch Pricing onto).
- **US7 (Phase 8)**: Can proceed in parallel with US1 once routes/controllers exist; sequenced last here for clarity but not a hard blocker.
- **US8 (Phase 9)**: Depends on T002 and all prior test tasks.
- **Polish (Phase 10)**: Depends on all desired stories being complete.

## Implementation Strategy

### MVP First

1. Setup → US6 (schema fix) → US1 (CRUD) → US2 (resolver) → US3 (discount types) — the core coupon-creation-and-redemption path.
2. **STOP and VALIDATE** with quickstart.md scenarios 1–3.
3. US4 (lifecycle) → US5 (Pricing integration fix) — completes the end-to-end checkout flow and closes the audit-flagged architecture gap.
4. **STOP and VALIDATE** with quickstart.md scenarios 5–6.
5. US7/US8 — RBAC and consolidated test coverage.
