---
name: write-migration
description: "Use this skill when writing database migrations for this Laravel modular monolith. Trigger when asked to: create a migration, add columns, create a new table, add a translation table, or modify an existing table. Covers naming conventions, column types, indexes, foreign keys, module migration placement, and migration order."
---

# Database Migration Writing

You are writing database migrations for this Laravel 12 Modular Monolith.

## Migration Location

Migrations live inside each module:
```
Modules/{Module}/Database/Migrations/{timestamp}_create_{table}_table.php
```

NOT in `database/migrations/` — those are for framework-level tables only.

## Running Migrations

```bash

# Run all module migrations in dependency order, then base migrations

php artisan module:migrate-ordered
php artisan migrate

# Fresh (wipes DB and re-runs everything)

php artisan module:migrate-fresh-ordered

# Single module only

php artisan module:migrate {ModuleName}
```

## Standard Table Migration

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('{table}', function (Blueprint $table) {
            $table->id();

            // Foreign keys
            $table->foreignId('{parent}_id')->constrained('{parents}')->cascadeOnDelete();

            // Status (used by HasActiveScope — 1 = active, 0 = inactive)
            $table->tinyInteger('status')->default(1);

            // User-initiated soft deletion (NOT Laravel SoftDeletes)
            $table->timestamp('deleted_by_user_at')->nullable();

            // Audit columns (populated by Observer)
            $table->foreignId('created_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('admins')->nullOnDelete();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('{table}');
    }
};
```

## Translation Table Migration (for translatable models)

```php
Schema::create('{table}_translations', function (Blueprint $table) {
    $table->id();
    $table->foreignId('{model}_id')->constrained('{table}')->cascadeOnDelete();
    $table->string('locale', 10);
    $table->string('name');          // translatable fields
    $table->string('description')->nullable();
    $table->unique(['{model}_id', 'locale']);
    $table->timestamps();
});
```

## Add Columns Migration

```php
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('{table}', function (Blueprint $table) {
            $table->string('new_column')->after('existing_column')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('{table}', function (Blueprint $table) {
            $table->dropColumn('new_column');
        });
    }
};
```

## Common Column Types

```php
// Strings
$table->string('name');
$table->string('slug')->unique();
$table->text('description')->nullable();
$table->longText('content')->nullable();

// Numbers
$table->unsignedInteger('count')->default(0);
$table->decimal('price', 10, 2);
$table->tinyInteger('status')->default(1);   // HasActiveScope expects this

// Dates
$table->date('birth_date')->nullable();
$table->timestamp('verified_at')->nullable();

// Enums — use tinyInteger with comment, not enum type
$table->tinyInteger('type')->default(1)->comment('1=type_a,2=type_b');

// JSON
$table->json('metadata')->nullable();

// Files
$table->string('image')->nullable();         // stores S3 path

// Foreign keys
$table->foreignId('user_id')->constrained()->cascadeOnDelete();
$table->foreignId('tenant_id')->nullable()->constrained()->nullOnDelete();
```

## Module Dependency Order

Migrations must respect the module order so foreign keys resolve:
```
Admin → Area → Driver → Vehicle → Tenant → User → Core → HR → TenantRoute → Trip → Maintenance → Notification → Announcement
```

If your table has a foreign key to another module's table, ensure the referenced module comes earlier in the order.

## Naming Conventions

| Type | Pattern | Example |
|------|---------|---------|
| Create table | `create_{table}_table` | `create_vehicles_table` |
| Add column | `add_{column}_to_{table}_table` | `add_notes_to_trips_table` |
| Modify column | `modify_{column}_in_{table}_table` | `modify_status_in_drivers_table` |
| Translation table | `create_{table}_translations_table` | `create_vehicles_translations_table` |
| Pivot/junction | `create_{table_a}_{table_b}_table` | `create_trip_drivers_table` |

## Important Rules

- Always implement both `up()` and `down()` methods
- When modifying a column, include ALL previously defined attributes to avoid dropping them
- Use `cascadeOnDelete()` for required foreign keys, `nullOnDelete()` for optional
- Never use Laravel's `SoftDeletes` — use `deleted_by_user_at` nullable timestamp
- Always add `created_by` and `updated_by` audit columns for models with Observers
- After writing the migration: `php artisan module:migrate-ordered && php artisan migrate`