---
name: crud-module
description: "Use this skill when scaffolding a new CRUD feature (model, repository, service, controller, requests, resource, filter, observer, routes) inside an existing Laravel module. Trigger when asked to: add a new model, create a new CRUD, scaffold a feature, or implement a resource in a module."
---

# CRUD Module Scaffolding

You are scaffolding a new CRUD feature in this Laravel 12 Modular Monolith. Every new feature **must be a structural clone** of an existing reference module — analyse a reference file-by-file before writing any code.

## Required Deliverables Checklist

For a model `{Model}` in `Modules/{Module}/`:

- [ ] Migration: `database/migrations/{timestamp}_create_{models}_table.php`
- [ ] Model: `Modules/{Module}/App/Models/{Model}.php`
- [ ] Translation Model (if translatable): `Modules/{Module}/App/Models/{Model}Translation.php`
- [ ] RepositoryInterface: `Modules/{Module}/App/Repositories/{Model}RepositoryInterface.php`
- [ ] Repository: `Modules/{Module}/App/Repositories/{Model}Repository.php`
- [ ] ServiceInterface: `Modules/{Module}/App/Contracts/{Model}ServiceInterface.php`
- [ ] Service: `Modules/{Module}/App/Services/{Model}Service.php`
- [ ] DI Binding: `Modules/{Module}/Providers/{Module}ServiceProvider.php` — `register()`
- [ ] Controller (per guard): `Modules/{Module}/App/Http/Controllers/{Guard}/{Model}Controller.php`
- [ ] StoreRequest: `Modules/{Module}/App/Http/Requests/Store{Model}Request.php`
- [ ] UpdateRequest: `Modules/{Module}/App/Http/Requests/Update{Model}Request.php`
- [ ] Filter (if filterable): `Modules/{Module}/App/Filters/{Model}Filter.php`
- [ ] Resource: `Modules/{Module}/App/resources/{Guard}/{Model}/{Model}Resource.php`
- [ ] Collection: `Modules/{Module}/App/resources/{Guard}/{Model}/{Model}Collection.php`
- [ ] Observer (if audit tracking): `Modules/{Module}/App/Observers/{Model}Observer.php`
- [ ] Observer registration: `ServiceProvider::boot()`
- [ ] Route entries in `Modules/{Module}/Routes/{guard}-api.php`

## Layer Architecture

```
Controller → ServiceInterface → Service → Repository → Model
```

## Key Patterns

### Controller Constructor

```php
public function __construct(protected {Model}ServiceInterface ${model}Service) {
    $this->guard = '{guard}-api';
    request()->merge(['token' => 'true']);
    Auth::setDefaultDriver($this->guard);
    $this->middleware('auth:' . $this->guard);
    $this->middleware(['permission:{resource}.store'])->only(['store']);
    $this->middleware(['permission:{resource}.update'])->only(['update']);
    $this->middleware(['permission:{resource}.destroy'])->only(['destroy']);
}
```

### API Responses — always use ApiResponseTrait, never raw response()->json()

```php
return $this->successResponse(new {Model}Resource($model));
return $this->successResponse(new {Model}Collection($paginated));
return $this->errorResponse([], 'Not found', 404);
return $this->messageResponse('Created successfully', true, 201);
```

### FormRequest — always override failedValidation()

```php
protected function failedValidation(Validator $validator): void {
    throw new HttpResponseException(
        $this->errorResponse($validator->errors()->toArray(), 'Validation failed', 422)
    );
}
```

### Repository — extend BaseRepository

```php
class {Model}Repository extends BaseRepository implements {Model}RepositoryInterface {
    public function model(): string { return {Model}::class; }
}
```

### Service — inject concrete Repository, not interface

```php
class {Model}Service implements {Model}ServiceInterface {
    public function __construct(protected {Model}Repository ${model}Repository) {}
}
```

### DI binding in ServiceProvider::register() — never boot()

```php
$this->app->bind({Model}ServiceInterface::class, fn () => new {Model}Service(
    new {Model}Repository(app())
));
```

### Observer — track created_by / updated_by

```php
public function creating({Model} $model): void {
    $model->created_by = auth()->id();
}
public function updating({Model} $model): void {
    $model->updated_by = auth()->id();
}
```

### File Uploads

- Use `UploadFileTrait::uploadFile($file, {Model}::FILES_DIRECTORY)`
- Model defines `public const FILES_DIRECTORY = 'folder-name'`
- URL via `$appends` + accessor `get{Field}UrlAttribute()`

### Soft Deletion (user-initiated only)

- Delete: `$model->update(['deleted_by_user_at' => now()])`
- Restore: `$model->update(['deleted_by_user_at' => null])`
- Never use Laravel `SoftDeletes` trait

### Global Scope

- `HasActiveScope` filters `status = 1` automatically
- Skipped for `admin-api` and `tenant-api` guards

## Route Convention

```php
// admin-api.php
Route::prefix('v1')->group(function () {
    Route::apiResource('{resources}', {Guard}\{Model}Controller::class);
    Route::post('{resources}/{id}/restore-account', [...])->name('...');
});
```

## After Writing All Files

1. Run `php artisan module:migrate-ordered` then `php artisan migrate`
2. Run `php artisan optimize:clear`
3. Run `php artisan route:list | grep {resource}` to verify routes
4. Run `vendor/bin/pint --dirty` to format code