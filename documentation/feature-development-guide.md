# Feature Development Guide

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

## Adding a New Commerce Module

Follow these steps in order. Do not skip any step — each one gates the next.

> **Foundational base classes.** Every layer of a new module **extends** the
> corresponding abstract class in [`Modules/BaseModule`](./modules/base-module.md)
> — `BaseService`/`BaseServiceInterface`, `BaseController`, `CustomBaseRepository`,
> `BaseFormRequest`, and (for exports) `BaseExportFile`. These give you CRUD,
> try/catch → JSON envelopes, transactional file-aware persistence, and the 422
> validation shape for free. The [Admin module](./modules/admin.md) is the
> reviewed reference implementation — copy its shape. The steps below call out
> the specific extension points.

### 1. Module Scaffolding
```bash
php artisan module:make {ModuleName}
```
Ensure the module has: `Providers/`, `Http/Controllers/`, `Http/Requests/`,
`Http/resources/`, `Services/`, `Repositories/`, `Models/`, `Contracts/`,
`Observers/`, `Jobs/`, `Listeners/`, `Filters/`, `config/acl.php`.

### 2. Migration
- Create migration(s) in `Database/Migrations/`
- Every tenant-owned table must include `tenant_id` with FK and index
- Add `INDEX(tenant_id, status)`, `INDEX(tenant_id, created_at)`
- Add `UNIQUE(tenant_id, slug/sku/code)` where applicable
- See [database.md](database.md) for the full migration order

### 3. Model
- Define `$fillable`, `$casts`, `$table`, relationships
- Apply `BelongsToTenant` trait
- Add `Filterable` (EloquentFilter), `Translatable` (if multilingual),
  `HasFactory` as appropriate — do NOT use `SoftDeletes` (the project
  convention is hard deletes only)
- Register observer in `ServiceProvider::boot()`

### 4. ACL Config (`config/acl.php`)
- Define every permission key before writing a single protected route
- Naming: `{module}.{resource}.{action}` e.g. `catalog.products.publish`
- See Admin module's `acl.php` for the exact array structure to follow

### 5. Service Interface + Service
- Define `{Feature}ServiceInterface` in `Contracts/` **extending
  `Modules\BaseModule\App\Contracts\BaseServiceInterface`**. Add only the
  module-specific extra methods; the CRUD + import/export contract is inherited.
- Implement in `Services/{Feature}Service` **extending
  `Modules\BaseModule\App\Services\BaseService`**. Inject your repository in
  the constructor and implement `protected function getRepository()` — that
  single method wires the inherited CRUD. Override individual CRUD methods only
  when you need custom logic (audit injection, normalization, cascades).
  **Never add required parameters** to an inherited method; resolve extra
  inputs (actor id, tenant context) inside the method instead.
- Bind in `ServiceProvider::register()`:
  `$this->app->bind(ProductServiceInterface::class, ProductService::class)`
- All business logic lives here; no direct Eloquent in controllers
- See `AdminService` / `RoleService` for the exact pattern.

### 6. Repository
- Create `Repositories/{Model}Repository` **extending
  `Modules\BaseModule\App\Repositories\CustomBaseRepository`**.
- Set `public function model(): string` to your model class. Set
  `protected function fileFields(): array` if the model has uploads — the base
  handles upload-on-create, replace-on-update, and delete-on-destroy
  automatically (no file-handling code in the module).
- The base already provides transactional `createOne/updateOne/deleteOne`,
  filtered/sorted `getAll` (returns a Builder for paginate/get),
  `getOneById`, and `countForExport`. Add custom finders only as needed.
- All DB queries live here; services call repositories
- Return Eloquent models or collections — no raw arrays
- See `AdminRepository` / `RoleRepository` for the exact pattern.

### 7. FormRequests
- Create `StoreXRequest` and `UpdateXRequest` **extending
  `Modules\BaseModule\App\Http\Requests\BaseFormRequest`** — the base already
  provides `authorize()` and the unified 422 JSON envelope; you only define
  `rules()` (and override `authorize()` when a permission check is needed).
- `rules()` uses `Rule::exists()` and `Rule::unique()` with `tenant_id` WHERE clause
- See `StoreAdminRequest` / `StoreRoleRequest` for the exact pattern.

### 8. Controller
- Create `Http/Controllers/{Feature}Controller` **extending
  `Modules\BaseModule\App\Http\Controllers\BaseController`**.
- Implement the three required abstract methods: `getService()`,
  `resourceClass()`, `collectionClass()`. Override the hooks as needed:
  `indexFilters`, `indexWith`/`showWith`, `indexWithCount`/`showWithCount`,
  `indexSortableColumns`, and the
  `createdMessage`/`updatedMessage`/`deletedMessage`/`notFoundMessage`
  localization keys.
- Action methods (`index`/`store`/`show`/`update`/`destroy`) become one-line
  delegations to `handleIndex`/`handleStore`/`handleShow`/`handleUpdate`/
  `handleDestroy`. Write custom endpoints (dropdowns, bulk actions) by hand.
  List sorting is already wired: override `indexSortableColumns()` with the
  extra columns clients may pass as `sortBy` (camelCase or snake_case). The
  query accepts `sortBy` / `sortDirection=asc|desc` and the snake_case aliases
  `sort_by` / `sort_direction`. Unknown columns and invalid directions are ignored.
- `BaseController` already uses `ApiResponseTrait` — do not re-`use` it.
- Register route model binding in `RouteServiceProvider` if needed
- See `AdminController` / `RoleController` for the exact pattern.

### 9. JsonResource
- Map only what the client needs
- Use `$this->when()` and `$this->whenLoaded()` for conditional fields
- Never expose `tenant_id` in user-facing resources

### 10. Routes
- Add to appropriate route file(s):
  - Admin actions → `admin-api.php` (`auth:admin-api`)
  - Tenant admin actions → `tenant-api.php` (`auth:tenant-api`)
  - Vendor admin actions → `vendor-api.php` (`auth:vendor-api`)
  - User actions → `user-api.php` (`auth:user-api`)
  - Unauthenticated storefront actions → `user-api.php` **without** the `auth:user-api` middleware (there is no separate `public-api.php` surface)
- Apply correct middleware: `auth:{guard}` + `permission:{key}` as needed
- Use `Route::apiResource()` for standard CRUD

### 11. Tenant Isolation Verification Checklist
- [ ] `tenant_id` derived from `tenant()`, never from request body
- [ ] All `exists:` rules include `->where('tenant_id', tenant('id'))`
- [ ] All `unique:` rules include tenant-scoped WHERE clause
- [ ] Service creates records with `tenant_id = tenant('id')`
- [ ] No raw Eloquent query bypasses the tenant scope
- [ ] 404 returned (not 403) when accessing another tenant's resource

### 12. Tests
Write feature tests for every new endpoint:
- **401**: unauthenticated request
- **403**: wrong permission
- **404**: resource from another tenant (tenant isolation)
- **422**: validation failure (each required field, each unique constraint)
- **200/201**: happy path
- **Edge cases**: out-of-stock, expired coupon, status transition guards

### 13. Import/Export (if applicable)
- Create `Exports/{Model}Export` **extending
  `Modules\BaseModule\App\Exports\BaseExportFile`** — the base provides chunked
  reading, auto-sized columns, a styled header row, and `getLastColumnLetter()`;
  you only implement `query()`, `headings()`, and `map()`.
- Create `Imports/{Model}Import` using `WithHeadingRow`, `WithValidation`, `WithBatchInserts`
- Dispatch import job on upload, track progress in `job_batches`
- Export job runs on `exports` queue; return job_id for polling
- See `AdminsExport` / `AdminsImport` / `ImportAdminsJob` for the full pattern.

---

## Naming Conventions

| Artifact | Convention | Example |
|---|---|---|
| Permission key | `{module}.{resource}.{action}` | `catalog.products.publish` |
| Route name | `{guard}.{module}.{resource}.{action}` | `tenant.products.index` |
| Event class | `{Subject}{PastTense}` | `OrderPlaced`, `StockReserved` |
| Job class | `{Action}{Subject}Job` | `ProcessPaymentWebhookJob` |
| Listener class | `On{Event}Listener` | `OnOrderPlacedListener` |
| Queue | `critical`, `default`, `exports`, `imports`, `maintenance` | — |

---

## Common Patterns

### Tenant-Scoped Unique Rule
```php
Rule::unique('products', 'slug')->where(fn ($q) => $q->where('tenant_id', tenant('id')))
```

### Tenant-Scoped Exists Rule
```php
Rule::exists('categories', 'id')->where('tenant_id', tenant('id'))
```

### Atomic Counter Increment (no race condition)
```php
DB::table('coupons')
    ->where('id', $coupon->id)
    ->where(fn ($q) => $q->whereNull('usage_limit_global')
                         ->orWhereRaw('used_count < usage_limit_global'))
    ->increment('used_count');
```

### Service Transaction Pattern
```php
public function create(array $data): Product
{
    return DB::transaction(function () use ($data) {
        $product = $this->productRepository->create($data);
        // related inserts...
        event(new ProductCreated($product));
        return $product;
    });
}
```

### Queued Job Dispatch
```php
ProcessPaymentWebhookJob::dispatch($paymentEvent)
    ->onQueue('critical')
    ->delay(now()->addSeconds(5));
```

---

## Implementation Notes

- Store import/export work exclusively in queued jobs on `imports`/`exports` queues.
- Dispatch domain events for all significant state changes. Listeners handle
  side effects (notifications, cache busting, search index updates).
- Use `astrotomic/laravel-translatable` for all user-facing text fields.
- Keep payment-sensitive data in provider systems only. Store references, statuses,
  and raw webhook payloads for audit — never card numbers or bank details.
- Use `DECIMAL(10,2)` for all monetary columns. Use `bcmath` in PHP — no floats.
- All report queries read from finalized data. Reports never write to business tables.
- Validate ownership before every cross-table write:
  `$this->authorize('update', $model)` or service-level tenant check.
