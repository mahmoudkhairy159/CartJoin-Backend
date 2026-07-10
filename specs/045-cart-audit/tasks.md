# Tasks: Cart Module — Compliance Audit

**Input**: Design documents from `/specs/045-cart-audit/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — Constitution Principle VII (currently zero coverage); this module carries a High-severity Principle I fix.

**Organization**: US1 = Tenant-Context Error Handling (HIGH), US2 = Cross-Tenant Catalog Integrity (HIGH), US3 = Stock-Integrity at Checkout (HIGH), US4 = Cart Size Limit (MEDIUM), US5 = Strict-Types Hygiene (MEDIUM).

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [ ] T001 Confirm current branch is `045-cart-audit` and working tree is clean (`git status`)
- [ ] T002 Add `Modules/Cart/tests` test suite entry to `phpunit.xml` (currently absent — confirmed via `grep -n "Cart" phpunit.xml`)

---

## Phase 2: US1 — Tenant-Context Error Handling (HIGH)

**Goal**: A missing/unresolvable `X-Tenant-Id` on any Cart endpoint returns the standard error envelope, never a raw framework exception.

- [ ] T003 [US1] In `Modules/Cart/App/Http/Controllers/User/CartController.php::store()`, add a `$tenantId === null` guard (mirroring the module's own `index()`/`update()`/`destroy()` pattern) immediately after resolving `$tenantId`, returning a 422 via `errorResponse()` before calling `resolveCart()`
- [ ] T004 [P] [US1] Same guard in `CartController::applyCoupon()`
- [ ] T005 [P] [US1] Same guard in `CartController::removeCoupon()`
- [ ] T006 [P] [US1] Same guard in `CartController::shippingEstimate()`
- [ ] T007 [US1] Feature test: missing `X-Tenant-Id` on `store`/`applyCoupon`/`removeCoupon`/`shippingEstimate` returns 422 (not 500), in `Modules/Cart/tests/Feature/CartControllerTest.php` (depends on T003–T006)

**Checkpoint**: US1 complete — no endpoint can raise an uncaught `TypeError` from a missing tenant header.

---

## Phase 3: US2 — Cross-Tenant Catalog Integrity (HIGH)

**Goal**: A cart can never accept, price, or pass pre-checkout validation for a variant whose product belongs to a different tenant.

- [ ] T008 [US2] In `Modules/Cart/App/Services/CartService.php::addItem()`, load the variant with its product and compare `variant->product->tenant_id` to `$cart->tenant_id`; throw `CartItemNotFoundException` when they don't match or either record is missing, before the existing stock-clamp/insert logic
- [ ] T009 [US2] In `Modules/Cart/App/Models/CartItem.php::isAvailable()`, extend the boolean chain to also require `$this->variant->product->tenant_id === $this->tenant_id` (depends on T008 for consistent semantics, but is independently editable)
- [ ] T010 [P] [US2] In `CartItem::issues()`, add a cross-tenant-class issue code alongside the existing `variant-deleted`/`variant-inactive`/`product-inactive` codes (depends on T009)
- [ ] T011 [US2] Update `CartController::store()`'s catch block to map `CartItemNotFoundException` to a 404 response (mirrors the existing `update()`/`destroy()` catch pattern) (depends on T008)
- [ ] T012 [US2] Feature test: adding a variant from a different tenant's product returns 404, in `Modules/Cart/tests/Feature/CartTenantIsolationTest.php` (depends on T008, T011)
- [ ] T013 [P] [US2] Feature test: a seeded legacy cross-tenant `CartItem` appears in `GET /cart` with the cross-tenant issue code present, in the same test file (depends on T009, T010)

**Checkpoint**: US2 complete — the High-severity Principle I gap is closed.

---

## Phase 4: US3 — Stock-Integrity at Checkout (HIGH)

**Goal**: `validate()` blocks checkout when any line's quantity exceeds current available stock, without mutating the line.

- [ ] T014 [US3] In `Modules/Cart/App/Models/CartItem.php::issues()`, call `InventoryServiceInterface::getBalance($this->variant_id, $this->tenant_id)` (resolve via the container, matching `CartService`'s existing injection) and append an `insufficient-stock` issue code when `quantity > available`; no mutation of `$this->quantity`
- [ ] T015 [US3] Confirm `CartService::validate()` requires no change beyond T014 — it already iterates `issues()` per item (verify via a quick read, no edit expected)
- [ ] T016 [US3] Feature test: a cart line with quantity exceeding available stock is reported by `validate()`/`GET /cart` with `insufficient-stock`, and the line's quantity is unchanged after the check, in `Modules/Cart/tests/Feature/CartStockIntegrityTest.php` (depends on T014)

**Checkpoint**: US3 complete — the documented "cannot checkout if quantity > available stock" rule now has a real enforcement point.

---

## Phase 5: US4 — Cart Size Limit (MEDIUM)

- [ ] T017 [US4] In `CartService::addItem()`, before creating a genuinely new line (not a quantity bump on an existing variant), count current distinct `cart_items` rows for the cart and throw when at `config('cart.max_items', 50)`, mirroring Wishlist's `addItem()` cap-check pattern
- [ ] T018 [US4] Feature test: adding a `max_items + 1`th distinct variant is rejected with 422 and the cart's line count is unchanged, in `Modules/Cart/tests/Feature/CartStockIntegrityTest.php` (depends on T017)

**Checkpoint**: US4 complete.

---

## Phase 6: US5 — Strict-Types Hygiene (MEDIUM)

- [ ] T019 [P] [US5] Add `declare(strict_types=1);` to `Modules/Cart/App/Providers/CartServiceProvider.php`
- [ ] T020 [P] [US5] Add `declare(strict_types=1);` to `Modules/Cart/App/Providers/RouteServiceProvider.php`
- [ ] T021 [P] [US5] Add `declare(strict_types=1);` to `Modules/Cart/App/Providers/EventServiceProvider.php`
- [ ] T022 [US5] Verify with `grep -L "declare(strict_types=1);" Modules/Cart/App/Providers/*.php` returning empty output (depends on T019–T021)

**Checkpoint**: US5 complete.

---

## Phase 7: Polish & Cross-Cutting Concerns

- [ ] T023 [P] Run `./vendor/bin/pint` against all modified/new `Modules/Cart` files
- [ ] T024 Run `specs/045-cart-audit/quickstart.md` scenarios 1–5 end-to-end
- [ ] T025 Correct the stale "Scaffolded — stubs" status banner and the guest-cart/Business-Feature-Brief internal inconsistency in `documentation/modules/cart.md`
- [ ] T026 Update `specs/SPEC-KIT-BACKLOG.md` row for `045-cart-audit` to `issued` once GitHub issues are created

---

## Dependencies & Execution Order

- **Setup (Phase 1)**: No dependencies.
- **US1 (Phase 2)**: No dependency on other stories — smallest, highest-value fix; lands first.
- **US2 (Phase 3)**: Independent of US1, but T009–T013 depend on T008 within the story.
- **US3 (Phase 4)**: Independent of US1/US2; shares the `issues()` method touched by US2 (T009/T010), so should land after US2 to avoid merge friction, not due to a hard technical dependency.
- **US4 (Phase 5)**: Independent — touches only `addItem()`'s cap-check, additive to US2's changes in the same method.
- **US5 (Phase 6)**: Fully independent — can run in parallel with any story once Setup is done.
- **Polish (Phase 7)**: Depends on all desired stories being complete.

## Implementation Strategy

### MVP First

1. Setup → US1 (tenant-context error handling) — smallest diff, immediately stops a live 500-on-missing-header bug affecting 4 of 7 endpoints.
2. **STOP and VALIDATE** with quickstart.md scenario 1.
3. US2 (cross-tenant catalog integrity) — the Principle I fix; validate with quickstart.md scenario 2.
4. US3 (stock-integrity) — closes the documented-but-unenforced business rule; validate with quickstart.md scenario 3.
5. US4/US5 — Medium severity, can proceed in parallel with each other or after US1–US3.
