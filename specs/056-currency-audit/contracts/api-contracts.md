# API Contract: Currency Module Audit

No HTTP route, guard, or ACL changes. Currency's existing four-guard
CRUD/dropdown surface is unchanged.

## Internal Contract Addition (no HTTP surface)

### `Modules\Currency\App\Contracts\CurrencyServiceInterface` (extended)

```php
interface CurrencyServiceInterface extends BaseServiceInterface
{
    // ...existing methods unchanged...

    /**
     * Resolve a currency by preferred code, falling back to the first
     * available currency if the preferred code doesn't exist. Never throws;
     * returns null only if no currency rows exist at all.
     */
    public function findDefault(string $preferredCode): ?Currency;
}
```

Consumed internally by `Modules\Cart\App\Services\CartService` via
container/constructor resolution — not exposed as an HTTP endpoint. Mirrors
the producer-owns-the-contract pattern from `054-tax-audit`'s
`TaxResolverInterface`, reusing an existing interface rather than
introducing a second one.
