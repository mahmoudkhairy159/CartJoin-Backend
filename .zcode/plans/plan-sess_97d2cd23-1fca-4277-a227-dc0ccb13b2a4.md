# Category Detail Page — "Products" Tab (mirror of Brand)

## Context

The vendor brand detail page now has an Overview + Products tab pair (products of the brand, vendor-scoped). The user wants the same treatment for the **Category detail page** (`/categories/:id`): a Products tab listing the products attached to that category. The category detail page currently shows only a summary card and no tabs.

**Endpoint (no new route):** reuse `GET /api/vendor/v1/product/products?categoryId=X` — `Vendor\ProductController::indexFilters()` already whitelists `categoryId` and forces `tenantId` + `vendorId` server-side, exactly like `brandId`. Permission `vendor.products.show` unchanged.

**One backend nuance (verified):** `ProductFilter::categoryId` is pivot-based — `whereHas('categories')` over `product_category` (`product_id`, `category_id`, `is_primary`), not a column. The `whereHas` subquery also runs Category's `ActiveScope` under the vendor guard, so only active categories match.

**Component strategy:** instead of duplicating the brand tab, **generalize** `BrandProductsTabComponent` into a single `ScopedProductsTabComponent` (products feature) driven by `scopeKey: 'brandId' | 'categoryId'` + `scopeId` inputs. Columns, sort, actions, create button, badges, and list engine are identical for both scopes; only the pinned filter key differs. The brand page is rewired to the same component (behavior unchanged — re-verified after).

---

## Backend (tests only — no production code change)

**New file:** `Modules/Product/tests/Feature/CategoryProductsVendorIsolationTest.php` — mirrors `BrandProductsVendorIsolationTest.php` with pivot fixtures:

- `createCategory(tenantId, name)`: `Category::create(['tenant_id', 'is_active' => 1])` + `CategoryTranslation::create([..., 'slug' => \Str::slug($name).'-'.$category->id])` (translation model is Sluggable; explicit slug matches the brand fixture pattern).
- `createProduct(..., ?int $categoryId)`: as in the brand test, then `$product->categories()->attach($categoryId)` when provided. Categories must be active (ActiveScope applies inside `whereHas` under vendor-api).

Tests:
1. `categoryId` filter returns only that category's products (product attached to another category excluded).
2. Search narrows within the category.
3. **Cross-tenant `categoryId` → 200 with empty `data`** (core acceptance criterion), also with `search`.
4. Same-tenant, other vendor's product of the same category → invisible.
5. Cross-tenant product attached to the same category id → invisible (tenant predicate independent of the filter).

Run (covered by plan approval, same as the brand round): `php artisan test Modules/Product/tests/Feature/CategoryProductsVendorIsolationTest.php`, then `php artisan test Modules/Product/tests`, then `./vendor/bin/pint --test <file>`.

---

## Frontend (vendor dashboard)

### 1. Generalize the tab component

**Rename/rework** `src/app/features/products/pages/brand-products-tab/*` → `src/app/features/products/pages/scoped-products-tab/scoped-products-tab.component.*`:

- `scopeKey = input.required<'brandId' | 'categoryId'>()` and `scopeId = input.required<number>()`.
- `filterSpec = computed(...)` picks `BRAND_PRODUCT_FILTER_SPEC` or `CATEGORY_PRODUCT_FILTER_SPEC`; the `ListPageController` is typed over `ProductFilters` with one internal cast on the spec (runtime URL parsing iterates only the spec's own keys, so the pinned key never appears in URL/filter bar).
- `fixedFilters` getter returns `{ [scopeKey]: scopeId }` (unchanged override-on-every-request semantics).
- Template/SCSS unchanged except neutral test ids (`scoped-products-empty`, `scoped-product-row-menu-*`).

**`product-filters.model.ts`:** add `ScopedProductScopeKey`, `CategoryProductFilters = Omit<ProductFilters, 'categoryId'>`, `CATEGORY_PRODUCT_FILTER_SPEC` (brandId/status/type); rename `BRAND_PRODUCTS_SORTABLE_COLUMNS` → `SCOPED_PRODUCTS_SORTABLE_COLUMNS`.

**`product-views.ts`:** rename `brandProductColumns` → `scopedProductColumns` (same ID/Name/SKU/Brand/Type/Status/Created/Actions set — Brand stays useful on category pages), `brandProductFilters` → `scopedProductFilters(i18n, sources, scopeKey)` (drops the scope key's entity filter), `brandProductSortDefinition` → `scopedProductSortDefinition`; update doc comments to cover both scopes.

**`brand-detail.component.ts/.html`:** rewire imports/binding to the generic component (`scopeKey="brandId" [scopeId]="record.id"`) — behavior identical.

### 2. Category detail page gains tabs

**Modify** `src/app/features/categories/pages/category-detail/category-detail.component.ts/.html` — mirror the brand page exactly:

- Imports: `DetailTabsComponent`/`DetailTabContentDirective`/`DetailTabDescriptor`, `ScopedProductsTabComponent`, `PRODUCT_PERMISSIONS`, `CATEGORY_PRODUCT_FILTER_SPEC` (keep `EntityLinkComponent` — the parent link stays).
- `detailTabs`: overview (`categories.detail.tabs.overview`, ri-information-line) + products (`categories.detail.tabs.products`, ri-shopping-bag-3-line, `permission: PRODUCT_PERMISSIONS.show`).
- Template: keep the NG8011 double-`@if` structure; move the `app-entity-card` summary into `<ng-template appDetailTabContent="overview">`; add `<ng-template appDetailTabContent="products"><app-scoped-products-tab scopeKey="categoryId" [scopeId]="record.id" /></ng-template>`; pass `[filterSpecs]="[categoryProductFilterSpec]"`.

No route changes; `/categories/:id` stays ungated like `/brands` (Category module ships no vendor ACL — the products data itself is gated by `vendor.products.show` on the tab and endpoint).

### 3. i18n — `public/i18n/en.json` + `ar.json`

Add `categories.detail.tabs.overview` ("Overview" / "نظرة عامة") and `categories.detail.tabs.products` ("Products" / "المنتجات") inside `categories.detail` after `"summary"` (both files, ~line 3054). No new column keys (all `products.columns.*` exist).

---

## Permission checks

Same set as brand: endpoint `vendorPermission:vendor.products.show` (existing); tab visibility `vendor.products.show`; create button `vendor.products.create`; edit `vendor.products.update`; submit `vendor.products.submit` + DRAFT gate; `tenantId`/`vendorId` forced server-side; category scope pinned via `fixedFilters` (un-widenable via URL).

## Verification

1. Backend: run the new category isolation test file + full Product module suite + Pint.
2. Frontend: `bun run build`.
3. Browser (localhost:4200, vendor demo login): open a category with products (via Categories list) — Overview + Products tabs render; `?tab=products` URL sync survives reload/deep-link; "Products (N)" count; correct columns (no Tenant); badges; pagination; search + Filters (brand/status/type) work; row actions gated. **Re-verify `/brands/1` still works identically** after the component generalization. Confirm via performance entries that requests carry `categoryId=<id>&brandId`-free scope.

## Files changed

- Backend: `Modules/Product/tests/Feature/CategoryProductsVendorIsolationTest.php` (new)
- Frontend: `scoped-products-tab/*` (replaces `brand-products-tab/*`), `product-filters.model.ts`, `product-views.ts`, `brand-detail.component.ts/.html`, `category-detail.component.ts/.html`, `public/i18n/en.json`, `public/i18n/ar.json`