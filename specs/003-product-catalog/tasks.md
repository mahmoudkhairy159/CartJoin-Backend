# Tasks: Product Catalog (003)

**Input**: `specs/003-product-catalog/{plan,research,data-model}.md`, `contracts/api-contracts.md`.
**Tests**: PHPUnit feature tests included (constitution Principle VII).
**Organization**: Grouped by user story; `[P]` = parallelizable.

## Phase 1: Setup

- [x] T001 Switch `.specify/feature.json` to `specs/003-product-catalog`
- [x] T002 Generate `plan.md`, `research.md`, `data-model.md`, `quickstart.md`, `contracts/`, `tasks.md`

## Phase 2: Foundational (data layer) — BLOCKS all stories

- [ ] T003 Rewrite `…_create_products_table`: type/status/weight_unit → unsignedTinyInteger; add UNIQUE(tenant_id,sku) and UNIQUE(tenant_id,slug)
- [ ] T004 [P] Rewrite `…_create_attribute_groups_table` (add tenant_id FK + name) and `…_create_attributes_table` (add tenant_id, name, type→tinyInt, timestamps)
- [ ] T005 [P] Rewrite `…_create_attribute_values_table` (add label, value) and `…_create_product_images_table` (rename image→path, add alt_text)
- [ ] T006 Delete the three stray `*_translations` migrations for attributes (models are not translatable)
- [ ] T007 [P] Create `…_create_product_variants_table` (NEW) and `…_create_product_variant_attributes_table` (NEW pivot)
- [ ] T008 [P] Create Enums: `ProductType`, `ProductStatus`, `WeightUnit`, `AttributeType` in `App/Enums/`
- [ ] T009 Update `Product` model: brand()/vendor()/variants() relations, enum casts, TracksUserActionsTrait, scopePublished(), isPublishable()
- [ ] T010 [P] Update `ProductImage` (path/alt_text/variant()), `Attribute` (cast type), `AttributeGroup`/`AttributeValue` fillable
- [ ] T011 Create `ProductVariant` model (relations to product, attributeValues pivot, image, casts, FILES_DIRECTORY)

## Phase 3: US1 — Tenant admin product CRUD + publish (P1) 🎯 MVP

- [ ] T012 `ProductRepository` (model(), fileFields, countForExport, listForDropdown, sku/slug exists checks)
- [ ] T013 [P] `ProductImageRepository`, `ProductVariantRepository`, `AttributeRepository`, `AttributeGroupRepository`, `AttributeValueRepository`
- [ ] T014 Update `ProductFilter` (add minPrice/maxPrice/sort/inStock), verify other filters
- [ ] T015 `ProductServiceInterface` (extends BaseServiceInterface + publish/unpublish) and `ProductService` (tenant_id stamping, sync categories, translations, publish/unpublish, transactions)
- [ ] T016 [P] `ProductMediaServiceInterface`+impl (upload/reorder/delete), `AttributeServiceInterface`+impl, `AttributeGroupServiceInterface`+impl, `AttributeValueServiceInterface`+impl
- [ ] T017 Tenant Form Requests: StoreProductRequest, UpdateProductRequest (per-locale translations, per-tenant SKU/slug uniqueness, brand/category existence)
- [ ] T018 [P] Tenant Attribute/AttributeGroup/AttributeValue Store/Update requests
- [ ] T019 Tenant Resources: ProductResource+Collection, ProductImageResource, AttributeResource+Collection, AttributeGroupResource+Collection, AttributeValueResource
- [ ] T020 Tenant Controllers: ProductController (CRUD+publish/unpublish+import/export+dropdown), AttributeController, AttributeGroupController, AttributeValueController
- [ ] T021 Tenant routes (admin-api.php / tenant-api.php) + ACL config (acl.php, tenant_acl.php) + lang/{en,ar}/app.php
- [ ] T022 Rewrite `ProductServiceProvider`: registerServices() bindings + registerConfig() ACL merge
- [ ] T023 [US1] Feature test: tenant create simple product + publish + storefront visibility

## Phase 4: US2 — Variants & media (P1)

- [ ] T024 `ProductVariantServiceInterface`+impl: generate (cartesian product), updateVariant, deleteVariant; SKU format {TENANT_CODE}-{PRODUCT_SKU}-{suffix}
- [ ] T025 Tenant/Vendor variant generate/update Form Requests + ProductVariantResource
- [ ] T026 Tenant Controllers: ProductVariantController, ProductImageController
- [ ] T027 Tenant routes for variants/images/reorder
- [ ] T028 `ProductObserver`: auto-create default variant for SIMPLE products; dispatch ProductPublished/ProductUnpublished events on transitions
- [ ] T029 [US2] Feature test: variable product → generate 6 variants → edit each price

## Phase 5: US3 — Vendor surface, dual-scoped (P2)

- [ ] T030 Vendor Controllers: ProductController (CRUD dual-scoped vendor_id+tenant_id, submitForReview), ProductVariantController, ProductImageController
- [ ] T031 Vendor Form Requests (vendor_id forced from auth, submit-for-review validation)
- [ ] T032 Vendor Resources (ProductResource+Collection, variant/image)
- [ ] T033 Vendor routes (vendor-api.php) + `config/vendor_acl.php` (vendor.products.*)
- [ ] T034 [US3] Feature test: vendor dual-scoping returns 404 for other vendors' products

## Phase 6: US4 — Admin moderation surface (P2)

- [ ] T035 Admin Controller: ProductController (cross-tenant index/show, takedown destroy)
- [ ] T036 Admin Form Request (tenant_id from body for cross-tenant moderation), Admin Resource
- [ ] T037 Admin routes (admin-api.php)
- [ ] T038 [US4] Feature test: admin cross-tenant list + takedown

## Phase 7: US5 — Storefront + import/export (P2)

- [ ] T039 User-surface ProductController (published-only index with storefront filters+sort; show by slug with variants+images+resolved price); REPLACE the Blade-view stub
- [ ] T040 User Resource (safe field exposure only) + user routes (user-api.php)
- [ ] T041 `ProductsExport extends BaseExportFile` (query/headings/map)
- [ ] T042 `ImportProductsJob` (queued, imports queue, chunk 500, replace-on-duplicate-SKU) + `ProductService::import()`
- [ ] T043 [US5] Feature test: storefront filter (published-only rules) + import replace-on-duplicate

## Phase 8: Polish

- [ ] T044 Update AGENTS.md plan reference between SPECKIT markers
- [ ] T045 [P] Documentation: update `documentation/modules/product.md` status, roadmap checkin
- [ ] T046 Run `php artisan config:clear`, `php artisan migrate`, `./vendor/bin/pint`, `php artisan test`
- [ ] T047 Run quickstart.md validation scenarios

## Dependencies & Execution Order

- Phase 2 (foundational) BLOCKS all stories.
- US1 (Phase 3) blocks US2 (variants need a product) and US5 (storefront needs publishable products).
- US3 (vendor) depends on US1 services; can run parallel to US4 after US1.
- US4 (admin) depends on US1 services only.
- US5 (storefront + import/export) depends on US1 + US2.
- Within each story: Models → Repositories → Services → Requests → Resources → Controllers → Routes.
