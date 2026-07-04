# Implementation Plan: Wishlist Module (018)

**Branch**: `018-wishlist` | **Date**: 2026-07-04 | **Spec**: [spec.md](./spec.md)

**Input**: Feature specification from `/specs/018-wishlist/spec.md`

## Summary

Build the user-surface Wishlist module so each authenticated buyer gets one
persistent saved-products list per tenant storefront, with idempotent add,
remove, list (eager-loaded), and move-to-cart. Wishlist consumes a new Cart
**port interface** owned by the Cart module (Cart implementation stays out of
scope). Tenant context is resolved from the `X-Tenant-Id` header on the
`user-api` surface. A configurable 200-item cap is enforced. As an in-scope
piggyback, repair the broken FlashSale `FlashSaleEnded` listener (wrong dir,
empty body) so the event binding resolves.

The module follows the existing layering (`Controller → ServiceInterface →
Service → Repository → Model`), reusing `BaseController`, `BaseService`,
`CustomBaseRepository`, `BaseFormRequest`, `ApiResponseTrait`, and
`eloquentfilter` exactly as the FlashSale/TenantAdmin modules do.

## Technical Context

**Language/Version**: PHP 8.2+ / Laravel 12

**Primary Dependencies**:
- `nwidart/laravel-modules` (module isolation)
- `php-open-source-saver/jwt-auth` (`auth:user-api` guard)
- `prettus/repository` (`CustomBaseRepository` base)
- `tucker-eric/eloquentfilter` (`WishlistFilter`, `WishlistItemFilter`)
- `astrotomic/laravel-translatable` — **not used** by Wishlist (no translatable content)
- `Modules\BaseModule` (`BaseController`, `BaseService`, `BaseFormRequest`, `CustomBaseRepository`)
- `Modules\Product\App\Models\ProductVariant` (soft-ref target + availability check)
- `Modules\Tenant\App\Models\Tenant`, `Modules\User\App\Models\User` (FKs)

**Storage**: MySQL (single shared DB). Two existing tables — `wishlists`,
`wishlist_items` — already match the spec schema (verified: unique
`(tenant_id,user_id)`, unique `(wishlist_id,variant_id)`, `variant_id` soft-ref
no FK, `added_at useCurrent`, no `updated_at` on items). **No migration changes
required for Wishlist.**

**Testing**: PHPUnit via `php artisan test` (NOT Pest). Test directories exist
(`tests/Feature`, `tests/Unit`); suite currently empty across modules — tests
are SHOULD, not MUST, but endpoints will be feature-test-shaped.

**Target Platform**: Linux server (same as platform).

**Project Type**: Modular monolith web service (one new module + one port
interface in an existing module + one bug fix in an existing module).

**Performance Goals**:
- List endpoint must avoid N+1 — eager-load `items.variant.product` (+ media) in
  one query.
- Wishlist resolution is upsert (`firstOrCreate`) on `(tenant_id, user_id)`.

**Constraints**:
- Tenant isolation absolute: `tenant_id` from header only, never body.
- Wrong-tenant/owner access → **404, not 403**.
- Item cap default **200**, configurable.

**Scale/Scope**: ~20 new files in `Modules/Wishlist`, 1 new interface in
`Modules/Cart`, 1 listener relocated/implemented in `Modules/FlashSale`.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

| Principle | Status | Evidence |
|---|---|---|
| **I. Tenant Isolation Non-Negotiable** | ✅ PASS | `tenant_id` sourced from `X-Tenant-Id` header (resolved context), never body. All queries explicitly `where('tenant_id', ...)`. Wrong-tenant → 404. Module written so a future `BelongsToTenant` global scope (Feature 001) drops in without rewrite. |
| **II. Module-First Architecture** | ✅ PASS | All code in `Modules/Wishlist`. Layering `Controller → WishlistServiceInterface → WishlistService → WishlistRepository → Model`. Service bound via `$this->app->bind()` in `WishlistServiceProvider`. Repository extends `CustomBaseRepository` (which extends `Prettus\Repository\Eloquent\BaseRepository`). |
| **III. Convention Over Innovation** | ✅ PASS | `ApiResponseTrait` for all responses; `BaseFormRequest` with `failedValidation()` → 422 envelope; Resources at `resources/User/<Entity>/...`; `eloquentfilter` via `modelFilter()` + `Filters/`. No translatable content (correctly *not* using Astrotomic). |
| **IV. Layered Guards and RBAC** | ✅ PASS | User surface only (`auth:user-api`); the wishlist is buyer-private so no RBAC *keys* are needed (the buyer always operates on their own list) — ACL config files therefore intentionally **not** shipped for Wishlist (tenant/admin/vendor surfaces are Phase 2). Guard still enforced on every route. Consistent with the spec's actor table. |
| **V. Migration Discipline** | ✅ PASS | No new migrations — existing `wishlists`/`wishlist_items` tables already conform (verified schema). FlashSale fix touches no schema. |
| **VI. API Surface Consistency** | ✅ PASS | Routes under `api/user/v1/wishlist...` with `user-api.wishlist.<action>` names. |
| **VII. Observability and Testability** | ✅ PASS | Public service methods feature-test-shaped. No long-running work (no jobs/exports). |

**Verdict**: No non-negotiable violations. No Complexity Tracking entries needed.

## Project Structure

### Documentation (this feature)

```text
specs/018-wishlist/
├── plan.md              # this file
├── research.md          # Phase 0 output
├── data-model.md        # Phase 1 output
├── quickstart.md        # Phase 1 output
├── contracts/
│   └── api-contracts.md # Phase 1 output (HTTP + Cart port)
└── tasks.md             # NOT created by /speckit-plan (created by /speckit-tasks)
```

### Source Code (repository root)

```text
Modules/Wishlist/
├── App/
│   ├── Contracts/
│   │   └── WishlistServiceInterface.php          # NEW — extends BaseServiceInterface
│   ├── Http/
│   │   ├── Controllers/User/
│   │   │   └── WishlistController.php            # REPLACE stub — user-api surface
│   │   └── Requests/User/Wishlist/
│   │       └── StoreWishlistItemRequest.php      # NEW { variant_id }
│   ├── Models/
│   │   ├── Wishlist.php                          # EXISTS — minor tweak only
│   │   └── WishlistItem.php                      # EXISTS — add variant() relation + isAvailable()
│   ├── Filters/
│   │   ├── WishlistFilter.php                    # EXISTS
│   │   └── WishlistItemFilter.php                # NEW
│   ├── Repositories/
│   │   ├── WishlistRepository.php                # NEW — extends CustomBaseRepository
│   │   └── WishlistItemRepository.php            # NEW — extends CustomBaseRepository
│   ├── Services/
│   │   └── WishlistService.php                   # NEW — extends BaseService, implements interface
│   ├── resources/User/Wishlist/
│   │   ├── WishlistResource.php                  # NEW — wishlist + items[+variant+product+media]
│   │   ├── WishlistCollection.php                # NEW
│   │   └── WishlistItemResource.php              # NEW — single item shape with is_available badge
│   └── Providers/
│       ├── WishlistServiceProvider.php           # EXISTS — rewrite to FlashSale-style + service binding
│       ├── RouteServiceProvider.php              # EXISTS — keep
│       └── EventServiceProvider.php              # EXISTS — keep (no events)
├── config/
│   └── config.php                                # REPLACE — add 'max_items' => 200
├── lang/
│   ├── en/app.php                                # NEW — response messages
│   └── ar/app.php                                # NEW — Arabic messages
├── routes/
│   ├── user-api.php                              # REPLACE stub — documented endpoints
│   ├── admin-api.php                             # keep stub (Phase 2)
│   ├── tenant-api.php                            # keep stub (Phase 2)
│   └── vendor-api.php                            # keep stub (Phase 2)
└── Database/
    ├── migrations/                               # EXISTING — no changes
    └── Seeders/WishlistDatabaseSeeder.php        # EXISTS — leave empty

Modules/Cart/                                       # PORT INTERFACE ONLY (impl out of scope)
├── App/
│   ├── Contracts/
│   │   └── CartServiceInterface.php                # NEW port — getOrCreateForUser + addItem
│   └── Models/
│       └── Cart.php                                # EXISTS — referenced as return type
└── (no service impl, no migration, no routes — all out of scope)

Modules/FlashSale/                                  # BUG FIX
├── App/
│   ├── Listeners/
│   │   ├── BustFlashSaleStartedCache.php           # EXISTS — unchanged
│   │   └── BustFlashSaleEndedCache.php             # NEW (correct location) — mirror Started
│   └── Listener/                                   # DELETE stray (singular) dir + empty file
└── (EventServiceProvider already references the plural path — no change needed)
```

**Structure Decision**: Single-module structure — all Wishlist code under
`Modules/Wishlist/` per Principle II. The Cart port lives in
`Modules/Cart/App/Contracts/` because the interface is *owned* by Cart (Wishlist
depends on the abstraction, not the implementation), matching the spec
clarification (REQ-018-009). The FlashSale fix is a localized repair inside
`Modules/FlashSale/`.

## Complexity Tracking

No violations to justify. Table intentionally empty.

| Violation | Why Needed | Simpler Alternative Rejected Because |
|-----------|------------|-------------------------------------|
| — | — | — |
