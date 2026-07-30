
# Implementation Plan: `034-brand-audit`

## Phase A: Branch & Setup
1. `git checkout -b 034-brand-audit` from clean `master`
2. Set `.specify/feature.json` → `{"feature_directory": "specs/034-brand-audit"}`
3. Add `<testsuite name="Brand"><directory>Modules/Brand/tests</directory></testsuite>` to `phpunit.xml` after Category

## Phase B: Implement

### Commit 1: `fix(brand): dual-scope vendor surface via shared ResolveVendorTenantMiddleware` (REQ-034-001 — CRITICAL)

**Deviation from `tasks.md` T003:** Do NOT create a Brand-local middleware. Reuse `Modules/Vendor\App\Http\Middleware\ResolveVendorTenantMiddleware` (merged in `030-vendor-audit`, commit `c64ccff`). VendorAdmin (031) and Settings (032) already import and mount it; a third copy of a NON-NEGOTIABLE security check is worse than reuse.

**Files changed:**

1. **`Modules/Brand/App/Providers/RouteServiceProvider.php`**
   - Add `declare(strict_types=1)`
   - Add `use Modules\Vendor\App\Http\Middleware\ResolveVendorTenantMiddleware;`
   - `mapVendorApiRoutes()`: add `ResolveVendorTenantMiddleware::class` to middleware array:
     ```php
     Route::prefix('api/vendor')
         ->middleware(['api', ResolveVendorTenantMiddleware::class])
         ->group(module_path($this->name, '/routes/vendor-api.php'));
     ```
   - Add docblock explaining reuse

2. **`Modules/Brand/App/Http/Controllers/Vendor/BrandController.php`**
   - Delete the broken `resolvedTenantId()` method (reads `VendorAdmin.tenant_id` which doesn't exist)
   - Remove `use Illuminate\Support\Facades\Auth;` import (no longer needed)
   - Add lazy `tenantId()` accessor (mirrors Settings' pattern):
     ```php
     protected function tenantId(): ?int
     {
         return (int) request()->input('tenant_id') ?: null;
     }
     ```
   - `index()`: replace `$this->resolvedTenantId()` with `$this->tenantId()`; add null guard (defense-in-depth — middleware should have caught it)
   - `show()`: replace `$this->resolvedTenantId()` with `$this->tenantId()`; add null guard; restructure catch to only catch `ModelNotFoundException`/cross-tenant/inactive as 404, let other errors propagate (also satisfies REQ-034-004 partially)

### Commit 2: `fix(brand): scope sluggable uniqueness per tenant and add 422 validation` (REQ-034-002 — HIGH)

**Approach:** Two layers — sluggable scoping at generation time + FormRequest validation at submit time.

**Files changed:**

1. **`Modules/Brand/App/Models/BrandTranslation.php`**
   - Add `scopeWithUniqueSlugConstraints()` override:
     ```php
     use Illuminate\Database\Eloquent\Builder;
     
     protected function scopeWithUniqueSlugConstraints(
         Builder $query,
         \Illuminate\Database\Eloquent\Model $model,
         string $attribute,
         array $config,
         string $slug
     ): Builder {
         // Scope uniqueness to brands sharing the same tenant
         return $query->whereHas('brand', function (Builder $q) use ($model) {
             $q->where('tenant_id', $model->brand->tenant_id ?? null);
         });
     }
     ```
   - This ensures the sluggable package's `unique => true` only checks within the same tenant. Cross-tenant slugs are allowed. Within-tenant duplicates get suffixed.

2. **`Modules/Brand/App/Http/Requests/Admin/Brand/StoreBrandRequest.php`**
   - Add `withValidator()` that checks for same-tenant slug collision across all submitted locales
   - For each locale with a `name`, derive the candidate slug (using `Str::slug($name, '-', 'en')` to match cocur/slugify default), then query `brand_translations` joined to `brands` checking `(tenant_id, locale, slug)` excluding none (it's a create)
   - Uses `$this->input('tenant_id')` for the tenant scope (Admin submits it on store)
   - Add `'slug-already-taken' => 'The brand slug ":slug" is already used in this tenant for locale ":locale".'` rejection message

3. **`Modules/Brand/App/Http/Requests/Admin/Brand/UpdateBrandRequest.php`**
   - Same `withValidator()` pattern, but resolves tenant from the existing brand record (since `tenant_id` is not in the update body)
   - Exclude the brand being updated from the collision check
   - **Comment noting the rule is effectively dead today** because `onUpdate => false` means sluggable never regenerates slugs on update — if `name` changes, the slug stays unchanged, so the uniqueness check fires but can never conflict with the unchanged persisted slug. Still included for correctness if `onUpdate` ever changes.

4. **`Modules/Brand/App/Http/Requests/Tenant/Brand/StoreBrandRequest.php`**
   - Same pattern, tenant resolved from `Auth::guard('tenant-api')->user()->tenant_id`

5. **`Modules/Brand/App/Http/Requests/Tenant/Brand/UpdateBrandRequest.php`**
   - Same pattern, tenant resolved from the brand being updated

6. **`Modules/Brand/lang/en/app.php`** — add `'slug-already-taken'` key
7. **`Modules/Brand/lang/ar/app.php`** — add `'slug-already-taken'` key

### Commit 3: `refactor(brand): extract BaseBrandResource for four surfaces` (REQ-034-003 — LOW)

Mirror `033-category-audit` pattern exactly.

**Shared fields** (intersection of all four surfaces): `id`, `image_url`, `website_url`, `name`, `slug`, `description`, `sort_order`

**Files changed:**

1. **`Modules/Brand/App/resources/BaseBrandResource.php`** — NEW
   - Namespace `Modules\Brand\App\resources`, extends `JsonResource`
   - `protected function baseFields(): array` with the 7 shared fields
   - Docblock noting the deviation from per-surface `Base{Entity}Resource` precedent

2. **`Modules/Brand/App/resources/Admin/Brand/BrandResource.php`** — refactor to extend `BaseBrandResource`
   - `toArray()`: `array_merge($this->baseFields(), ['tenant_id', 'image', 'is_active', 'updated_at`, `created_at`, `tenant`, `created_by`, `updated_by`, 'translations'])`
   - Add `declare(strict_types=1)` (existing file lacks it)

3. **`Modules/Brand/App/resources/Tenant/Brand/BrandResource.php`** — same pattern
   - Extras: `image`, `is_active`, `updated_at`, `created_at`, `translations`

4. **`Modules/Brand/App/resources/Vendor/Brand/BrandResource.php`** — same pattern
   - Already matches `baseFields()` exactly — no extras needed (just `array_merge($this->baseFields(), [])` or just `return $this->baseFields()`)

5. **`Modules/Brand/App/resources/User/Brand/BrandResource.php`** — same pattern
   - Same as Vendor — already matches `baseFields()` exactly

**Note:** `BrandCollection`, `BrandDropdownCollection`, `BrandDropdownResource` are untouched.

### Commit 4: `fix(brand): stop masking server errors as 404 in vendor show` (REQ-034-004 — LOW)

**File changed:** `Modules/Brand/App/Http/Controllers/Vendor/BrandController.php`

- `show()`: catch only `\Illuminate\Database\Eloquent\ModelNotFoundException` → 404. Let all other exceptions propagate (or catch-all with `report()` + 500). The is_active and cross-tenant checks return 404 explicitly (not exceptions). Same treatment for `index()` — add `report($e)` before the existing 500 response.

### Commit 5: `test(brand): add vendor dual-scoping, slug uniqueness, and CRUD coverage` (REQ-034-005 — MEDIUM)

**No factory needed** — inline fixtures matching `Modules/Settings/tests` precedent (`::create()` directly).

**Files created:**

1. **`Modules/Brand/tests/Feature/BrandVendorDualScopingTest.php`**
   - setUp: create Vendor, VendorRole (all-permissions), VendorAdmin, TenantA, TenantB; approve vendor for TenantA
   - Tests: approved workspace → 200 with brands; missing header → 404; non-numeric → 404; pending/suspended/rejected → 404; no relationship → 404; cross-workspace brand invisible; 404 bodies identical (anti-enumeration)
   - Helper `relate(Tenant $tenant, TenantVendorStatus $status)` and `createBrand(int $tenantId, string $name)`

2. **`Modules/Brand/tests/Feature/BrandSlugUniquenessTest.php`**
   - Tests: same name→slug in same tenant+locale → 422; same name in different tenant → 201 with unsuffixed slug; update name to conflicting slug in same tenant → 422

3. **`Modules/Brand/tests/Feature/BrandControllerTest.php`**
   - Admin CRUD: store (201), show (200), update (200), destroy (200), index (200 pagination), toggleIsActive, export
   - Auth: 401 unauthenticated
   - Validation: 422 missing fields
   - Tenant: store creates for own tenant
   - Toggle scoped

## Phase C: Merge
1. `git push -u origin 034-brand-audit`
2. `git checkout master && git merge --ff-only 034-brand-audit`
3. `git push origin master`

## Phase D: Documentation (on `master`)
1. `documentation/modules/brand.md` — update status, Vendor dual-scoping section, slug scoping, BaseBrandResource, tests
2. `specs/SPEC-KIT-BACKLOG.md` — Brand row `issued` → `merged` with full note (deviation from T003 documented)

## Key Decisions
- **Sluggable scoping via `scopeWithUniqueSlugConstraints`** — confirmed hook exists in v12.0.0 (takes `Builder, Model, string, array, string` → `Builder`). No migration needed. Uses `whereHas('brand', ...)` since translations have no `tenant_id`.
- **Slug derivation in FormRequest** — uses `Str::slug($name, '-')` to approximate cocur/slugify. If the project's `MySlugHelper` does something custom, the validation may disagree with persistence — flagged in final report.
- **No `BrandFactory`** — inline fixtures (`::create()` directly), matching Settings test pattern.
- **`vendorPermission:brands.show` NOT added** — it's declared in `config/vendor_acl.php` but never enforced. Adding it would change live behavior for vendors lacking that permission. Reported; not fixed.

## Stop Conditions / Risks
- If `Str::slug()` disagrees with the project's `MySlugHelper::slug()` for any input, validation and persistence will disagree — test will catch this when eventually run
- Pre-existing duplicate slugs in production could cause the 422 rule to reject legitimate updates on existing records — include audit query in final report
- `onUpdate => false` means the UpdateBrandRequest slug rule is effectively dead — documented in a comment
