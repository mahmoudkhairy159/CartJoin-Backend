# FlashSale Module — Post-Audit Business Gap Review & Fixes

## Summary of Findings

Three categories of issues found across 47 PHP files, 5 test files, and 5 documentation files:

### CRITICAL (Business Logic Bugs)
1. **Admin state-machine bypass** — `Admin/UpdateFlashSaleRequest` allows `status` field → `handleUpdate()` writes it directly via `BaseService::updateOne()`, bypassing all transition guards in `FlashSaleService::activate()/end()/cancel()`. Admin can `PUT {"status":2}` from any state.
2. **Unenforced business rule: `sale_price < regular_price`** — Documented in 3 files (`business-rules.md`, `flash-sale.md`, `08-promotions-coupons.md`), enforced in 0. The `StoreFlashSaleProductRequest` validates `sale_price` as only `numeric|min:0`.
3. **Unenforced business rule: one active flash sale per variant** — Nothing prevents enrolling the same variant in two overlapping ACTIVE sales. The resolver's `.first()` is non-deterministic.

### MEDIUM (Structural & Correctness)
4. **Missing `tenant_id` stripping in `FlashSaleService::createOne()`** — Brand/Product/Banner all override `createOne()` to `unset($data['tenant_id'])` and stamp from guard (defense-in-depth). FlashSale delegates to `BaseService` without stripping; stamping is done only in the controller.
5. **Missing `tenant_id` stripping in `FlashSaleService::updateOne()`** — Same issue on update path. `handleUpdate()` passes `validated()` directly to `updateOne()` with no stripping. (Note: Brand has the same gap — not unique to FlashSale, but should be fixed here.)
6. **`FlashSaleProductController::store()` returns 422 for ownership failures** — `requireTenantOwnership()` throws → caught as 422. Should be 404 (anti-enumeration), matching `destroy()` and `index()`.
7. **Double query in Tenant `FlashSaleController`** — `activate()/end()/cancel()` fetch via `findOneById()` then `requireTenantOwnership()` fetches again.
8. **Double query in Tenant `FlashSaleProductController`** — `store()` fetches flashSale at line 52 then `requireTenantOwnership()` fetches it again at line 79.
9. **Missing `declare(strict_types=1)`** on `EventServiceProvider.php` and `FlashSaleServiceProvider.php`.

### LOW (Code Quality & Optimization)
10. **`FlashSaleProduct.is_active` not cast to boolean** in model `$casts`.
11. **Missing `variant()` relationship** on `FlashSaleProduct` — forces raw `DB::table()` in `addProduct()`.
12. **Test URIs mismatched** — All 10 tenant-surface test URIs in `FlashSaleControllerTest.php` and `FlashSaleTenantScopingTest.php` have an erroneous extra `/flash-sale` segment; product enrollment tests use flat query-param URIs instead of nested RESTful paths.

---

## Implementation Plan

### T1: Remove `status` from Admin UpdateFlashSaleRequest [CRITICAL]
**File:** `Modules/FlashSale/App/Http/Requests/Admin/FlashSale/UpdateFlashSaleRequest.php`
- Remove the `'status' => [...]` validation rule entirely.
- Admin status changes should go through dedicated service methods (if admin transition endpoints are ever added) or a future admin-only service wrapper. Today, admin `PUT` is for metadata only (name, description, schedule, image).
- Add `updated_by` morph fields handling if the admin update should track who changed it (follows `TracksUserActionsTrait` pattern already on the model).

### T2: Enforce `sale_price < regular_price` business rule [CRITICAL]
**File:** `Modules/FlashSale/App/Http/Requests/Tenant/FlashSaleProduct/StoreFlashSaleProductRequest.php`
- Add a `withValidator()` closure that looks up the variant's current price from `product_variants` (via `DB::table` or the Price module) and adds a `lt` rule comparing `sale_price` to the variant's regular price.
- If the variant has no price record, skip the comparison (validated separately).
- Return a clear 422 message: _"Flash sale price must be lower than the variant's regular price."_

### T3: Prevent overlapping active flash sales per variant [CRITICAL]
**File:** `Modules/FlashSale/App/Services/FlashSaleProductService.php`
- In `addProduct()`, after the cross-tenant check, query for an existing ACTIVE flash sale product for the same `variant_id` + `tenant_id` that has an active parent flash sale (`whereHas('flashSale', fn => where('status', ACTIVE))`).
- If found, throw a validation exception: _"This variant is already enrolled in an active flash sale."_
- This is a service-level invariant (not just FormRequest) because the flash sale may have been activated between the request and the insert.

### T4: Add `tenant_id` stripping to `FlashSaleService::createOne()` and `updateOne()` [MEDIUM]
**File:** `Modules/FlashSale/App/Services/FlashSaleService.php`
- Override `createOne(array $data): Model` matching Brand/Banner pattern:
  - If `currentGuardIsAdmin()` → pass through (admin is cross-tenant).
  - Otherwise: `unset($data['tenant_id'])`, stamp from `resolvedTenantId()`, throw if null.
- Override `updateOne(array $data, int $id): bool`:
  - Always `unset($data['tenant_id'])` for non-admin guards (tenant_id must never change after creation).
  - Admin can change tenant_id (cross-tenant management).
- **Remove** `$data['tenant_id'] = $this->resolvedTenantId()` from Tenant FlashSaleController::store() — the service now handles it.
- Add helper methods `currentGuardIsAdmin()` and `resolvedTenantId()` (same as BrandService).

### T5: Fix `FlashSaleProductController::store()` error response [MEDIUM]
**File:** `Modules/FlashSale/App/Http/Controllers/Tenant/FlashSaleProductController.php`
- Split the catch block in `store()` into two paths:
  - Ownership failure (from `requireTenantOwnership`): return 404 with `__('basemodule::app.not-found')`.
  - Other exceptions: return 422 with the error message.
- Simplest approach: catch ownership check before the service call, or throw a typed exception from `requireTenantOwnership` that can be distinguished.

### T6: Eliminate double queries in Tenant controllers [MEDIUM]
**File:** `Modules/FlashSale/App/Http/Controllers/Tenant/FlashSaleController.php`
- In `activate()`, `end()`, `cancel()`: remove the `findOneById()` call. Pass the id to `requireTenantOwnership()`, which already fetches the record. Then use the fetched record for the transition call.
- Refactor `requireTenantOwnership()` to return the `FlashSale` model instead of void.

**File:** `Modules/FlashSale/App/Http/Controllers/Tenant/FlashSaleProductController.php`
- In `store()`: remove the `findOneById()` call at line 52. Let `requireTenantOwnership()` fetch it. Refactor `requireTenantOwnership()` to return the FlashSale model.

### T7: Add `declare(strict_types=1)` to provider files [MEDIUM]
**Files:**
- `Modules/FlashSale/App/Providers/EventServiceProvider.php`
- `Modules/FlashSale/App/Providers/FlashSaleServiceProvider.php`

### T8: Add `is_active` boolean cast to `FlashSaleProduct` [LOW]
**File:** `Modules/FlashSale/App/Models/FlashSaleProduct.php`
- Add `'is_active' => 'boolean'` to `$casts`.

### T9: Add `variant()` relationship to `FlashSaleProduct` [LOW]
**File:** `Modules/FlashSale/App/Models/FlashSaleProduct.php`
- Add `public function variant(): BelongsTo { return $this->belongsTo(ProductVariant::class, 'variant_id'); }`
- **File:** `Modules/FlashSale/App/Services/FlashSaleProductService.php`
- Replace raw `DB::table('product_variants')` query in `addProduct()` with `$flashSaleProduct->variant()->exists()` / `variant->tenant_id` lookups.
- Note: `ProductVariant` may not be importable if Product module isn't loaded — use a string class reference.

### T10: Fix all test URIs [LOW]
**Files:**
- `Modules/FlashSale/tests/Feature/FlashSaleControllerTest.php`
- `Modules/FlashSale/tests/Feature/FlashSaleTenantScopingTest.php`
- Fix all tenant CRUD URIs: `/api/tenant/v1/flash-sale/flash-sales` → `/api/tenant/v1/flash-sales`
- Fix product enrollment URIs: `/api/tenant/v1/flash-sale/flash-sale-products?flashSaleId={id}` → `/api/tenant/v1/flash-sales/{id}/products`

### T11: Run pint on all modified files [LOW]
- `./vendor/bin/pint` on all touched files.

### T12: Validation gates [LOW]
- Verify `status` no longer in Admin UpdateFlashSaleRequest rules.
- Verify no `tenant_id` from request body reaches DB.
- Verify test URIs match route definitions.
- Verify pint clean.

---

## Out of Scope (by design)
- **No schema changes** (no new migrations for indexes/FKs — that's a separate spec)
- **No Order/Cart/Pricing module edits**
- **No vendor surface expansion**
- **No repository interface additions**
- **No test execution** (human override)
- **No `documentation/api-reference.md` updates** (that's a separate doc-task)
- **No `documentation/business-rules.md` enforcement edits** (those docs are input, not output)

## Commit Style
Conventional commits on `master` (no branch — these are post-merge hardening fixes):
- `fix(flash-sale): remove status from admin update to enforce state machine`
- `feat(flash-sale): enforce sale-price-lt-regular-price business rule`
- `feat(flash-sale): prevent overlapping active flash sales per variant`
- `fix(flash-sale): strip tenant_id in service layer for defense-in-depth`
- `fix(flash-sale): return 404 for ownership failures in product store`
- `refactor(flash-sale): eliminate double queries in tenant controllers`
- `style(flash-sale): add strict_types and boolean cast`
- `refactor(flash-sale): add variant relationship and fix test URIs`