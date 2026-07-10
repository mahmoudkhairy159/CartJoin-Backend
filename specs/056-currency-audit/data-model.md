# Data Model: Currency Module Audit

No new migrations. No schema changes — this audit is a service-layer
redirection only.

## Modified Contract

### `CurrencyServiceInterface` (`Modules/Currency/App/Contracts/CurrencyServiceInterface.php`)

| Method | Signature | Behavior |
|---|---|---|
| `findByCode` | *(existing, unchanged)* `findByCode(string $code)` | Throws when not found — unchanged. |
| `findDefault` | *(new)* `findDefault(string $preferredCode): ?Currency` | Returns the currency matching `$preferredCode` if it exists, else the first `currencies` row ordered by `id`; returns `null` only if the table is entirely empty (Cart's own `\RuntimeException` terminal case is unchanged, thrown by Cart itself when this returns `null`). |

Implemented in `Modules\Currency\App\Services\CurrencyService`, delegating
to `CurrencyRepository` — no new repository method needed if
`CurrencyRepository` already exposes generic `findBy`/`first`-style access;
otherwise a small addition to `CurrencyRepository` mirroring its existing
`findByCode()` support.

## Consumer Change (no schema)

### `Modules\Cart\App\Services\CartService::resolveCurrencyId()`

- Removes `use Modules\Currency\App\Models\Currency;`.
- Resolves `CurrencyServiceInterface` (constructor injection or container
  resolution, consistent with Cart's existing dependency style) and calls
  `findDefault($code)` instead of the two inline `Currency::` queries.
- Behavior for both the found and not-found-fallback cases is unchanged
  (same currency ends up selected); only the code path changes.

## Entities (existing, unchanged)

### `Currency` (`currencies` table)

No field changes. `CurrencyTranslation` — no changes.
