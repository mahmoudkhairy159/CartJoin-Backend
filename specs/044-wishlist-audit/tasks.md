# Tasks: Wishlist Module — Compliance Audit

**Input**: Design documents from `/specs/044-wishlist-audit/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — Constitution Principle VII (currently zero coverage); this module carries a High-severity Principle I fix.

**Organization**: US1 = Tenant-Context Error Handling (HIGH), US2 = Cross-Tenant Catalog Integrity (HIGH), US3 = Strict-Types Hygiene (MEDIUM).

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [ ] T001 Confirm current branch is `044-wishlist-audit` and working tree is clean (`git status`)
- [ ] T002 Add `Modules/Wishlist/tests` test suite entry to `phpunit.xml` (currently absent — confirmed via `grep -n "Wishlist" phpunit.xml`)

---

## Phase 2: US1 — Tenant-Context Error Handling (HIGH)

**Goal**: A missing/unresolvable `X-Tenant-Id` on any Wishlist endpoint returns
the standard error envelope, never a raw framework exception.

- [ ] T003 [US1] In `Modules/Wishlist/App/Http/Controllers/User/WishlistController.php::store()`, add a `$tenantId === null` guard (mirroring `Cart\CartController`'s pattern) immediately after resolving `$tenantId`, returning a 422 via `errorResponse()` before calling `resolveWishlist()`
- [ ] T004 [P] [US1] Same guard in `WishlistController::destroy()`
- [ ] T005 [P] [US1] Same guard in `WishlistController::moveToCart()`
- [ ] T006 [US1] Feature test: missing `X-Tenant-Id` on `store`/`destroy`/`moveToCart` returns 422 (not 500), in `Modules/Wishlist/tests/Feature/WishlistControllerTest.php` (depends on T003–T005)

**Checkpoint**: US1 complete — no endpoint can raise an uncaught `TypeError` from a missing tenant header.

---

## Phase 3: US2 — Cross-Tenant Catalog Integrity (HIGH)

**Goal**: A wishlist can never accept, list-as-available, or move-to-cart a
variant whose product belongs to a different tenant.

- [ ] T007 [US2] In `Modules/Wishlist/App/Services/WishlistService.php::addItem()`, load the variant with its product (`ProductVariant::with('product')->find($variantId)`) and compare `variant->product->tenant_id` to `$wishlist->tenant_id`; throw `WishlistItemNotFoundException` when they don't match or either record is missing, before the existing cap-check/insert logic
- [ ] T008 [US2] In `Modules/Wishlist/App/Models/WishlistItem.php::isAvailable()`, extend the boolean chain to also require `$this->variant->product->tenant_id === $this->tenant_id` (depends on T007 for consistent semantics, but is independently editable)
- [ ] T009 [US2] Update `WishlistController::store()` to map `WishlistItemNotFoundException` to a 404 response (mirrors the existing `destroy()`/`moveToCart()` catch pattern) (depends on T007)
- [ ] T010 [US2] Feature test: adding a variant from a different tenant's product returns 404, in `Modules/Wishlist/tests/Feature/WishlistTenantIsolationTest.php` (depends on T007, T009)
- [ ] T011 [P] [US2] Feature test: a seeded legacy cross-tenant `WishlistItem` appears in `GET /wishlist` with `is_available: false`, and `move-to-cart` on it returns 422 "unavailable", in the same test file (depends on T008)

**Checkpoint**: US2 complete — the High-severity Principle I gap is closed.

---

## Phase 4: US3 — Strict-Types Hygiene (MEDIUM)

- [ ] T012 [P] [US3] Add `declare(strict_types=1);` to `Modules/Wishlist/App/Providers/WishlistServiceProvider.php`
- [ ] T013 [P] [US3] Add `declare(strict_types=1);` to `Modules/Wishlist/App/Providers/RouteServiceProvider.php`
- [ ] T014 [P] [US3] Add `declare(strict_types=1);` to `Modules/Wishlist/App/Providers/EventServiceProvider.php`
- [ ] T015 [US3] Verify with `grep -L "declare(strict_types=1);" Modules/Wishlist/App/Providers/*.php` returning empty output (depends on T012–T014)

**Checkpoint**: US3 complete.

---

## Phase 5: Polish & Cross-Cutting Concerns

- [ ] T016 [P] Run `./vendor/bin/pint` against all modified/new `Modules/Wishlist` files
- [ ] T017 Run `specs/044-wishlist-audit/quickstart.md` scenarios 1–4 end-to-end
- [ ] T018 Correct the stale "Scaffolded — stubs" status banner in `documentation/modules/wishlist.md` to reflect the module's actual implemented state
- [ ] T019 Update `specs/SPEC-KIT-BACKLOG.md` row for `044-wishlist-audit` to `issued` once GitHub issues are created

---

## Dependencies & Execution Order

- **Setup (Phase 1)**: No dependencies.
- **US1 (Phase 2)**: No dependency on other stories — smallest, highest-value fix; lands first.
- **US2 (Phase 3)**: Independent of US1 (different files), but T009 depends on T007 within the story.
- **US3 (Phase 4)**: Fully independent — can run in parallel with US1/US2.
- **Polish (Phase 5)**: Depends on all desired stories being complete.

## Implementation Strategy

### MVP First

1. Setup → US1 (tenant-context error handling) — smallest diff, immediately stops a live 500-on-missing-header bug.
2. **STOP and VALIDATE** with quickstart.md scenario 1.
3. US2 (cross-tenant catalog integrity) — the Principle I fix; validate with quickstart.md scenario 2.
4. US3 — Medium severity, can proceed in parallel with either story once Setup is done.
