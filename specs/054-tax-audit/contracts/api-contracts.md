# API Contract: Tax Module Audit

No route, guard, or ACL changes. Tax's existing four-guard CRUD/dropdown/
export surface is unchanged and unaudited-for-defects here (already sound).

## Internal Contract (no HTTP surface)

### `Modules\Tax\App\Contracts\TaxResolverInterface`

```php
interface TaxResolverInterface
{
    /**
     * Resolve the active tax rate for a tenant, or null if none is active.
     */
    public function resolveRate(int $tenantId): ?string;
}
```

Consumed internally by `Modules\Pricing\App\Services\Stages\TaxStage` via
container resolution (`app(TaxResolverInterface::class)` or constructor
injection) — not exposed as an HTTP endpoint. This is the same pattern as
Shipping's `CarrierInterface` and Inventory's `InventoryServiceInterface`:
a real, already-implemented producer's contract, consumed directly (not a
lazy/`FeatureUnavailableException` port).

## Migration Contract

`Modules/Tax/database/migrations/2026_07_10_xxxxxx_fix_taxes_code_unique_per_tenant.php`
— schema-only change, no route impact. See `data-model.md` for the exact
index change and reversible `down()`.
