# Migrate All Base Files into `Modules/BaseModule`

## Context

This is a **Laravel 12 / PHP 8.2+ modular monolith** using `nwidart/laravel-modules`. All modules live
under `Modules/{ModuleName}/` and follow the structure:

```
Modules/{Module}/
├── App/
│   ├── Http/Controllers/
│   ├── Contracts/          ← interfaces
│   ├── Services/
│   ├── Repositories/
│   ├── Exports/
│   └── Providers/
├── database/
├── routes/
└── tests/
```

Currently, four shared base files live under `app/` with `App\*` namespaces:

| Current path | Current namespace |
|---|---|
| `app/Http/Controllers/BaseController.php` | `App\Http\Controllers` |
| `app/Contracts/BaseServiceInterface.php` | `App\Contracts` |
| `app/Services/BaseService.php` | `App\Services` |
| `app/Repositories/CustomBaseRepository.php` | `App\Repositories` |

A `BaseModule` already exists at `Modules/BaseModule/` with providers and scaffolding but no base
class files yet. The `BaseModule/composer.json` currently has the **wrong** PSR-4 mapping.

**Goal:** Move (and improve) all base files into `Modules/BaseModule/App/` matching the same
sub-directory pattern that every other module follows. Update all consumers across the codebase.
Also create `BaseExportFile` as a new base for all export classes.

---

## Step 1 — Fix `Modules/BaseModule/composer.json`

The current mapping `"Modules\\BaseModule\\": "App/"` is wrong. Replace with the same pattern every
other module uses (`Modules/Admin/composer.json` is the reference):

```json
{
    "name": "nwidart/basemodule",
    "description": "Shared base classes for all modules",
    "authors": [
        {
            "name": "Nicolas Widart",
            "email": "n.widart@gmail.com"
        }
    ],
    "extra": {
        "laravel": {
            "providers": [],
            "aliases": {}
        }
    },
    "autoload": {
        "psr-4": {
            "Modules\\BaseModule\\": "",
            "Modules\\BaseModule\\App\\": "App/",
            "Modules\\BaseModule\\Database\\Factories\\": "database/factories/",
            "Modules\\BaseModule\\Database\\Seeders\\": "database/seeders/"
        }
    },
    "autoload-dev": {
        "psr-4": {
            "Modules\\BaseModule\\Tests\\": "tests/"
        }
    }
}
```

After editing, run: `composer dump-autoload`

---

## Step 2 — Target directory structure inside `Modules/BaseModule/`

Create these directories (they do not exist yet):

```
Modules/BaseModule/
└── App/
    ├── Http/
    │   └── Controllers/
    │       └── BaseController.php        ← move from app/Http/Controllers/BaseController.php
    ├── Contracts/
    │   └── BaseServiceInterface.php      ← move from app/Contracts/BaseServiceInterface.php
    ├── Services/
    │   └── BaseService.php               ← move from app/Services/BaseService.php
    ├── Repositories/
    │   └── CustomBaseRepository.php      ← move + improve from app/Repositories/CustomBaseRepository.php
    └── Exports/
        └── BaseExportFile.php            ← NEW file
```

`Modules/BaseModule/App/Http/Controllers/` already has a `BaseModuleController.php` stub — leave it
as-is; our `BaseController.php` is a separate file in the same directory.

---

## Step 3 — File-by-file specifications

### 3a. `Modules/BaseModule/App/Contracts/BaseServiceInterface.php`

**Move** `app/Contracts/BaseServiceInterface.php` here. Change only the namespace declaration:

```
namespace App\Contracts;                           ← remove
namespace Modules\BaseModule\App\Contracts;        ← replace with
```

No other changes. Interface body stays identical.

---

### 3b. `Modules/BaseModule/App/Services/BaseService.php`

**Move** `app/Services/BaseService.php` here. Update:

```
namespace App\Services;                            ← remove
namespace Modules\BaseModule\App\Services;         ← replace with

use App\Contracts\BaseServiceInterface;            ← remove
use Modules\BaseModule\App\Contracts\BaseServiceInterface;   ← replace with

use App\Repositories\CustomBaseRepository;         ← remove
use Modules\BaseModule\App\Repositories\CustomBaseRepository; ← replace with
```

No logic changes.

---

### 3c. `Modules/BaseModule/App/Http/Controllers/BaseController.php`

**Move** `app/Http/Controllers/BaseController.php` here. Update:

```
namespace App\Http\Controllers;                               ← remove
namespace Modules\BaseModule\App\Http\Controllers;            ← replace with

use App\Contracts\BaseServiceInterface;                       ← remove
use Modules\BaseModule\App\Contracts\BaseServiceInterface;    ← replace with
```

Keep `use App\Http\Controllers\Controller;` — that stays as-is (it is Laravel's base controller in
`app/Http/Controllers/Controller.php`, not one of the files being moved).
Keep `use App\Traits\ApiResponseTrait;` — stays as-is.

No logic changes.

---

### 3d. `Modules/BaseModule/App/Repositories/CustomBaseRepository.php`

**Move** `app/Repositories/CustomBaseRepository.php` here **AND** apply all the file-handling
improvements listed below.

#### Namespace update

```
namespace App\Repositories;                        ← remove
namespace Modules\BaseModule\App\Repositories;     ← replace with
```

Keep `use App\Traits\UploadFileTrait;` as-is.

#### Bug fix + multi-file support

The current `createOne()` has a **critical bug**: it calls `$this->model->create($data)` first, then
attempts to upload the image — but the image path is never saved to the database. Fix this and add
multi-file support via an override hook.

##### Add `fileFields()` hook

```php
/**
 * Map of [ requestInputName => modelAttributeName ] for file uploads.
 * Override in subclasses to handle additional file fields.
 *
 * Examples:
 *   ['image' => 'image']                         — single image
 *   ['image' => 'image', 'cover' => 'cover_image'] — two files
 *   ['avatar' => 'avatar', 'document' => 'doc_path'] — different names
 */
protected function fileFields(): array
{
    return ['image' => 'image'];
}
```

##### Rewrite `createOne()`

Upload all files declared in `fileFields()` **before** calling `$this->model->create()`:

```php
public function createOne(array $data)
{
    try {
        DB::beginTransaction();
        foreach ($this->fileFields() as $inputKey => $attributeKey) {
            if (request()->hasFile($inputKey)) {
                $data[$attributeKey] = $this->uploadFile(
                    request()->file($inputKey),
                    $this->model->getFilesDirectory()
                );
            }
        }
        $created = $this->model->create($data);
        DB::commit();
        return $created;
    } catch (\Throwable $th) {
        DB::rollBack();
        return false;
    }
}
```

##### Rewrite `updateOne()`

Delete the old file for each field before uploading the replacement:

```php
public function updateOne(array $data, $id)
{
    try {
        DB::beginTransaction();
        $model = $this->model->findOrFail($id);
        foreach ($this->fileFields() as $inputKey => $attributeKey) {
            if (request()->hasFile($inputKey)) {
                if ($model->{$attributeKey}) {
                    $this->deleteFile($model->{$attributeKey});
                }
                $data[$attributeKey] = $this->uploadFile(
                    request()->file($inputKey),
                    $this->model->getFilesDirectory()
                );
            }
        }
        $updated = $model->update($data);
        DB::commit();
        return $updated;
    } catch (\Throwable $th) {
        DB::rollBack();
        return false;
    }
}
```

##### Rewrite `deleteOne()`

Iterate all **attribute names** (values of `fileFields()`) to clean up every file, not just `image`:

```php
public function deleteOne($id)
{
    try {
        DB::beginTransaction();
        $model = $this->model->findOrFail($id);
        foreach (array_values($this->fileFields()) as $attributeKey) {
            if ($model->{$attributeKey}) {
                $this->deleteFile($model->{$attributeKey});
            }
        }
        $deleted = $model->delete();
        DB::commit();
        return $deleted;
    } catch (\Throwable $th) {
        DB::rollBack();
        return false;
    }
}
```

##### Add `uploadMultipleFiles()` helper

```php
/**
 * Upload multiple files from an array-type request input.
 * Returns an array of stored paths.
 */
protected function uploadMultipleFiles(string $inputKey, string $directory): array
{
    $paths = [];
    if (request()->hasFile($inputKey)) {
        foreach ((array) request()->file($inputKey) as $file) {
            $paths[] = $this->uploadFile($file, $directory);
        }
    }
    return $paths;
}
```

---

### 3e. `Modules/BaseModule/App/Exports/BaseExportFile.php` — NEW FILE

Create this abstract class. All 9 existing export files will extend it.

```php
<?php

declare(strict_types=1);

namespace Modules\BaseModule\App\Exports;

use App\Traits\FormatsExportDateTimeTrait;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

abstract class BaseExportFile implements
    FromQuery,
    ShouldAutoSize,
    WithChunkReading,
    WithHeadings,
    WithMapping,
    WithStyles
{
    use Exportable, FormatsExportDateTimeTrait;

    public function __construct(
        protected array $filters = [],
        protected int $chunkSize = 1000,
    ) {}

    abstract public function query(): Builder;
    abstract public function headings(): array;

    /** @param mixed $row */
    abstract public function map($row): array;

    public function chunkSize(): int
    {
        return $this->chunkSize;
    }

    public function styles(Worksheet $sheet): array
    {
        $lastColumn = $this->getLastColumnLetter();

        return [
            1 => ['font' => ['bold' => true]],
            "A1:{$lastColumn}1" => [
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => 'E2E8F0'],
                ],
            ],
        ];
    }

    /**
     * Derive the last column letter from the heading count so subclasses
     * do not need to hardcode ranges like 'A1:S1' or 'A1:Q1'.
     */
    protected function getLastColumnLetter(): string
    {
        return Coordinate::stringFromColumnIndex(count($this->headings()));
    }
}
```

---

## Step 4 — Delete old `app/` files

After all consumers are updated, **delete** these four files:

- `app/Http/Controllers/BaseController.php`
- `app/Contracts/BaseServiceInterface.php`
- `app/Services/BaseService.php`
- `app/Repositories/CustomBaseRepository.php`

Do NOT delete anything else under `app/` (traits, other controllers, helpers, etc.).

---

## Step 5 — Update all consumer files

Every file that currently imports from the old `App\*` namespaces must be updated.
The full list (from `git grep`) is:

### Contracts (`BaseServiceInterface`)

| File | Change |
|---|---|
| `Modules/Admin/App/Contracts/AdminServiceInterface.php` | `use App\Contracts\BaseServiceInterface` → `use Modules\BaseModule\App\Contracts\BaseServiceInterface` |
| `Modules/User/App/Contracts/UserServiceInterface.php` | same swap |
| `Modules/Tenant/App/Contracts/TenantServiceInterface.php` | same swap |
| `Modules/Tenant/App/Contracts/TenantAdminServiceInterface.php` | same swap |

### Services (`BaseService`)

| File | Change |
|---|---|
| `Modules/Admin/App/Services/AdminService.php` | `use App\Services\BaseService` → `use Modules\BaseModule\App\Services\BaseService` |
| `Modules/User/App/Services/UserService.php` | same swap |
| `Modules/Tenant/App/Services/TenantService.php` | same swap |
| `Modules/Tenant/App/Services/TenantAdminService.php` | same swap |

### Repositories (`CustomBaseRepository`)

| File | Change |
|---|---|
| `Modules/Admin/App/Repositories/AdminRepository.php` | `use App\Repositories\CustomBaseRepository` → `use Modules\BaseModule\App\Repositories\CustomBaseRepository` |
| `Modules/Admin/App/Repositories/RoleRepository.php` | same swap |
| `Modules/User/App/Repositories/UserRepository.php` | same swap |
| `Modules/Tenant/App/Repositories/TenantRepository.php` | same swap |
| `Modules/Tenant/App/Repositories/TenantAdminRepository.php` | same swap |
| `Modules/Tenant/App/Repositories/TenantBranchRepository.php` | same swap |
| `Modules/Tenant/App/Repositories/TenantRoleRepository.php` | same swap |
| `Modules/Core/App/Repositories/ColorRepository.php` | same swap |
| `Modules/Core/App/Repositories/SupportTicketRepository.php` | same swap |
| `Modules/Core/App/Repositories/TagRepository.php` | same swap |

### Controllers (`BaseController`)

All module controllers that currently extend `App\Http\Controllers\Controller` **and** contain a
duplicated `internalServerErrorResponse` private method should be updated to extend
`Modules\BaseModule\App\Http\Controllers\BaseController` instead. See note below.

---

## Step 6 — Update existing Export files to extend `BaseExportFile`

Update these 8 files (the 9th — `ContactMessageReportExport` — has `WithColumnFormatting` and keeps
its own `implements` list, but can still extend `BaseExportFile` and override `styles()`):

**For each file**, replace:

```php
// BEFORE
class XxxExport implements FromQuery, ShouldAutoSize, WithChunkReading, WithHeadings, WithMapping, WithStyles
{
    use Exportable, FormatsExportDateTimeTrait;

    public function __construct(
        protected array $filters = [],
        protected int $chunkSize = 1000
    ) {}
    ...
    public function chunkSize(): int { return $this->chunkSize; }
    public function styles(Worksheet $sheet): array { ... } // generic header styling
}
```

```php
// AFTER
use Modules\BaseModule\App\Exports\BaseExportFile;

class XxxExport extends BaseExportFile
{
    // Remove: constructor, chunkSize(), styles(), use Exportable, use FormatsExportDateTimeTrait
    // Keep only: query(), headings(), map()
    // Keep styles() ONLY if it adds something beyond the default (e.g. WithColumnFormatting)
}
```

**Files to simplify:**

| File | Keep `styles()`? |
|---|---|
| `Modules/Admin/App/Exports/AdminsExport.php` | No — remove, use base default |
| `Modules/User/App/Exports/UsersExport.php` | No — remove, use base default |
| `Modules/Tenant/App/Exports/TenantsExport.php` | No |
| `Modules/Tenant/App/Exports/TenantBranchesExport.php` | No |
| `Modules/Tenant/App/Exports/TenantAdminsExport.php` | No |
| `Modules/Area/App/Exports/CitiesExport.php` | No |
| `Modules/Area/App/Exports/StatesExport.php` | No |
| `Modules/Core/App/Exports/UserReportExport.php` | No |
| `Modules/Core/App/Exports/ContactMessageReportExport.php` | **Yes** — overrides with `WithColumnFormatting` |

For `ContactMessageReportExport`, also add `WithColumnFormatting` to the class but it can still
extend `BaseExportFile` to inherit constructor, chunkSize, Exportable, and FormatsExportDateTimeTrait:

```php
class ContactMessageReportExport extends BaseExportFile implements WithColumnFormatting
{
    public function columnFormats(): array { ... } // keep as-is
    public function styles(Worksheet $sheet): array { ... } // keep override
}
```

---

## Step 7 — Migrate `BaseModuleServiceProvider.php`

`BaseModuleServiceProvider` does **not** need to bind any interfaces (these are abstract classes, not
concrete implementations). It should however register no routes (the module has no endpoints). Leave
the service provider as-is — no changes needed.

---

## Implementation Order

1. Fix `Modules/BaseModule/composer.json`, run `composer dump-autoload`
2. Create `Modules/BaseModule/App/Contracts/BaseServiceInterface.php`
3. Create `Modules/BaseModule/App/Services/BaseService.php`
4. Create `Modules/BaseModule/App/Http/Controllers/BaseController.php`
5. Create `Modules/BaseModule/App/Repositories/CustomBaseRepository.php` (with file-handling fixes)
6. Create `Modules/BaseModule/App/Exports/BaseExportFile.php`
7. Update all Contracts consumers (Step 5, Contracts table)
8. Update all Services consumers (Step 5, Services table)
9. Update all Repositories consumers (Step 5, Repositories table)
10. Update all Export files (Step 6)
11. Delete old `app/` base files (Step 4)
12. Run `composer dump-autoload` again
13. Run `php artisan test` — all tests must pass
14. Run `./vendor/bin/pint` — enforce code style

---

## Constraints

- `declare(strict_types=1)` in every new/modified file
- Keep `use App\Traits\UploadFileTrait` and `use App\Traits\ApiResponseTrait` as-is — those traits
  stay in `app/Traits/` and are NOT moved
- Keep `use App\Http\Controllers\Controller` in `BaseController.php` — Laravel's base controller
  stays in `app/Http/Controllers/Controller.php`
- Do NOT rename any routes, route files, or public method names on controllers
- Do NOT touch `app/Traits/`, `app/Helpers/`, `app/Providers/`, or any non-base file under `app/`
- The `BaseModule` has no routes, no models, no migrations — those directories stay empty
- After deletion of old `app/` files, no file in the project should import from
  `App\Contracts\BaseServiceInterface`, `App\Services\BaseService`, `App\Repositories\CustomBaseRepository`,
  or `App\Http\Controllers\BaseController`
