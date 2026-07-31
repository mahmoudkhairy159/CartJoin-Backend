# Faqs Module — Business Logic & Pattern Alignment Fixes

**Branch**: `faqs-business-fixes` from `master`  
**Workflow**: Direct implementation (no spec-kit)  
**Scope**: All 7 identified gaps  
**Tests**: Write tests but do NOT execute (per standing human direction)

---

## Gap 1 (MEDIUM): Collection resource uses `BaseFaqResource` instead of `FaqResource`

**Problem**: All 8 collections (Admin/Tenant/User/Vendor × Faq/FaqCategory) use `BaseFaqResource::collection()` in their `toArray()`. This means list endpoints omit fields that `FaqResource` adds (e.g. `translations`, `created_by`, `updated_by` on Admin). Brand uses `BrandResource::collection()`.

**Fix**: Change `'data' => BaseFaqResource::collection(...)` → `'data' => FaqResource::collection(...)` (and `FaqCategoryResource::collection(...)`) in all 8 collection files.

**Files** (8):
- `Modules/Faqs/App/resources/{Admin,Tenant,User,Vendor}/Faq/FaqCollection.php`
- `Modules/Faqs/App/resources/{Admin,Tenant,User,Vendor}/FaqCategory/FaqCategoryCollection.php`

---

## Gap 2 (MEDIUM): `requireTenantOwnership` uses unscoped lookup

**Problem**: Tenant controllers call `findOneById()` (unscoped) then compare `tenant_id` in PHP. If the record doesn't exist, `ModelNotFoundException` is thrown with the real ID — leaking existence information. Category has evolved to use `findOneByIdForTenant()` which adds `WHERE tenant_id = ?` at SQL level, making cross-tenant access indistinguishable from not-found.

**Fix**:
1. Add `findOneByIdForTenant()` to both `FaqRepository` and `FaqCategoryRepository` (mirroring `CategoryRepository`).
2. Add the method to both service interfaces + implementations.
3. Update `requireTenantOwnership()` in all 4 Tenant controllers to call the new method.
4. Also scope `toggleIsActive()` in the repositories to accept optional `$tenantId` (mirroring Category's pattern).

**Files** (10):
- `Modules/Faqs/App/Repositories/FaqRepository.php` — add `findOneByIdForTenant()`
- `Modules/Faqs/App/Repositories/FaqCategoryRepository.php` — add `findOneByIdForTenant()`
- `Modules/Faqs/App/Contracts/FaqServiceInterface.php` — add `findOneByIdForTenant()`
- `Modules/Faqs/App/Contracts/FaqCategoryServiceInterface.php` — add `findOneByIdForTenant()`
- `Modules/Faqs/App/Services/FaqService.php` — implement `findOneByIdForTenant()`
- `Modules/Faqs/App/Services/FaqCategoryService.php` — implement `findOneByIdForTenant()`
- `Modules/Faqs/App/Repositories/FaqRepository.php` — scope `toggleIsActive(int $id, ?int $tenantId = null)`
- `Modules/Faqs/App/Repositories/FaqCategoryRepository.php` — scope `toggleIsActive(int $id, ?int $tenantId = null)`
- `Modules/Faqs/App/Http/Controllers/Tenant/FaqController.php` — update `requireTenantOwnership()` + `toggleIsActive()`
- `Modules/Faqs/App/Http/Controllers/Tenant/FaqCategoryController.php` — update `requireTenantOwnership()` + `toggleIsActive()`

---

## Gap 3 (MEDIUM — KEEP AS-IS, no change)

`resolvedTenantId()` correctly excludes `vendor-api` per the 039 audit. **No action needed.** Brand/Category have the pre-existing rollout bug, not Faqs.

---

## Gap 4 (LOW-MEDIUM): 8 per-surface BaseResource files → shared module-level base

**Problem**: There are 8 separate `BaseFaqResource`/`BaseFaqCategoryResource` files (4 surfaces × 2 entities) that are near-duplicates. Brand uses ONE shared `BaseBrandResource` at the module root. However, the Faqs surfaces DO have legitimate field differences (Admin includes `tenant_id`, User/Vendor omit `sort_order`/`is_active`/timestamps).

**Fix**: Consolidate to a single shared `BaseFaqResource` and `BaseFaqCategoryResource` at the module root, using `$this->when()` or `$request->route()->prefix()` to conditionally include surface-specific fields. If this proves fragile, an alternative is to keep per-surface files but extract the common fields into a shared trait/helper — however, the simpler approach is:
1. Create `Modules/Faqs/App/resources/BaseFaqResource.php` (module root) with all common fields + conditional surface-specific fields via `$this->when()`.
2. Create `Modules/Faqs/App/resources/BaseFaqCategoryResource.php` (module root).
3. Make per-surface `FaqResource`/`FaqCategoryResource` extend the shared base instead of `JsonResource` directly.
4. Delete the 8 per-surface `BaseFaq*Resource.php` files.
5. Update collection files to reference the surface-specific `FaqResource` (from Gap 1 fix).

**Files**: ~16 touched/deleted (8 deleted, 2 new, 8 updated imports)

---

## Gap 5 (LOW): Missing `updateOne` tenant_id immutability override

**Problem**: Neither `FaqService` nor `FaqCategoryService` override `updateOne()` to strip client-supplied `tenant_id` on scoped guards. Category does this as defense-in-depth. Currently the controller's `requireTenantOwnership()` prevents abuse, but the service layer should also enforce it.

**Fix**: Add `updateOne()` override in both services that unsets `tenant_id` when `currentGuardIsAdmin()` is false.

**Files** (2):
- `Modules/Faqs/App/Services/FaqService.php`
- `Modules/Faqs/App/Services/FaqCategoryService.php`

---

## Gap 6 (LOW): Slug uniqueness validation in FaqCategory requests

**Problem**: No `withValidator()` slug uniqueness check in Tenant/Admin FaqCategory Store/Update requests. However, the `FaqCategoryTranslation` uses `Sluggable` with `source: ['name', 'id']` (includes PK), and the DB has `UNIQUE(faq_category_id, locale, slug)`. The PK inclusion makes collisions structurally impossible on create. On update, the sluggable package handles uniqueness resolution.

**Fix**: This is actually NOT a gap — the `Sluggable` trait with `['name', 'id']` source and the DB unique constraint handle this. **No action needed.** Document as verified-safe.

---

## Gap 7 (LOW): Missing `declare(strict_types=1)` on all 26 resource files + ServiceProvider

**Problem**: All 26 resource files and the ServiceProvider lack `declare(strict_types=1)`, violating the project-wide convention. AGENTS.md mandates strict types on all PHP files.

**Fix**: Add `declare(strict_types=1);` after the opening `<?php` tag in all 26 resource files and the ServiceProvider.

**Files** (27):
- All 26 files under `Modules/Faqs/App/resources/`
- `Modules/Faqs/App/Providers/FaqsServiceProvider.php`

---

## Commit plan (conventional commits, small and focused)

1. `fix(faqs): use surface-specific resource in collections` (Gap 1 — 8 files)
2. `fix(faqs): scope tenant ownership lookup at repository level` (Gap 2 — 10 files)
3. `refactor(faqs): consolidate per-surface base resources to shared module root` (Gap 4 — ~16 files)
4. `fix(faqs): strip tenant_id on scoped-guard updateOne` (Gap 5 — 2 files)
5. `style(faqs): add strict_types to resources and service provider` (Gap 7 — 27 files)
6. `test(faqs): cover scoped ownership, updateOne strip, collection fields` (tests only, never run)

## Validation gates (no test execution)

- `./vendor/bin/pint --dirty`
- `grep -rn "BaseFaqResource::collection" Modules/Faqs/App/resources/` → zero hits (all replaced with FaqResource)
- `grep -rn "findOneById(" Modules/Faqs/App/Http/Controllers/Tenant/` → zero hits in requireTenantOwnership (all use findOneByIdForTenant)
- `grep -rL "declare(strict_types=1)" Modules/Faqs/App/resources/` → zero hits
- `grep -rn "vendor-api" Modules/Faqs/App/Services/` → vendor-api still excluded (no regression)
- All new PHP files have `declare(strict_types=1);`
- `prompt.md` not committed