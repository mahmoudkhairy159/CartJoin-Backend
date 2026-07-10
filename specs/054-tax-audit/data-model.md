# Data Model: Tax Module Audit

## Modified Migration

### `taxes` — uniqueness constraint fix

| Change | Before | After |
|---|---|---|
| `code` uniqueness | `unique()` (global) | `unique(['tenant_id', 'code'])` |

New migration `Modules/Tax/database/migrations/2026_07_10_xxxxxx_fix_taxes_code_unique_per_tenant.php`:
- `up()`: drop the existing global unique index on `code`; add a composite
  unique index on `['tenant_id', 'code']`.
- `down()`: drop the composite index; restore the global unique index on
  `code` (matching Constitution Principle V's requirement for a working
  `down()`).

No other schema changes. `products.tax_class_id` is left in place, unused,
documented as a dormant column pending a future tax-class feature (per
Clarifications) — not dropped, not backfilled.

## New Contract (no schema)

### `TaxResolverInterface`

| Method | Signature | Behavior |
|---|---|---|
| `resolveRate` | `resolveRate(int $tenantId): ?string` | Returns the rate (decimal string, matching `Tax.rate`'s `decimal:4` cast) of the tenant's most recent active `Tax` row, or `null` if none exists — identical selection logic to `TaxStage`'s current no-class-filter branch. |

Implemented by `TaxResolverService` (new, thin — delegates to a query
equivalent to `Tax::query()->where('tenant_id', $tenantId)->where('is_active',
true)->orderByDesc('id')->first()`), bound in `TaxServiceProvider`.

## Entities (existing, unchanged)

### `Tax` (`taxes` table)

No field changes — only the `code` index changes (see above). Model class
itself is untouched; `TaxResolverService` queries the same table but through
Tax's own namespace, not from Pricing.

### `TaxTranslation` (`tax_translations` table)

No changes.

## Consumer Change (no schema)

### `Modules\Pricing\App\Services\Stages\TaxStage`

- Removes `use Modules\Tax\App\Models\Tax;` and both inline `Tax::query()`
  calls.
- Constructor/method now resolves `TaxResolverInterface` from the container
  and calls `resolveRate($ctx->tenantId)` for the general-rate case.
- Removes `taxClassIdFor()` and the class-specific branch of `resolveRate()`
  entirely (REQ-054-004) — the class-specific `Tax` lookup is deleted, not
  routed through the new interface, since the interface itself doesn't expose
  a class parameter (per R4 in research.md).
- Exclusive/inclusive tax-mode math (lines computing `$taxAmount`/`$subtotal`)
  is unchanged.
