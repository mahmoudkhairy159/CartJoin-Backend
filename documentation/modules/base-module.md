# Base Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

**Namespace**: `Modules\BaseModule`
**Role**: Abstract foundation / shared kernel — **not a business module**
**Lang namespace**: `basemodule::app.*`

`BaseModule` is the **reusable scaffold every feature module extends**. It holds
the abstract base classes, base form request, and base export class that encode
the project's CRUD / import-export conventions so each new module only fills in
its specifics. It has no models, no routes, and no migrations of its own — it is
never deployed as a standalone feature.

> 📖 **The Admin module is the canonical, reviewed reference implementation of
> this pattern** — read [`admin.md`](./admin.md) alongside this file to see the
> base classes in action.

## Why it exists

Without a shared base, every module re-implements the same five CRUD methods,
the same try/catch → JSON envelope, the same file-upload-on-create/update logic,
and the same 422 validation response. `BaseModule` centralizes that so:

1. New modules ship with consistent behavior and response shapes for free.
2. Cross-cutting changes (new exception → HTTP mapping, audit logging, etc.)
   land in one place.
3. Controllers stay thin: they declare *what* resource they manage and delegate
   to `handle*()` methods.

## What lives here

```
Modules/BaseModule/App/
├─ Contracts/
│  └─ BaseServiceInterface.php        CRUD + import/export contract
├─ Services/
│  └─ BaseService.php                 abstract implementation of the contract
├─ Http/
│  ├─ Controllers/
│  │  └─ BaseController.php           abstract controller with handle*() CRUD bodies
│  └─ Requests/
│     └─ BaseFormRequest.php          authorize() + unified 422 envelope
├─ Repositories/
│  └─ CustomBaseRepository.php        abstract Prettus repository + file-aware CRUD
├─ Exports/
│  └─ BaseExportFile.php              FromQuery + WithHeadings/Map/Styles scaffold
└─ Providers/
   ├─ BaseModuleServiceProvider.php
   └─ EventServiceProvider.php
```

Plus `lang/en/app.php` + `lang/ar/app.php` with the shared
`basemodule::app.*` message keys (`created-successfully`, `not-found`,
`create-failed`, `something-went-wrong`, etc.) used by the base classes.

---

## 1. `BaseServiceInterface` / `BaseService` (Services layer)

The default CRUD + import/export contract every feature service implements.

### Contract (`BaseServiceInterface`)

```php
public function getAll(
    array $filters = [], array $with = [], array $selected = [],
    ?string $sortBy = null, string $sortDirection = 'desc',
    $perPage = 15, array $withCount = []
): LengthAwarePaginator;

public function createOne(array $data): Model;
public function findOneById(int $id, array $with = [], array $selected = [], array $withCount = []): Model;
public function updateOne(array $data, int $id): bool;
public function deleteOne(int $id): bool;

public function export(array $filters = [], int $chunkSize = 1000);
public function import(UploadedFile $file, int $chunkSize = 500): array;
public function validateImport(UploadedFile $file, int $chunkSize = 500): array;
```

### Abstract implementation (`BaseService`)

`BaseService` implements all of the above by delegating to a repository. A
subclass only needs to expose its repository:

```php
class RoleService extends BaseService implements RoleServiceInterface
{
    public function __construct(
        private readonly RoleRepository $roleRepository
    ) {}

    protected function getRepository(): CustomBaseRepository
    {
        return $this->roleRepository;
    }
}
```

- **If `getRepository()` is not overridden**, calling any default CRUD method
  throws `BadMethodCallException` — a fail-fast guard against half-wired services.
- `export` / `import` / `validateImport` default to `BadMethodCallException`
  (the capability is opt-in). Override only the ones your module supports —
  e.g. `AdminService` overrides all three; `RoleService` leaves them throwing.

### Overriding individual methods

Return-type covariance is allowed: `RoleService::createOne()` returns `Role`
even though the base returns `Model`. **Never add required parameters** to an
inherited method — PHP will fatal. If you need extra inputs (e.g. an actor id),
resolve them inside the method (from the guard, the request, or a context
helper) rather than widening the signature.

```php
// ✅ Correct — resolve actor inside, keep base signature
public function createOne(array $data): Role
{
    $data['created_by'] = Auth::guard('admin-api')->id();
    return parent::createOne($data);
}
```

---

## 2. `BaseController` (Controllers layer)

An abstract controller that turns CRUD actions into a few `handle*()` calls.
Concrete controllers implement three abstract methods and optionally override
the overridable hooks.

### Required abstract methods

```php
protected function getService(): BaseServiceInterface;  // the backing service
protected function resourceClass(): string;             // single-record JsonResource
protected function collectionClass(): string;           // paginated ResourceCollection
```

### Overridable hooks (sensible defaults provided)

| Hook | Default | Override example |
|---|---|---|
| `indexFilters(Request)` | `$request->only(['search','status','blocked','tenantId',...])` | `$request->only(['search','isActive','roleId'])` |
| `indexWith()` / `showWith()` | `['tenant']` | `['role']` |
| `indexSelected()` / `showSelected()` | `[]` | `['id','name','image']` |
| `indexWithCount()` / `showWithCount()` | `[]` | `['admins']` |
| `indexSortableColumns()` | `['id','created_at','updated_at']` | add `'name','is_active','admins_count'` |
| `indexSortBy(Request)` / `indexSortDirection(Request)` | reads `sortBy`/`sortBy` and `sortDirection`/`sortDirection`; unknown columns fall back to `created_at`, invalid direction falls back to `desc` | rarely override |
| `createdMessage()` / `updatedMessage()` / `deletedMessage()` | `basemodule::app.{created,updated,deleted}-successfully` | `__('admin::app.admins.created-successfully')` |
| `notFoundMessage()` | `basemodule::app.not-found` | `__('admin::app.admins.not-found')` |
| `exportFilters(Request)` | `$request->all()` | whitelist specific keys |

### Shared CRUD bodies (delegate to these from action methods)

```php
protected function handleIndex(Request $request): JsonResponse;
protected function handleShow(int $id): JsonResponse;
protected function handleStore(Request $request): JsonResponse;     // 201 + createdMessage
protected function handleUpdate(Request $request, int $id): JsonResponse;
protected function handleDestroy(int $id): JsonResponse;
protected function handleExport(int $chunkSize = 1000): JsonResponse|BinaryFileResponse;
protected function handleImportResult(array $result): JsonResponse;
protected function handleExportResult(mixed $result): JsonResponse|BinaryFileResponse;
protected function internalServerErrorResponse(Exception $e): JsonResponse;
protected function handleNotFoundException(Exception $e): JsonResponse; // 404 if msg contains "not found"
```

### Minimal controller shape

```php
class RoleController extends BaseController
{
    public function __construct(protected RoleServiceInterface $roleService) {
        $this->middleware('auth:admin-api');
        // ...permission middleware
    }

    protected function getService()       { return $this->roleService; }
    protected function resourceClass(): string    { return RoleResource::class; }
    protected function collectionClass(): string  { return RoleCollection::class; }
    protected function indexWithCount(): array    { return ['admins']; }
    protected function notFoundMessage(): string  { return __('admin::app.roles.not-found'); }

    public function index(Request $r): JsonResponse { return $this->handleIndex($r); }
    public function store(StoreRoleRequest $r): JsonResponse { return $this->handleStore($r); }
    public function show(int $id): JsonResponse    { return $this->handleShow($id); }
    public function update(UpdateRoleRequest $r, int $id): JsonResponse { return $this->handleUpdate($r, $id); }
    public function destroy(int $id): JsonResponse { return $this->handleDestroy($id); }
}
```

> `BaseController` already uses `ApiResponseTrait` and extends Laravel's base
> `Controller`. Concrete controllers should **not** re-`use ApiResponseTrait`.

---

## 3. `CustomBaseRepository` (Repositories layer)

An abstract repository extending `Prettus\Repository\Eloquent\BaseRepository`
that adds **file-aware, transactional CRUD** plus filter/sort helpers.

```php
abstract class CustomBaseRepository extends BaseRepository
{
    use UploadFileTrait;
    abstract public function model(): string;          // e.g. Role::class
    protected function fileFields(): array { return ['image' => 'image']); }
    // …
}
```

### Provided methods

| Method | Behavior |
|---|---|
| `getAll($filters, $with, $selected, $sortBy, $sortDirection, $withCount): Builder` | `$model->filter($filters)` (eloquentfilter) + `with`/`withCount`/`select` + sorting. Returns an **unexecuted** Builder so the service can `->paginate()` or `->get()`. `handleIndex` forwards `sortBy`/`sortDirection` from the query string after allowlisting against `indexSortableColumns()`. Translatable attributes are ordered via a correlated subquery so `withCount` is preserved. Disallowed or missing `sortBy` defaults to `created_at` plus an `id` tie-breaker. |
| `getOneById($id, $with, $selected, $withCount): ?Model` | single record by PK |
| `createOne(array $data)` | transaction; resolves each entry in `fileFields()` from the request before insert |
| `updateOne(array $data, $id)` | transaction; for each file field, deletes the old file (if any) and stores the replacement |
| `deleteOne($id)` | transaction; deletes every file referenced by `fileFields()` values |

> **Failure observability (REQ-055-001):** all three transactional CRUD
> methods (`createOne`/`updateOne`/`deleteOne`) catch `\Throwable`, roll
> back the transaction, and `return false` — but they now **`report($th)`**
> the caught exception to Laravel's standard exception-reporting path
> before returning. This routes the real failure (unique-constraint
> violation, FK violation, observer `TypeError`, etc.) to every configured
> log channel / Sentry / etc., instead of discarding it silently. The
> `false`-return contract `BaseService` depends on (it throws the generic
> `basemodule::app.{create,update,delete}-failed` exception on `false`) is
> unchanged — this is a pure additive observability fix with zero behavior
> change to any consumer. Success paths never call `report()`, so this only
> fires on actual failures (055-base-module-audit, constitution Principle VII).
| `uploadMultipleFiles($inputKey, $dir): array` | helper for array-type file inputs |
| `countForExport($filters): int` | row count for export estimation |
| `applyQueryOptions` / `applySorting` | shared query-shaping helpers |

### The `fileFields()` map

This is the key extension point. Each module declares which request inputs map
to which model attributes:

```php
// Modules\Admin\App\Repositories\AdminRepository (implicit — uses image)
protected function fileFields(): array { return ['image' => 'image']; }

// Two files, different request vs attribute names
protected function fileFields(): array {
    return ['image' => 'image', 'cover' => 'cover_image'];
}
```

The base then handles upload-on-create, replace-on-update, and
delete-on-destroy automatically — **no file-handling code in the module**.

> **Caveat:** the base resolves files from the *current request* via
> `request()->hasFile(...)`. Because `AdminRepository` historically has its own
> `createOne/updateOne/deleteOne` overrides, it manages the `image` field
> itself rather than via `fileFields()`. New modules should prefer the
> `fileFields()` approach unless they need custom handling.

### Models that use the base repository

A model used with `CustomBaseRepository` must:
- implement `modelFilter()` returning its eloquentfilter class (so `->filter()` works),
- expose `getFilesDirectory()` (via `UploadFileTrait`) for the upload path,
- not rely on the repo for anything the file-handling lifecycle doesn't already cover.

---

## 4. `BaseFormRequest`

```php
abstract class BaseFormRequest extends FormRequest
{
    public function authorize(): bool { return true; }   // override per-request
    protected function failedValidation(Validator $validator): void {
        throw new HttpResponseException(response()->json([
            'errors'     => $validator->errors(),
            'message'    => __('basemodule::app.validation-error-message'),
            'statusCode' => 422,
        ], 422));
    }
}
```

Every `Store*Request` / `Update*Request` across modules extends this so all
validation failures share the same `{ errors, message, statusCode: 422 }`
envelope. Subclasses only define `rules()` (and `authorize()` when a permission
check is needed).

---

## 5. `BaseExportFile`

Abstract scaffold for Excel exports using `maatwebsite/excel`:

```php
abstract class BaseExportFile implements FromQuery, ShouldAutoSize, WithChunkReading,
                                         WithHeadings, WithMapping, WithStyles
{
    public function __construct(protected array $filters = [], protected int $chunkSize = 1000) {}
    abstract public function query(): Builder;
    abstract public function headings(): array;
    abstract public function map($row): array;
    // chunkSize(), styles(), getLastColumnLetter() are provided
}
```

A subclass implements `query()`, `headings()`, and `map()`. The base provides
chunked reading, auto-sized columns, a bold header row with a solid fill, and a
`getLastColumnLetter()` helper that derives the styled range from the heading
count (no hardcoding `'A1:S1'`).

---

## 6. Shared language keys

`lang/{en,ar}/app.php` exposes the `basemodule::app.*` namespace used by the
base classes. Key groups: validation, CRUD (`created/updated/deleted-…`,
`create/update/delete-failed`, `not-found`), status ops, file upload,
authentication, and common errors (`something-went-wrong`, `unauthorized`,
`unauthenticated`, `forbidden`, `too-many-requests`). Modules override the
generic messages with their own localized keys via the controller hooks
(`createdMessage()`, `notFoundMessage()`, …).

---

## How to consume it when building a new module

When scaffolding a new commerce module (see
[feature-development-guide.md](../feature-development-guide.md)):

1. **Service interface** → `extends BaseServiceInterface`. Add only the
   module-specific extra methods. Keep `createOne(array $data)` /
   `updateOne(array $data, int $id)` signatures compatible with the base.
2. **Service** → `extends BaseService`. Inject your repository in the
   constructor, implement `getRepository()`. Override individual CRUD methods
   only when you need custom logic (audit injection, normalization, cascades).
   Override `export/import/validateImport` only if the feature supports them.
3. **Repository** → `extends CustomBaseRepository`. Set `model()` and, if the
   model has uploads, set `fileFields()`. Add custom finders as needed.
4. **Controller** → `extends BaseController`. Implement `getService()`,
   `resourceClass()`, `collectionClass()`. Override the `*With()`, `*WithCount()`,
   and `*Message()` hooks. Action methods become one-line delegations to
   `handle*()`. Custom endpoints (dropdowns, bulk actions) are written by hand.
5. **Form requests** → `extends BaseFormRequest`. Define `rules()` only.
6. **Exports** (optional) → `extends BaseExportFile`. Define `query()`,
   `headings()`, `map()` only.
7. **Lang** → add module-specific message keys under the module's own namespace;
   fall back to `basemodule::app.*` for generic outcomes.

> **Tenant rule:** `BaseModule` is tenant-agnostic — it does **not** enforce
> tenant scoping. The consuming module is responsible for injecting
> `tenant_id` / tenant WHERE clauses (see the isolation checklist in the
> feature-development guide). Once Feature 001 installs `stancl/tenancy` +
> `BelongsToTenant`, scoping becomes automatic for tenant-owned models.

## Dependencies

`Core` (helpers, `UploadFileTrait` is app-level but consumed here),
`prettus/l5-repository`, `eloquentfilter`, `maatwebsite/excel`,
`astrotomic/laravel-translatable` (used by translatable models, not the base
itself). `BaseModule` itself depends on no other *feature* module.

## Business validation propagation — 18 November 2026

CustomBaseRepository rolls back and rethrows ValidationException on create/update/delete so controllers can return the existing actionable 422 response. Other unexpected repository failures retain the existing observable failure behavior. This preserves package quota validation raised by model observers through normal CRUD services.
