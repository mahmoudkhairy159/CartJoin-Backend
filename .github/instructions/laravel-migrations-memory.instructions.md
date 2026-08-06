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
- Morphs (`morphs` / `nullableMorphs`): `{table}_{name}_type_{name}_id_index`

Long table names plus multi-column composites, nested relation FKs, or long morph prefixes often exceed 64 chars — e.g. `loyalty_program_versions_tenant_id_loyalty_program_id_version_number_unique` (75), `order_loyalty_redemption_allocations_order_loyalty_redemption_id_foreign` (72), and `wallet_accounts_status_changed_by_type_status_changed_by_id_index` (65).

**Always pass an explicit short name** when the default would exceed 64 (prefer ≤ 48 for headroom; treat ≥ 58 as at-risk):

```php
// ❌ DON'T — auto name may exceed MySQL's 64-char limit
$table->unique(['tenant_id', 'loyalty_program_id', 'version_number']);
$table->foreignId('order_loyalty_redemption_id')->constrained('order_loyalty_redemptions');
$table->nullableMorphs('status_changed_by');

// ✅ DO — keep custom names ≤ 64 chars
$table->unique(
    ['tenant_id', 'loyalty_program_id', 'version_number'],
    'lpv_tenant_program_version_uq'
);
$table->index(['tenant_id', 'loyalty_account_id', 'status'], 'lrr_tenant_acct_status_idx');
$table->unsignedBigInteger('order_loyalty_redemption_id');
$table->foreign('order_loyalty_redemption_id', 'olra_redemption_fk')
    ->references('id')->on('order_loyalty_redemptions')
    ->cascadeOnDelete();
$table->nullableMorphs('status_changed_by', 'wa_status_changed_by_idx');
// down(): $table->dropMorphs('status_changed_by', 'wa_status_changed_by_idx');
```

- Prefer abbreviated prefixes (`lpv_`, `ltx_`, `olr_`, `olra_`, `wa_`, `wrc_`) over full table names.
- Suffix with `_uq` / `_idx` / `_fk` for clarity.
- When `down()` drops a custom-named index/FK/morph, drop **by that name** — `dropUnique(['col1','col2'])` / `dropForeign(['col'])` / `dropMorphs('name')` rebuild the *default* name and will miss (or wrongly target) the custom one. For custom FKs use `dropForeign('olra_redemption_fk')`; for morphs pass the same second arg to `dropMorphs`.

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

## Cannot drop index needed by a foreign key (MySQL 1553)

MySQL error `1553 Cannot drop index '…': needed in a foreign key constraint` means InnoDB is using that index to satisfy an FK (often a composite whose left column matches the FK, e.g. `(tenant_id, status)` supporting `tenant_id`).

Even when another suitable index exists, InnoDB may keep the FK pinned to the old one. Dropping a column that participates in the index triggers the same failure.

**Safe order:**

1. Create the replacement index/unique (must left-prefix the FK column)
2. Drop the foreign key
3. Drop the obsolete index (or the column that forces the index drop)
4. Re-add the foreign key

```php
// ❌ DON'T — drop the only (or currently pinned) tenant_id-leading index while FK exists
$table->dropUnique(['tenant_id', 'user_id']);
$table->dropIndex('wallet_accounts_tenant_id_status_index');

// ✅ DO
$table->unique(['tenant_id', 'user_id', 'currency_id'], 'wallet_accounts_tenant_user_currency_unique');
$table->dropForeign(['tenant_id']);
$table->dropUnique(['tenant_id', 'user_id']);
$table->dropIndex('wallet_accounts_tenant_id_status_index');
$table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
```
