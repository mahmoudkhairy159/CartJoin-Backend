---
description: Workspace learnings for Laravel migrations — MySQL identifier limits, index naming, and rollback safety
applyTo: "**/Database/migrations/**/*.php,**/database/migrations/**/*.php"
---

# Laravel Migrations Memory

Reusable gotchas and conventions for writing MySQL-safe Laravel migrations in this multitenant ecommerce codebase.

## MySQL 64-character identifier limit

MySQL rejects index/unique/constraint/**foreign key** names longer than **64 characters** with `SQLSTATE[42000]: Syntax error or access violation: 1059 Identifier name '…' is too long`.

Laravel auto-generates names as:
- Unique/index: `{table}_{col1}_{col2}_…_{unique|index}`
- Foreign key: `{table}_{column}_foreign`

Long table names plus multi-column composites or long column names (common for tenant-scoped uniques and nested relation FKs) often exceed 64 chars — e.g. `loyalty_program_versions_tenant_id_loyalty_program_id_version_number_unique` (75) and `order_loyalty_redemption_allocations_order_loyalty_redemption_id_foreign` (72).

**Always pass an explicit short name** when the default would exceed 64:

```php
// ❌ DON'T — auto name may exceed MySQL's 64-char limit
$table->unique(['tenant_id', 'loyalty_program_id', 'version_number']);
$table->foreignId('order_loyalty_redemption_id')->constrained('order_loyalty_redemptions');

// ✅ DO — keep custom names ≤ 64 chars (prefer ≤ 48 for headroom)
$table->unique(
    ['tenant_id', 'loyalty_program_id', 'version_number'],
    'lpv_tenant_program_version_uq'
);
$table->index(['tenant_id', 'loyalty_account_id', 'status'], 'lrr_tenant_acct_status_idx');
$table->unsignedBigInteger('order_loyalty_redemption_id');
$table->foreign('order_loyalty_redemption_id', 'olra_redemption_fk')
    ->references('id')->on('order_loyalty_redemptions')
    ->cascadeOnDelete();
```

- Prefer abbreviated prefixes (`lpv_`, `ltx_`, `olr_`, `olra_`) over full table names.
- Suffix with `_uq` / `_idx` / `_fk` for clarity.
- When `down()` drops a custom-named index/FK, drop **by that name** — `dropUnique(['col1','col2'])` / `dropForeign(['col'])` rebuild the *default* name and will miss (or wrongly target) the custom one. For custom FKs use `dropForeign('olra_redemption_fk')`.

Existing project precedent: `loyalty_prog_trans_unique` on `loyalty_program_translations`.

## NOT NULL vs ON DELETE SET NULL

MySQL error `1830 Column '…' cannot be NOT NULL: needed in a foreign key constraint … SET NULL` means the column still has an `ON DELETE SET NULL` (or `ON UPDATE SET NULL`) foreign key. That action requires a nullable column.

**When tightening a nullable FK to required:**

1. Drop the existing foreign key
2. Change the column to `NOT NULL`
3. Re-add the foreign key with a compatible action (`restrictOnDelete()` / `cascadeOnDelete()` — never `nullOnDelete()`)

```php
// ❌ DON'T — change() while SET NULL FK still exists
$table->unsignedBigInteger('loyalty_program_id')->nullable(false)->change();

// ✅ DO
$table->dropForeign(['loyalty_program_id']);
$table->unsignedBigInteger('loyalty_program_id')->nullable(false)->change();
$table->foreign('loyalty_program_id')
    ->references('id')->on('loyalty_programs')
    ->restrictOnDelete();
```

Restore the original nullable + `nullOnDelete()` pair in `down()` in reverse order.
