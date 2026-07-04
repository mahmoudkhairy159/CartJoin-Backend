---
description: "Task list for Wishlist Module (018) implementation"
---

# Tasks: Wishlist Module (018)

**Input**: Design documents from `/specs/018-wishlist/`

**Prerequisites**: [plan.md](./plan.md) (required), [spec.md](./spec.md) (required), [research.md](./research.md), [data-model.md](./data-model.md), [contracts/api-contracts.md](./contracts/api-contracts.md), [quickstart.md](./quickstart.md)

**Tests**: Not explicitly requested. The platform's test suite is currently empty across modules and Constitution Principle VII frames tests as SHOULD, not MUST. Test tasks are therefore **omitted**; endpoints are nonetheless feature-test-shaped (one HTTP call per action) and the `quickstart.md` curl scenarios serve as the manual validation gate. Add test tasks later if desired.

**Organization**: Tasks are grouped by user story. The two Phase-2 stories (tenant/vendor aggregate reports) are out of scope for this feature per the spec, so only the buyer (P1) stories are implemented here, plus the FlashSale piggyback fix (REQ-018-012).

## Format: `[ID] [P?] [Story] Description`

- **[P]**: Can run in parallel (different files, no dependencies on incomplete tasks)
- **[Story]**: Which user story this task belongs to (e.g., US1, US2, US3)
- Exact file paths are included in every description

## Path Conventions

Module-rooted paths under `Modules/<Module>/`. The Wishlist module is pre-scaffolded; many files exist as stubs and are replaced/extended in place. The Cart module receives **only** a new contract file. The FlashSale module receives a relocated listener + a deleted stray directory.

---

## Phase 1: Setup

**Purpose**: Branch + verify scaffold state. The module folder, migrations, base providers, and models already exist — no new scaffolding.

- [x] T001 Create and checkout feature branch `018-wishlist` from `master`
- [x] T002 Verify existing migrations match the data model: `Modules/Wishlist/Database/migrations/2026_06_20_150000_create_wishlists_table.php` and `..._150100_create_wishlist_items_table.php` (no changes expected — confirm `UNIQUE(tenant_id,user_id)`, `UNIQUE(wishlist_id,variant_id)`, soft-ref `variant_id`, `added_at useCurrent`)

---

## Phase 2: Foundational (Blocking Prerequisites)

**Purpose**: Contracts, repositories, config, lang, model extensions, the Cart port, and the FlashSale fix — all required before any buyer user story ships.

**⚠️ CRITICAL**: No user-story endpoint work begins until this phase is complete.

- [x] T003 [P] Replace `Modules/Wishlist/config/config.php` — add `'max_items' => env('WISHLIST_MAX_ITEMS', 200)` alongside the existing `'name'` key
- [x] T004 [P] Create `Modules/Wishlist/lang/en/app.php` with response messages: `wishlist.items.added`, `wishlist.items.removed`, `wishlist.items.moved-to-cart`, `wishlist.items.limit-reached`, `wishlist.items.not-found`, `wishlist.items.unavailable`, `wishlist.items.already-saved`
- [x] T005 [P] Create `Modules/Wishlist/lang/ar/app.php` with Arabic translations of the same keys in T004
- [x] T006 [P] Create `Modules/Wishlist/App/Contracts/WishlistServiceInterface.php` extending `Modules\BaseModule\App\Contracts\BaseServiceInterface`; declare `getOrCreateForUser(int $userId, int $tenantId): Wishlist`, `list(Wishlist $wishlist): Wishlist`, `addItem(Wishlist $wishlist, int $variantId): WishlistItem`, `removeItem(Wishlist $wishlist, int $variantId): bool`, `moveToCart(Wishlist $wishlist, int $variantId): bool`
- [x] T007 [P] Create `Modules/Wishlist/App/Filters/WishlistItemFilter.php` (extends `EloquentFilter\ModelFilter`) with `wishlistId`, `tenantId`, `variantId` filter methods
- [x] T008 [P] Create `Modules/Wishlist/App/Repositories/WishlistRepository.php` extending `Modules\BaseModule\App\Repositories\CustomBaseRepository`; `model()` returns `Wishlist::class`; `fileFields()` returns `[]`
- [x] T009 [P] Create `Modules/Wishlist/App/Repositories/WishlistItemRepository.php` extending `CustomBaseRepository`; `model()` returns `WishlistItem::class`; `fileFields()` returns `[]`
- [x] T010 Create `Modules/Cart/App/Contracts/CartServiceInterface.php` (new port) with `getOrCreateForUser(int $userId, int $tenantId): Modules\Cart\App\Models\Cart` and `addItem(Cart $cart, int $variantId, int $qty = 1): mixed`. Document that the Cart module ships a concrete binding when implemented (out of scope here). No binding registered in this feature.
- [x] T011 Extend `Modules/Wishlist/App/Models/WishlistItem.php` — add `variant(): BelongsTo` relation to `Modules\Product\App\Models\ProductVariant` via `variant_id` (soft ref), add `modelFilter()` returning `WishlistItemFilter::class`, add `isAvailable(): bool` returning `$this->variant && $this->variant->is_active && $this->variant->product && $this->variant->product->is_active`
- [x] T012 Rewrite `Modules/Wishlist/App/Providers/WishlistServiceProvider.php` to mirror `Modules/FlashSale/App/Providers/FlashSaleServiceProvider.php` (boot: migrations/translations/config/views; register: `EventServiceProvider`, `RouteServiceProvider`, and bind `WishlistServiceInterface → WishlistService`). Register `config/config.php` merge under key `wishlist`.
- [x] T013 [P] FlashSale fix — create `Modules/FlashSale/App/Listeners/BustFlashSaleEndedCache.php` mirroring the existing `BustFlashSaleStartedCache.php`: `handle(FlashSaleEnded $event)` iterates `$event->flashSale->products` with a `// TODO: bust display price cache per variant` comment and a `// TODO: notify subscribed users via push notification` comment
- [x] T014 [P] FlashSale fix — delete the stray directory `Modules/FlashSale/App/Listener/` (singular) and the empty `BustFlashSaleEndedCache.php` inside it. Confirm `Modules/FlashSale/App/Providers/EventServiceProvider.php` already maps `FlashSaleEnded → Modules\FlashSale\App\Listeners\BustFlashSaleEndedCache` (plural) — no provider change needed.

**Checkpoint**: Foundation ready — interfaces, repositories, config, lang, model predicate, Cart port, and FlashSale event wiring all in place. User-story endpoints can now be built.

---

## Phase 3: User Story 1 — Persistent, per-tenant wishlist + list with availability badge (Priority: P1) 🎯 MVP

**Goal**: A buyer can list their wishlist (auto-created per `(tenant, user)`), items survive across sessions, and each item shows an `is_available` badge. Covers spec REQ-018-001, 002, 003, 005, 011 (badge) and the "survive sessions" story.

**Independent Test**: `GET /api/user/v1/wishlist` with `Authorization` + `X-Tenant-Id` returns `200` with `data.items[]`; a second call from a fresh token for the same user+tenant returns the same list; an item whose variant was deactivated shows `is_available: false`.

- [x] T015 [P] [US1] Create `Modules/Wishlist/App/resources/User/Wishlist/WishlistItemResource.php` (extends `JsonResource`) exposing `id`, `variant_id`, `added_at`, `is_available` (computed via `$this->isAvailable()`), and `variant` via `whenLoaded('variant')` (include nested `variant.product` when loaded)
- [x] T016 [P] [US1] Create `Modules/Wishlist/App/resources/User/Wishlist/WishlistResource.php` exposing `id`, `tenant_id`, `user_id`, `items_count` (`whenCounted('items')`), and `items` mapping over `WishlistItemResource`
- [x] T017 [P] [US1] Create `Modules/Wishlist/App/resources/User/Wishlist/WishlistCollection.php` (extends `ResourceCollection`) wrapping `WishlistResource` with the standard `{data, pagination}` envelope used in FlashSale collections
- [x] T018 [US1] Implement `Modules/Wishlist/App/Services/WishlistService.php` — extend `BaseService`, implement `WishlistServiceInterface`; constructor-inject `WishlistRepository`, `WishlistItemRepository`. Implement `getRepository()` → `WishlistRepository`. Implement `getOrCreateForUser($userId, $tenantId)` via `Wishlist::firstOrCreate(['tenant_id'=>$tenantId,'user_id'=>$userId])`. Implement `list(Wishlist $wishlist)` eager-loading `items.variant.product` (+ `items.variant.image` if available) and returning the refreshed `Wishlist`.
- [x] T019 [US1] Replace `Modules/Wishlist/App/Http/Controllers/User/WishlistController.php` — constructor sets `Auth::setDefaultDriver('user-api')`, applies `auth:user-api` middleware, type-hints `WishlistServiceInterface` + `ApiResponseTrait`. Resolve tenant from `X-Tenant-Id` header (fallback `tenant_id` query) and user from `Auth::guard('user-api')->id()`. Implement `index()`: `getOrCreateForUser` → `list` → respond with `WishlistResource`. Missing/invalid tenant → 422.
- [x] T020 [US1] Replace `Modules/Wishlist/routes/user-api.php` — under `v1` prefix + `auth:user-api` middleware, `GET wishlist` → `index` named `user-api.wishlist.index` (remove the scaffolded `apiResource`).

**Checkpoint**: User Story 1 functional. A buyer sees their persistent, per-tenant wishlist with availability badges.

---

## Phase 4: User Story 2 — Idempotent add with item cap (Priority: P1)

**Goal**: A buyer can add a variant; re-adding is 200-idempotent; the 201st distinct add (default cap 200) is rejected. Covers spec REQ-018-004, 007, 010.

**Independent Test**: `POST /api/user/v1/wishlist/items {variant_id}` → `201`; same request again → `200`, still one row; at cap (set `WISHLIST_MAX_ITEMS=2`) a third distinct variant → `422` limit-reached.

- [x] T021 [P] [US2] Create `Modules/Wishlist/App/Http/Requests/User/Wishlist/StoreWishlistItemRequest.php` extending `BaseFormRequest` with rules `variant_id => ['required','integer','exists:product_variants,id']`
- [x] T022 [US2] Implement `WishlistService::addItem(Wishlist $wishlist, int $variantId): WishlistItem` — idempotent: if `WishlistItem::where('wishlist_id',$wishlist->id)->where('variant_id',$variantId)->exists()`, return the existing item (caller returns 200). Else enforce cap: if `count() >= config('wishlist.max_items', 200)` throw an Exception with `__('wishlist::app.wishlist.items.limit-reached')`. Else create via repository with `tenant_id = $wishlist->tenant_id`.
- [x] T023 [US2] Add `store(StoreWishlistItemRequest $request)` to `WishlistController` — resolve wishlist (`getOrCreateForUser`), call `addItem`; if the returned item pre-existed (detect via a flag/exception), respond `200` with `WishlistItemResource` + `already-saved` message, else `201` with `added` message. Wrap exceptions → `errorResponse`.
- [x] T024 [US2] Add route `POST wishlist/items` → `store` named `user-api.wishlist.items.store` in `Modules/Wishlist/routes/user-api.php`.

**Checkpoint**: Idempotent add + cap enforcement functional.

---

## Phase 5: User Story 3 — Remove item (Priority: P1)

**Goal**: A buyer can remove a saved variant; removing one not saved returns 404. Covers spec REQ-018-006.

**Independent Test**: `DELETE /api/user/v1/wishlist/items/{variantId}` → `200`; repeat → `404`.

- [x] T025 [US3] Implement `WishlistService::removeItem(Wishlist $wishlist, int $variantId): bool` — find `WishlistItem` by `(wishlist_id, variant_id)`; if missing throw Exception with `not-found` message; else delete and return true.
- [x] T026 [US3] Add `destroy(int $variantId)` to `WishlistController` — resolve wishlist, call `removeItem`; on success `messageResponse(removed, true, 200)`; on not-found `errorResponse([], not-found, 404)`.
- [x] T027 [US3] Add route `DELETE wishlist/items/{variantId}` → `destroy` named `user-api.wishlist.items.destroy` in `Modules/Wishlist/routes/user-api.php`.

**Checkpoint**: Remove functional; wrong-tenant/owner → 404 (tenant scoping in service + resolved wishlist).

---

## Phase 6: User Story 4 — Move to cart (qty = 1, unavailable rejected) (Priority: P1)

**Goal**: A buyer can move a saved variant into their cart (qty 1); unavailable variants are rejected and stay in the wishlist. Covers spec REQ-018-008, 009 and the move-side of REQ-018-011.

**Independent Test (with a Cart binding)**: `POST /api/user/v1/wishlist/items/{variantId}/move-to-cart` → `200`, item removed from next list call, present in cart. On an unavailable variant → `422`, item stays. **Without a Cart binding (current state)**: container resolution error — documented, item preserved.

- [x] T028 [US4] Add `Modules\Cart\App\Contracts\CartServiceInterface` to `WishlistService`'s constructor injection (import from T010). Update `WishlistServiceProvider` if explicit contextual binding is needed (otherwise Laravel auto-resolves the interface when Cart ships a binding).
- [x] T029 [US4] Implement `WishlistService::moveToCart(Wishlist $wishlist, int $variantId): bool` — locate the `WishlistItem`; if missing throw `not-found`. If `! $item->isAvailable()` throw Exception with `unavailable` message. Call `$this->cartService->getOrCreateForUser($wishlist->user_id, $wishlist->tenant_id)`, then `addItem($cart, $variantId, 1)`. On success, delete the wishlist item and return true. Let Cart-layer exceptions propagate (message forwarded).
- [x] T030 [US4] Add `moveToCart(int $variantId)` to `WishlistController` — resolve wishlist, call `moveToCart`; on success `messageResponse(moved-to-cart, true, 200)`; on not-found `404`; on unavailable / Cart failure `422` with forwarded message.
- [x] T031 [US4] Add route `POST wishlist/items/{variantId}/move-to-cart` → `moveToCart` named `user-api.wishlist.items.move-to-cart` in `Modules/Wishlist/routes/user-api.php`.

**Checkpoint**: Move-to-cart functional (modulo the Cart binding documented in the spec).

> **Note on US5 (unavailable badge / kept items):** the availability badge is delivered by US1's resource (`is_available`, backed by the foundational `isAvailable()` predicate from T011), and unavailable-item rejection on move is delivered by US4 (T029). No separate US5 phase is needed — it is intentionally distributed across US1 and US4 to avoid editing the same files twice.

---

## Phase 7: Polish & Cross-Cutting Concerns

**Purpose**: Code style, validation sweep, and the quickstart gate.

- [x] T032 [P] Run `./vendor/bin/pint` on all touched files (`Modules/Wishlist/**`, `Modules/Cart/App/Contracts/CartServiceInterface.php`, `Modules/FlashSale/App/Listeners/BustFlashSaleEndedCache.php`)
- [x] T033 Run `php artisan route:list --path=api/user/v1/wishlist` and confirm all four routes are registered with correct names and `auth:user-api` middleware
- [x] T034 Run `php artisan config:clear && php artisan cache:clear` then verify `config('wishlist.max_items') === 200` (and honors `WISHLIST_MAX_ITEMS`)
- [x] T035 Execute the `specs/018-wishlist/quickstart.md` validation scenarios 1–4, 6, 7, 8 (scenario 5 is expected to fail at Cart resolution until Cart ships a binding) and record results
- [x] T036 Confirm the FlashSale event wiring: in `php artisan tinker`, dispatch `event(new \Modules\FlashSale\App\Events\FlashSaleEnded($activeFlashSale))` and verify no "Class not found" error; confirm `Modules/FlashSale/App/Listener/` no longer exists

---

## Dependencies & Execution Order

### Phase Dependencies

- **Setup (Phase 1)**: no dependencies — start immediately.
- **Foundational (Phase 2)**: depends on Setup; **BLOCKS** all user stories.
- **User Stories (Phases 3–6)**: each depends on Foundational. US1 (list) should complete before US2/US3/US4 because the controller, service class, routes file, and resources are first created in US1 — later stories *extend* those same files. So US1 is sequential-first; US2/US3/US4 extend US1's files one phase at a time.
- **Polish (Phase 7)**: depends on all user stories complete.

### Within-Phase Order

- Resources (independent files) before the service that consumes them.
- Service before controller; controller before routes.

### Parallel Opportunities

- **Phase 2**: T003–T009 and T013–T014 are all `[P]` (distinct new files). T010, T011, T012 are sequential (interface/port → model → provider).
- **Phase 3 (US1)**: T015, T016, T017 (three resource files) run in parallel before T018 (service) → T019 (controller) → T020 (routes).
- **Phase 4–6**: each adds one request/service-method/controller-method/route to the files created in US1; within a phase the request class `[P]` runs parallel to the service method, then controller, then route.

### Cross-File Conflict Notes

- `WishlistService.php`, `WishlistController.php`, and `routes/user-api.php` are created in US1 and extended in US2/US3/US4 — do those phases sequentially, not in parallel, to avoid edit conflicts.
- `WishlistItem.php` is edited once in Foundational (T011) and not again.

---

## Implementation Strategy

### MVP First (User Story 1)

1. Phase 1 (Setup) → Phase 2 (Foundational) → Phase 3 (US1).
2. **STOP and VALIDATE**: run quickstart scenarios 1, 2(second call), 4, 6.
3. The persistent, per-tenant, badged wishlist is demoable end-to-end without Cart.

### Incremental Delivery

4. Phase 4 (US2 add + cap) → validate idempotency + cap (scenario 3, 7).
5. Phase 5 (US3 remove) → validate scenario (remove + 404).
6. Phase 6 (US4 move-to-cart) → validate scenario 5 (documented Cart-resolution failure is acceptable).
7. Phase 7 (Polish) → full quickstart sweep + FlashSale fix verification.

### Out-of-Scope Reminders

- Cart module **implementation** is not built here (only the `CartServiceInterface` port).
- Tenant/Vendor aggregate wishlist reports (Phase 2 of the spec) are not built here.
- Back-in-stock / price-drop notifications, guest merge, shared wishlists are not built here.

---

## Notes

- `[P]` tasks = different files, no dependencies.
- `[Story]` label maps each task to its user story.
- Commit after each task or logical group; the phases map naturally to commits.
- Tenant isolation: every buyer endpoint resolves tenant from the `X-Tenant-Id` header and user from the guard — never from the body. Cross-tenant/owner access returns **404**.
- The "tinyInteger + backed enum" rule introduces **no enum** for Wishlist in MVP (no status field); it is honored wherever a status field is later added.

---

## Phase 8: Convergence

**Purpose**: Close gaps surfaced by `/speckit-converge` assessing the implemented code against spec.md, plan.md, and the constitution.

- [x] T037 Add explicit `where('tenant_id', $wishlist->tenant_id)` defense-in-depth scoping to all `WishlistItem` queries in `Modules/Wishlist/App/Services/WishlistService.php` (addItem, removeItem, moveToCart, and the list eager-load) per Constitution Principle I / spec Tenant Isolation Rules (partial)
- [x] T038 Eager-load `items.variant.image` alongside `items.variant.product` in `WishlistService::list()` and surface the variant media/image in `Modules/Wishlist/App/resources/User/Wishlist/WishlistItemResource.php` so the list returns each variant with its product **and** media per REQ-018-005 (partial)
- [x] T039 Replace the localized-string `str_contains` not-found detection in `WishlistController::moveToCart()` with a locale-independent mechanism (custom exception class or exception code) so 404-vs-422 classification doesn't break under a different locale per REQ-018-008 (partial)
- [x] T040 Wrap the cap-check + insert in `WishlistService::addItem()` in a DB transaction (or document the soft-cap behavior) to close the concurrent-overshoot race per REQ-018-004 (partial)
