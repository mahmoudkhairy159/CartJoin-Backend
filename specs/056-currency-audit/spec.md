# Currency Module — Audit

> **Status**: Draft
> **Spec Type**: AUDIT
> **Phase**: Finance (Tier 8, per `specs/SPEC-KIT-BACKLOG.md`)
> **Feature ID**: 056
> **Module**: `Modules/Currency/`

## Overview

Currency is the platform-level ISO 4217 currency catalog — deliberately not
tenant-scoped, since a currency (`USD`, `EUR`, ...) is global reference data
referenced by FK from every module dealing with money. Admin owns the only
write surface; Tenant/Vendor/User surfaces are correctly read-only. This
audit is not about Currency's own CRUD/ACL/guard setup, which is sound and
already self-documents its deliberate non-tenant-scoping — it covers one
confirmed cross-module architecture violation, found by reading the actual
consumer code, mirroring the pattern just closed in `054-tax-audit`.

## Problem / Current State

**Confirmed defect — Module-First Architecture (Principle II) violation.**
`Modules\Cart\App\Services\CartService::resolveCurrencyId()` directly
imports `Modules\Currency\App\Models\Currency` and queries it —
`Currency::where('code', $code)->first() ?? Currency::query()->orderBy('id')
->first()` — to resolve a new cart's currency. Currency already exposes
exactly the capability Cart needs through its own contract:
`CurrencyServiceInterface::findByCode(string $code)`. Cart bypasses that
contract entirely and reaches into Currency's Model layer directly, the same
class of violation just fixed in Tax/Pricing (`054-tax-audit`).

Unlike Tax's case, Currency does **not** need a new interface method —
`findByCode()` already exists and does the lookup Cart needs. The one gap is
behavioral: `CurrencyServiceInterface::findByCode()` throws when the code
isn't found, while Cart's current fallback logic silently falls back to "the
first currency row" instead. The fix must preserve Cart's existing
fallback-to-first-row behavior (a deliberate degrade-gracefully choice, not
itself a bug) while routing both the primary lookup and the fallback through
Currency's own service layer instead of its Model.

**Documentation drift.** `documentation/modules/currency.md` lists Cart as a
module whose currency reference is "still planned" ("Modules that will
reference `currency_id` ... are still planned"). Cart is, in fact, already
fully implemented and already consumes `currency_id` today — the doc is
stale, and (like Tax's doc) doesn't reflect the real, already-existing
cross-module integration or its current architectural gap.

## Outcome

- `CurrencyServiceInterface` gains one addition:
  `findDefault(string $fallbackCode): ?Currency` (or equivalent), returning
  the fallback currency (by preferred code if active, else the first active
  row) without throwing — replacing Cart's inline `?? Currency::query()->...`
  fallback logic.
- `Cart\CartService::resolveCurrencyId()` resolves `CurrencyServiceInterface`
  from the container and calls `findByCode()`/the new fallback method instead
  of importing `Modules\Currency\App\Models\Currency` directly.
- `documentation/modules/currency.md`'s stale "still planned" line for Cart
  is corrected to describe the real, current (post-fix, compliant) state.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Platform Admin | `admin-api` | Full currency CRUD + activate/deactivate | Global (no tenant scope — platform reference data) |
| Tenant Admin | `tenant-api` | Read-only browse + dropdown (for `tenant_settings.currency_id` selection) | Global catalog, read-only |
| Vendor Admin | `vendor-api` | Read-only (pricing/FX context) | Global catalog, read-only |
| Customer | `user-api` | Read-only (storefront display) | Global catalog, read-only |
| *(internal)* Cart module | — | Resolves a currency by code, with a safe fallback, when creating a new cart | N/A — internal consumer |

## User Stories

- As a **Cart module maintainer**, I want currency resolution to go through Currency's own service contract, so that Currency's own business rules (e.g. `is_active` filtering, future soft-deactivation semantics) aren't silently bypassed by a raw model query living in a different module.
- As a **developer reading `documentation/modules/currency.md`**, I want the doc to reflect that Cart already consumes this module, so that I don't waste time treating a real integration as a future task.

## Functional Requirements

### Cross-Module Consumer Fix

**REQ-056-001**: `Cart\CartService::resolveCurrencyId()` resolves the
requested currency via `CurrencyServiceInterface::findByCode()` (catching its
not-found exception) rather than querying `Modules\Currency\App\Models\Currency`
directly.
- Acceptance: `CartService.php` contains no reference to
  `Modules\Currency\App\Models\Currency`; behavior for a valid configured
  default currency code is unchanged (same currency resolved).

**REQ-056-002**: `CurrencyServiceInterface` gains a fallback-lookup method
(no-throw) that Cart's existing "first active currency row" degrade-gracefully
behavior consumes, preserving that exact fallback semantics without Cart
querying the `Currency` model directly for it either.
- Acceptance: A cart created when the configured default currency code
  doesn't exist in the `currencies` table still succeeds, resolving to the
  same "first row" currency as before the fix — same outcome, compliant
  code path.

### Documentation Correction

**REQ-056-003**: `documentation/modules/currency.md`'s claim that Cart's
`currency_id` reference is "still planned" is corrected to reflect that Cart
already consumes Currency today (via the compliant contract, post-fix).
- Acceptance: The doc no longer lists Cart under "still planned" consumers.

## Compliance Gaps

| Gap | Source | Severity |
|---|---|---|
| `Cart\CartService::resolveCurrencyId()` queries `Modules\Currency\App\Models\Currency` directly instead of through `CurrencyServiceInterface` | Constitution Principle II (Module-First Architecture) | Medium |
| `documentation/modules/currency.md` lists Cart as "still planned" when it is already a real, live consumer | Documentation drift | Low |

## Success Criteria

- Cart's currency resolution (both the primary lookup and the fallback) goes
  through a contract Currency owns, not a direct cross-module model query.
- A cart's currency resolution outcome (which currency ends up selected, in
  both the found and not-found-fallback cases) is unchanged from today's
  behavior.

## Tenant Isolation Rules

- N/A for Currency's own data — `currencies` is deliberately global,
  platform-level reference data with no `tenant_id`, already correctly
  documented in-code (`CurrencyController`'s own class docblock) and in
  `documentation/modules/currency.md`. This audit found no isolation gap;
  Currency's non-tenant-scoping is a confirmed-correct design decision, not
  an oversight.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| `Currency` | A platform-level ISO 4217 currency (code, symbol, exchange rate, active flag) | No — global reference data |
| `CurrencyTranslation` | Translatable currency name/attributes | No (via parent) |

## Reference Modules

- `Tax` (`054-tax-audit`) — the same producer-owns-the-contract fix pattern applied to a different cross-module Model-layer reach-through (Pricing → Tax there; Cart → Currency here).

## Documentation Sources

- `documentation/modules/currency.md`
- `.specify/memory/constitution.md` (Principle II)
- `Modules/Cart/App/Services/CartService.php` (actual consumer code — source of the confirmed defect)

## Edge Cases

- The configured default currency code (`config('cart.default_currency')`)
  doesn't exist in `currencies` at all (e.g. misconfiguration) — falls back
  to the first active currency row via the new no-throw method, same as
  today's behavior, just routed through the service layer.
- No currency rows exist at all (empty table / pre-seed state) — both before
  and after this fix, `resolveCurrencyId()` throws
  `\RuntimeException('No currency is configured...')`; this fix does not
  change that terminal case.

## Assumptions

- Adding one no-throw fallback method to `CurrencyServiceInterface` is
  preferable to having Cart catch `findByCode()`'s exception and then make a
  second raw query for "first active row" — a single clean contract method
  is simpler than exception-driven control flow across a module boundary.
- No `is_active` filtering change is introduced — the fix preserves whatever
  active/inactive semantics `resolveCurrencyId()` already has today; if
  today's raw query doesn't filter by `is_active`, the replacement contract
  method doesn't either (out of scope to fix a business-rule question that
  wasn't part of the confirmed defect).

## Dependencies

- **Requires**: None — `CurrencyServiceInterface` already exists; this adds one method to it.
- **Affects**: `Cart` (`Modules/Cart/App/Services/CartService.php`) — the one file outside `Modules/Currency` this audit modifies.
- **Enables**: Consistent producer-owns-the-contract pattern across the finance tier, alongside Tax (054).

## Out of Scope

- Any change to Currency's own CRUD/ACL/guard surface — confirmed sound, not touched.
- Multi-currency FX conversion logic (Pricing/Cart converting prices between currencies using `exchange_rate`) — not implemented anywhere today and not part of this defect-closing audit; it's a separate, larger feature (roadmap Phase 20, per `documentation/ecommerce-roadmap.md`).
- Any change to `is_active` filtering semantics in currency resolution — preserved as-is (see Assumptions).

## Clarifications

_(none — the fix's shape follows directly from the existing `findByCode()`
contract; the one new method's behavior is fully specified by "match Cart's
existing fallback exactly," leaving no open decision)_
