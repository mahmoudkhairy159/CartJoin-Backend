# Feature Development Guide

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

## Adding a New Commerce Module

Follow these steps in order. Do not skip any step — each one gates the next.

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
- Define `{Feature}ServiceInterface` in `Contracts/`
- Implement in `Services/{Feature}Service`
- Bind in `ServiceProvider::register()`:
  `$this->app->bind(ProductServiceInterface::class, ProductService::class)`
- All business logic lives here; no direct Eloquent in controllers

### 6. Repository
- Create `Repositories/{Model}Repository`
- Constructor-inject the Eloquent model
- All DB queries live here; services call repositories
- Return Eloquent models or collections — no raw arrays

### 7. FormRequests
- Create `StoreXRequest` and `UpdateXRequest`
- `authorize()` checks the permission key: `$this->user()->hasPermission('...')`
- `rules()` uses `Rule::exists()` and `Rule::unique()` with `tenant_id` WHERE clause
- Always override `failedValidation()` to throw `HttpResponseException`

### 8. Controller
- Constructor-inject the service interface
- One service call per action method
- Return `JsonResource` or `ResourceCollection` via `$this->successResponse()`
- Register route model binding in `RouteServiceProvider` if needed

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
- Create `Imports/{Model}Import` using `WithHeadingRow`, `WithValidation`, `WithBatchInserts`
- Create `Exports/{Model}Export` using `FromQuery`, `WithHeadings`, `WithMapping`
- Dispatch import job on upload, track progress in `job_batches`
- Export job runs on `exports` queue; return job_id for polling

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
