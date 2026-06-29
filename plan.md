# Vendor Module — Feature Implementation Plan

## Context

This is a Laravel 12 modular monolith multitenant e-commerce marketplace. The `Modules/Vendor/`
module already has the data layer for two new features (`vendor_documents`, `vendor_payout_accounts`)
— migrations, models, and EloquentFilters exist — but **no service/repository/controller/request/resource/route/ACL
layers**. A third feature (`TenantVendor`) is fully built but the audit found real gaps (missing ACL key,
no status guard-rails, `notes` silently dropped, loose commission validation, a method-signature mismatch).

This plan delivers the missing layers for Features 1 & 2 by cloning the established `Vendor`/`TenantVendor`
patterns, and closes the audited gaps in Feature 3. The goal: three production-ready, guard-isolated,
ACL-gated feature flows that obey the module's non-negotiable invariants (three JWT guards never mixed;
vendor/tenant isolation from auth context returning **404** on cross-scope; `Controller → ServiceInterface →
Service → Repository → Model` layering; `ApiResponseTrait` + Form Requests + API Resources everywhere).

### Confirmed decisions (from user)
1. **TenantVendor `store`** — add an **admin-only** `POST /tenant-vendors` (onboard vendor onto tenant).
2. **Status guard-rails** — add a transition state-machine; invalid transitions return **422** (both surfaces).
3. **`external_account_reference`** — **masked in list** resources, **full on single show** (and on tenant read-only).
4. **Incidental TenantVendor fixes** — include all: persist `notes` on transitions, tighten commission validation, reconcile `listByTenantId` signature.

### Key reference files (clone these patterns)
- Controller base: `Modules/BaseModule/App/Http/Controllers/BaseController.php` (`handleIndex/Show/Store/Update/Destroy`, `messageResponse`, `handleNotFoundException`, `internalServerErrorResponse`). Note: `handleNotFoundException` matches the literal substring `"not found"` — services must throw `__('basemodule::app.not-found')`.
- FormRequest base: `Modules/BaseModule/App/Http/Requests/BaseFormRequest.php` (already overrides `failedValidation()` → 422; just extend it).
- Repository base: `Modules/BaseModule/App/Repositories/CustomBaseRepository.php` (`getAll/getOneById/createOne/updateOne/deleteOne`, `fileFields()` map).
- Reference CRUD: `Vendor` stack (`Admin/VendorController`, `VendorService`, `VendorRepository`, `Admin/Vendor/StoreVendorRequest`, `Admin/Vendor/VendorResource` + `VendorCollection`).
- Reference status-machine surface: `TenantVendorService` + `Admin|Tenant/TenantVendorController`.
- File uploads: `App\Traits\UploadFileTrait` (`uploadFile`, `getFileUrl`, `deleteFile`, `resolveUploadedOrPresignedFile`). `VendorDocument::FILES_DIRECTORY = 'vendor-documents'` already set, with `url` appended attribute.
- ACL: `Modules/Vendor/config/acl.php` (groups `vendors` sort 53, `tenant-vendors` sort 54). Provider merges it via `mergeConfigFrom(...,'acl')`.
- Service bindings: `Modules/Vendor/App/Providers/VendorServiceProvider::registerServices()`.

> Path note: directory on disk is `Modules/Vendor/App/resources/...` (lowercase `resources`); namespace is `Modules\Vendor\App\resources\...`. Match the existing casing exactly.

---

## Feature 1 — `vendor_documents`

### Current State
| Layer | Exists? |
|---|---|
| Migration `2026_06_20_040700_create_vendor_documents_table.php` | ✅ |
| Model `VendorDocument` (UploadFileTrait, `FILES_DIRECTORY='vendor-documents'`, `url` append, `vendor()` relation) | ✅ |
| Filter `VendorDocumentFilter` (vendorId, type, status, dateRange) | ✅ |
| Vendor↔documents relation (`Vendor::documents()`) | ✅ |
| ServiceInterface / Service / Repository | ❌ |
| Controllers (Admin, Vendor) | ❌ |
| Requests / Resources / Routes / ACL | ❌ |
| Enum for `type` | ❌ |

### Gaps
- No service stack, controllers, requests, resources, routes, ACL.
- No allowed-`type` whitelist. `status` must be admin-only (vendor cannot set it).
- Vendor surface must force-scope to `Auth::guard('vendor-api')->user()->vendor_id` (404 cross-vendor).
- File upload of `path` to `vendor-documents` + cleanup on delete.

### Files to Create / Modify (ordered)
| # | Path | Surface | Purpose |
|---|---|---|---|
| 1 | `App/Enums/VendorDocumentType.php` | shared | Backed string enum: `trade_license, tax_certificate, bank_statement, identity_document, other`. `values()` helper for validation. (Optionally `VendorDocumentStatus` enum: `pending, approved, rejected`.) |
| 2 | `App/Contracts/VendorDocumentServiceInterface.php` | shared | Extends `BaseServiceInterface`; adds `approve(int $id)`, `reject(int $id)`, vendor-scoped `findOneByVendorId(int $vendorId,int $id,array $with=[])`, `listByVendorId(...)`, `createForVendor(array $data,int $vendorId)`. |
| 3 | `App/Repositories/VendorDocumentRepository.php` | shared | Extends `CustomBaseRepository`; `model()=VendorDocument::class`; `fileFields()=[]` (upload handled in service); `findOneByVendorId()` + `listByVendorId()` force-scoping `where('vendor_id',...)` (clone `TenantVendorRepository`). |
| 4 | `App/Services/VendorDocumentService.php` | shared | `use UploadFileTrait`; transaction-wrapped `createOne`/`createForVendor` (upload `path` to `VendorDocument::FILES_DIRECTORY`), `updateOne`, `deleteOne` (delete file), `approve`/`reject` (set `status` only, admin path). Throws `__('basemodule::app.not-found')` for 404 mapping. |
| 5 | `App/Http/Requests/Admin/VendorDocument/StoreVendorDocumentRequest.php` | Admin | `vendor_id` required+exists; `type` in enum values; `path` required file (`mimes:pdf,jpg,jpeg,png,webp`, `max:15000`); `status` optional `in:pending,approved,rejected`. |
| 6 | `App/Http/Requests/Admin/VendorDocument/UpdateVendorDocumentRequest.php` | Admin | Same as store but file `sometimes`; `vendor_id` `sometimes`. |
| 7 | `App/Http/Requests/Admin/VendorDocument/UpdateVendorDocumentStatusRequest.php` | Admin | `status` required `in:approved,rejected` (used by approve/reject; mirrors `UpdateTenantVendorStatusRequest`). |
| 8 | `App/Http/Requests/Vendor/VendorDocument/StoreVendorDocumentRequest.php` | Vendor | `type` in enum values; `path` required file. **No `vendor_id`, no `status`** (stripped — vendor cannot set either). |
| 9 | `App/resources/Admin/VendorDocument/VendorDocumentResource.php` | Admin | `id, vendor_id, type, status, path, url, created_at, updated_at` + `whenLoaded('vendor')`. |
| 10 | `App/resources/Admin/VendorDocument/VendorDocumentCollection.php` | Admin | Paginated wrapper (clone `VendorCollection`). |
| 11 | `App/resources/Vendor/VendorDocument/VendorDocumentResource.php` | Vendor | Same fields minus admin-only context; include `url`, `status` (read-only). |
| 12 | `App/resources/Vendor/VendorDocument/VendorDocumentCollection.php` | Vendor | Paginated wrapper. |
| 13 | `App/Http/Controllers/Admin/VendorDocumentController.php` | Admin | guard `admin-api`; full CRUD via `handle*`; `approve`/`reject` actions; `permission:` middleware. `indexFilters` → `['search','vendorId','type','status']`; `indexWith`/`showWith` → `['vendor']`. |
| 14 | `App/Http/Controllers/Vendor/VendorDocumentController.php` | Vendor | guard `vendor-api`; resolves `$this->vendorID = Auth::guard('vendor-api')->user()?->vendor_id` in ctor; `index`/`show`/`store` only; every lookup via `findOneByVendorId($this->vendorID,$id)`; `store` injects `vendor_id` from auth, never request; `vendorPermission:` middleware. |
| 15 | `config/acl.php` | Admin | New `vendor-documents` group (see ACL below). |
| 16 | `App/Providers/VendorServiceProvider.php` | — | Bind interface→service (see below). |
| 17 | `routes/admin-api.php` & `routes/vendor-api.php` | — | Register routes (see below). |
| 18 | `lang/en/app.php` & `lang/ar/app.php` | — | `admin.vendor_documents.*` + `vendor.vendor_documents.*` message keys (created/updated/deleted/not-found/approved/rejected). |

### ACL Changes (config/acl.php)
```php
'vendor-documents' => [
    'name' => 'vendor::app.admin.vendor_documents.vendor_documents',
    'sort' => 55,
    'permissions' => [
        ['key' => 'vendor-documents.show',    'name' => 'vendor::app.admin.vendor_documents.show'],
        ['key' => 'vendor-documents.create',  'name' => 'vendor::app.admin.vendor_documents.create'],
        ['key' => 'vendor-documents.update',  'name' => 'vendor::app.admin.vendor_documents.update'],
        ['key' => 'vendor-documents.destroy', 'name' => 'vendor::app.admin.vendor_documents.destroy'],
        ['key' => 'vendor-documents.approve', 'name' => 'vendor::app.admin.vendor_documents.approve'],
        ['key' => 'vendor-documents.reject',  'name' => 'vendor::app.admin.vendor_documents.reject'],
    ],
],
```
Vendor-portal permission keys (`vendorPermission:` middleware) — confirm whether vendor ACL lives in this same file or a vendor-guard ACL source; reuse keys `vendor-documents.show`, `vendor-documents.create`.

### Service Provider Changes
```php
$this->app->bind(VendorDocumentServiceInterface::class, VendorDocumentService::class);
```

### Route Changes
`routes/admin-api.php` (add controller group; `permission:` applied in controller ctor):
```php
Route::controller(VendorDocumentController::class)->name('vendor-documents.')->prefix('/vendor-documents')->group(function () {
    Route::get('', 'index')->name('index');
    Route::post('/', 'store')->name('store');
    Route::get('/{id}', 'show')->name('show');
    Route::put('/{id}', 'update')->name('update');
    Route::delete('/{id}', 'destroy')->name('destroy');
    Route::post('/{id}/approve', 'approve')->name('approve');
    Route::post('/{id}/reject', 'reject')->name('reject');
});
```
`routes/vendor-api.php`:
```php
Route::controller(VendorDocumentController::class)->name('vendor-documents.')->prefix('/vendor-documents')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->name('store');
    Route::get('/{id}', 'show')->name('show');
});
```

### Edge Cases & Constraints
- Vendor cannot mutate `status` — Vendor store request omits it; new documents default `pending` via migration.
- Cross-vendor read/show → 404 (repository `findOneByVendorId` returns null → service throws not-found).
- `type` validated against enum values on both surfaces.
- File: upload to `vendor-documents`; on `update` replace+delete old `path`; on `delete` remove file. Use `request()->hasFile('path')` guard, mirror `VendorService`.
- Admin `approve`/`reject` only flip `status` (no file/type change); a vendor calling them is impossible (no vendor route).

---

## Feature 2 — `vendor_payout_accounts`

### Current State
| Layer | Exists? |
|---|---|
| Migration `..._040800_...` (UNIQUE `(vendor_id, tenant_id)`, INDEX `tenant_id`, FKs cascade) | ✅ |
| Model `VendorPayoutAccount` (`vendor()`, `tenant()` relations; `is_verified` fillable) | ✅ |
| Filter `VendorPayoutAccountFilter` (vendorId, tenantId, provider, isVerified, dateRange) | ✅ |
| Service stack / controllers / requests / resources / routes / ACL | ❌ |

### Gaps
- No service/repo/controller/request/resource/route/ACL across **three** surfaces (Admin full + verify toggle; Vendor CRUD own per-tenant; Tenant read-only).
- Unique `(vendor_id, tenant_id)` must be handled → **422** on violation, not 500.
- `is_verified` must be stripped from vendor requests (admin-only).
- `external_account_reference` masked in lists, full on show.
- `is_verified` has no model cast → add `'is_verified' => 'boolean'` to the model `$casts`.

### Files to Create / Modify (ordered)
| # | Path | Surface | Purpose |
|---|---|---|---|
| 1 | `App/Models/VendorPayoutAccount.php` (modify) | — | Add `'is_verified' => 'boolean'` to `$casts`. |
| 2 | `App/Contracts/VendorPayoutAccountServiceInterface.php` | shared | Extends `BaseServiceInterface`; `verify(int $id)`, `unverify(int $id)`, `findOneByVendorId(...)`, `listByVendorId(...)`, `findOneByTenantId(...)`, `listByTenantId(...)`, `createForVendor(array $data,int $vendorId)`, `updateForVendor(array $data,int $id,int $vendorId)`, `deleteForVendor(int $id,int $vendorId)`. |
| 3 | `App/Repositories/VendorPayoutAccountRepository.php` | shared | Extends `CustomBaseRepository`; `fileFields()=[]`; scoped finders/lists for `vendor_id` and `tenant_id` (clone `TenantVendorRepository`). |
| 4 | `App/Services/VendorPayoutAccountService.php` | shared | CRUD; on create/update catch unique violation → throw domain exception mapped to 422 (see Edge Cases); `verify`/`unverify` set `is_verified`; vendor-scoped variants force `vendor_id` from arg, strip `is_verified`. |
| 5 | `App/Http/Requests/Admin/VendorPayoutAccount/StoreVendorPayoutAccountRequest.php` | Admin | `vendor_id` req+exists; `tenant_id` req+exists; `provider` req string; `external_account_reference` req string; `is_verified` nullable `in:0,1`; `unique:vendor_payout_accounts` composite rule on `(vendor_id,tenant_id)`. |
| 6 | `App/Http/Requests/Admin/VendorPayoutAccount/UpdateVendorPayoutAccountRequest.php` | Admin | Same, `sometimes`; composite unique ignoring current id. |
| 7 | `App/Http/Requests/Vendor/VendorPayoutAccount/StoreVendorPayoutAccountRequest.php` | Vendor | `tenant_id` req+exists; `provider`, `external_account_reference` req. **No `vendor_id`, no `is_verified`.** Unique check scoped against auth `vendor_id` (use `Rule::unique(...)->where('vendor_id',$authVendorId)`). |
| 8 | `App/Http/Requests/Vendor/VendorPayoutAccount/UpdateVendorPayoutAccountRequest.php` | Vendor | `provider`/`external_account_reference` `sometimes`; **no `tenant_id` change**, no `is_verified`. |
| 9 | `App/Http/Requests/Admin/VendorPayoutAccount/UpdateVendorPayoutAccountVerificationRequest.php` | Admin | `is_verified` required `in:0,1` (used by verify/unverify; or use two param-less actions). |
| 10–13 | `App/resources/Admin/VendorPayoutAccount/{Resource,Collection}.php`, `App/resources/Vendor/VendorPayoutAccount/{Resource,Collection}.php` | Admin/Vendor | Resource: `id, vendor_id, tenant_id, provider, is_verified, created_at, updated_at` + `whenLoaded('vendor'/'tenant')`. **Single-Resource** exposes full `external_account_reference`; **Collection** uses a masked field (`external_account_reference_masked` → last 4 chars). Share a masking helper. |
| 14 | `App/resources/Tenant/VendorPayoutAccount/{Resource,Collection}.php` | Tenant | Read-only; same masking rule; no mutation fields. |
| 15 | `App/Http/Controllers/Admin/VendorPayoutAccountController.php` | Admin | guard `admin-api`; full CRUD + `verify`/`unverify`; `permission:` middleware; `indexFilters` → `['search','vendorId','tenantId','provider','isVerified']`; with `['vendor','tenant']`. |
| 16 | `App/Http/Controllers/Vendor/VendorPayoutAccountController.php` | Vendor | guard `vendor-api`; resolve `vendorID` from auth; CRUD scoped to own `vendor_id`; strips `is_verified`; `vendorPermission:` middleware. |
| 17 | `App/Http/Controllers/Tenant/VendorPayoutAccountController.php` | Tenant | guard `tenant-api`; resolve `tenantID` from auth; `index`/`show` only, scoped `where('tenant_id',$tenantID)`; `tenantPermission:` middleware. |
| 18 | `config/acl.php` | — | New `vendor-payout-accounts` group (below). |
| 19 | `App/Providers/VendorServiceProvider.php` | — | Bind interface→service. |
| 20 | `routes/admin-api.php`, `routes/vendor-api.php`, `routes/tenant-api.php` | — | Register (below). |
| 21 | `lang/en|ar/app.php` | — | `admin/vendor/tenant.vendor_payout_accounts.*` keys incl. `duplicate-account` (422 message). |

### ACL Changes (config/acl.php)
```php
'vendor-payout-accounts' => [
    'name' => 'vendor::app.admin.vendor_payout_accounts.vendor_payout_accounts',
    'sort' => 56,
    'permissions' => [
        ['key' => 'vendor-payout-accounts.show',    'name' => 'vendor::app.admin.vendor_payout_accounts.show'],
        ['key' => 'vendor-payout-accounts.create',  'name' => 'vendor::app.admin.vendor_payout_accounts.create'],
        ['key' => 'vendor-payout-accounts.update',  'name' => 'vendor::app.admin.vendor_payout_accounts.update'],
        ['key' => 'vendor-payout-accounts.destroy', 'name' => 'vendor::app.admin.vendor_payout_accounts.destroy'],
        ['key' => 'vendor-payout-accounts.verify',  'name' => 'vendor::app.admin.vendor_payout_accounts.verify'],
    ],
],
```
Tenant read-only key (`tenantPermission:`): `vendor-payout-accounts.show`. Vendor keys: `vendor-payout-accounts.show/create/update/destroy`.

### Service Provider Changes
```php
$this->app->bind(VendorPayoutAccountServiceInterface::class, VendorPayoutAccountService::class);
```

### Route Changes
`admin-api.php`: full resourceful group + `POST /{id}/verify`, `POST /{id}/unverify`.
`vendor-api.php`: `GET /`, `POST /`, `GET /{id}`, `PUT /{id}`, `DELETE /{id}` (all auth-vendor-scoped).
`tenant-api.php`: `GET /`, `GET /{id}` only.

### Edge Cases & Constraints
- **Unique `(vendor_id, tenant_id)`**: enforce in FormRequest (`Rule::unique` composite) for a clean 422; also wrap service create/update and catch `Illuminate\Database\QueryException` (SQLSTATE 23000) → throw a domain exception the controller maps to `errorResponse(..., __('...duplicate-account'), 422)`. Belt-and-suspenders so a race still yields 422, not 500.
- **`is_verified` admin-only**: vendor requests omit it; vendor service explicitly `unset($data['is_verified'])`.
- **Masking**: Collections return `external_account_reference` masked (e.g. `****` + last 4). Single show returns full value. Tenant surface always masked (settlement reference only).
- Vendor isolation: cross-vendor → 404. Tenant isolation: cross-tenant → 404.
- Vendor cannot change `tenant_id` on update (would break the unique pairing / move account between tenants).

---

## Feature 3 — `TenantVendor` (audit & complete)

### Current State
Full stack exists: interface, service, repository, `Admin/Tenant` controllers, `Admin/Tenant` resources+collections, status+commission requests, routes on both surfaces, ACL group `tenant-vendors` (sort 54). Tenant controllers correctly force-scope via `findOneByTenantId($this->tenantID,$id)` and guard `tenant-api`.

### Gaps (confirmed by audit)
1. **No status transition guard** — `TenantVendorService::transition/approve` blindly set status; an already-approved or rejected record can be re-approved. → add state-machine (422 on invalid).
2. **ACL gap** — `tenant-vendors.pending` route exists on both surfaces but the key is **missing** from `config/acl.php`. Controllers currently gate `markPending` under `tenant-vendors.suspend`. → add explicit `tenant-vendors.pending` key and switch the `markPending` middleware to it.
3. **`notes` dropped** — status requests accept `notes` but `transition()/approve()` never persist it. → include `notes` in the status update.
4. **Commission validation loose** — requests allow `99.999` (`numeric|min:0|max:100`, no decimal cap). → add `decimal:0,2` (or `regex:/^\d{1,3}(\.\d{1,2})?$/`) and keep `max:100`.
5. **`updateCommission` not atomic / signature mismatch** — Tenant controller `index()` calls `listByTenantId($this->tenantID,$filters, with:['vendor'], perPage:...)` but the service signature is `listByTenantId($tenantId,$filters,$with,$selected,$withCount,$sortBy,$sortDirection)` with **no `perPage`/named `with`** → runtime error. → reconcile signature.
6. **Missing `store`** — add admin-only create (decision #1).

### Files to Create / Modify (ordered)
| # | Path | Surface | Purpose |
|---|---|---|---|
| 1 | `App/Enums/TenantVendorStatus.php` (new) | shared | Backed enum `pending/approved/suspended/rejected` + `canTransitionTo(self $to): bool` encoding documented edges: pending→approved, pending→rejected, approved→suspended, suspended→approved, suspended→pending. Single source of truth for the state-machine. |
| 2 | `App/Services/TenantVendorService.php` (modify) | shared | (a) `transition()` loads record, validates `TenantVendorStatus::from(current)->canTransitionTo(target)` else throws domain "invalid-transition" exception; persists `notes` when present in `request()`. (b) `approve()` routed through guarded transition (pending/suspended→approved). (c) `updateCommission()` wrap in `DB::transaction`. (d) Fix `listByTenantId` to accept `$perPage` and paginate (align with controller call) — make the param list match the Tenant controller's named args (`with`, `perPage`). |
| 3 | `App/Repositories/TenantVendorRepository.php` (modify) | shared | Align `listByTenantId` params if step 2 changes the contract (keep returning Builder OR paginate consistently — pick one and make service+controller agree). |
| 4 | `App/Contracts/TenantVendorServiceInterface.php` (modify) | shared | Update `listByTenantId` signature; add `createOne` is inherited; add `store`-supporting note. |
| 5 | `App/Http/Requests/Admin/TenantVendor/StoreTenantVendorRequest.php` (new) | Admin | `tenant_id` req+exists; `vendor_id` req+exists; `commission_percentage` nullable decimal 0–100/2dp; `notes` nullable string; **composite unique** `(tenant_id,vendor_id)` → 422; status defaults to `pending` in service. |
| 6 | `App/Http/Requests/Admin/TenantVendor/UpdateTenantVendorCommissionRequest.php` (modify) | Admin | Tighten: `['required','numeric','min:0','max:100','decimal:0,2']`. |
| 7 | `App/Http/Requests/Tenant/TenantVendor/UpdateTenantVendorCommissionRequest.php` (modify) | Tenant | Same tightening. |
| 8 | `App/Http/Controllers/Admin/TenantVendorController.php` (modify) | Admin | Add `store(StoreTenantVendorRequest $request)` → `handleStore`-style create (default status pending); add `permission:tenant-vendors.create` middleware to `store`; switch `markPending` gate to `permission:tenant-vendors.pending`. |
| 9 | `App/Http/Controllers/Tenant/TenantVendorController.php` (modify) | Tenant | Switch `markPending` gate to `tenantPermission:tenant-vendors.pending`; confirm `index` call matches reconciled service signature. |
| 10 | `config/acl.php` (modify) | — | Add `tenant-vendors.pending` and `tenant-vendors.create` permission keys to the existing `tenant-vendors` group. |
| 11 | `routes/admin-api.php` (modify) | — | Add `Route::post('/', 'store')->name('store')` to the `tenant-vendors` group. |
| 12 | `lang/en|ar/app.php` (modify) | — | Add `invalid-transition`, `created-successfully` (admin tenant_vendors) keys. |

### ACL Changes (config/acl.php)
Add to existing `tenant-vendors` group `permissions`:
```php
['key' => 'tenant-vendors.create',  'name' => 'vendor::app.admin.tenant_vendors.create'],
['key' => 'tenant-vendors.pending', 'name' => 'vendor::app.admin.tenant_vendors.pending'],
```

### Service Provider Changes
None (bindings already present).

### Route Changes
`admin-api.php` `tenant-vendors` group: `Route::post('/', 'store')->name('store');` (admin only — no tenant store).

### Edge Cases & Constraints
- Invalid transition → **422** with `invalid-transition` message (e.g. approve an already-`approved`, or reject a `suspended`). Valid edges only per enum.
- `markPending` is `suspended→pending` only (per docs) — enum rejects `approved→pending`/`pending→pending`.
- `notes` persisted on every status action when supplied; remains nullable.
- Commission stored as `decimal(5,2)`; validation now blocks >2dp before DB rounding.
- `store`: composite unique guards double-onboarding; status forced to `pending`, `approved_by_id`/`approved_at` null until an approve action.
- Tenant surface still cannot `store` (admin-owned onboarding).

---

## Cross-Cutting Conventions (apply to all new files)
- `declare(strict_types=1);` + exact namespace casing (`App\resources`).
- Controllers extend `BaseController`, set `$this->guard`, call `Auth::setDefaultDriver($guard)`, register `auth:<guard>` + permission middleware in ctor (clone `Admin/VendorController`).
- Requests extend `BaseFormRequest` (inherits 422 `failedValidation`). Do **not** re-declare it.
- Services extend `BaseService`, set `$this->model`, inject concrete Repository, wrap mutations in `DB::transaction`, throw `__('basemodule::app.not-found')` for 404 mapping.
- Repositories extend `CustomBaseRepository`, implement `model()` + `fileFields()`.
- Resources: single `Resource` + paginated `Collection` (clone `VendorCollection` pagination block).
- Scoped finders return `null` on cross-scope so the service throws not-found → controller `handleNotFoundException` → **404**.

## Open Items / Confirm During Implementation
- **Vendor & Tenant ACL source**: confirm whether `vendorPermission:`/`tenantPermission:` read the same `config/acl.php` group keys or a separate guard-specific ACL registry; register the new keys wherever those middlewares resolve permissions.
- **Presigned uploads**: `VendorDocument` may receive a presigned S3 temp key instead of a raw file — if the project's other upload flows use `resolveUploadedOrPresignedFile()`, mirror that in `VendorDocumentService` instead of plain `uploadFile()`.

## Verification
1. **Migrations** already applied (tables exist) — no DB change except confirming `is_verified` boolean cast works.
2. **Static**: run the project's linter/`pint` and `php artisan route:list` to confirm all new routes resolve and controllers wire up.
3. **Feature tests** (use the `test-writer` agent / existing PHPUnit feature suite) per surface:
   - Auth 401 (no token), Authz 403 (missing permission), Validation 422 (bad `type`/`provider`/duplicate pair/over-100 commission/>2dp/invalid status transition).
   - Success 200/201 for CRUD + status/verify actions.
   - **Isolation**: vendor A cannot read vendor B's document/payout (404); tenant A cannot read tenant B's payout (404).
   - File upload: assert `path` stored under `vendor-documents`, `url` present, file deleted on destroy.
   - Masking: list response shows masked `external_account_reference`; show returns full.
4. **Manual smoke** via the Postman collections already in the repo (admin/vendor/tenant) — add requests for the new endpoints.
