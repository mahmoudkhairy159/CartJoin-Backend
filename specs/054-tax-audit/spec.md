# Tax Module — Audit

> **Status**: Draft
> **Spec Type**: AUDIT
> **Phase**: Finance (Tier 8, per `specs/SPEC-KIT-BACKLOG.md`)
> **Feature ID**: 054
> **Module**: `Modules/Tax/`

## Overview

Tax stores tenant-scoped tax rates (code, percentage, optional country) with
full CRUD, translations, filtering, export, and toggle-active across all four
guards. This audit is **not** about that CRUD surface — it is sound and
matches its own documentation. The audit instead covers two confirmed
cross-module defects found by reading the actual consumer code
(`Modules/Pricing/App/Services/Stages/TaxStage.php`), which the module's own
documentation does not mention at all because the doc was written before
Pricing's checkout-time tax integration existed.

## Problem / Current State

**Confirmed defect 1 — live SQL-error bug, dormant only because the
triggering column is never populated today.** `Pricing\App\Services\Stages\
TaxStage::resolveRate()` runs `Tax::query()->where('tax_class_id',
$taxClassId)` whenever the priced `Product` has a non-null
`products.tax_class_id` (a column that exists on `products` per its own
migration). The `taxes` table migration
(`Modules/Tax/Database/migrations/2026_06_20_290300_create_taxes_table.php`)
has **no `tax_class_id` column at all**, and no `TaxClass` model or table
exists anywhere in the codebase. The moment any product is given a
`tax_class_id`, every cart-recalculate/checkout tax lookup for that product's
line throws a database error instead of computing tax. `products.tax_class_id`
is today a dangling, FK-less, always-null column pointing at a concept that
was never built.

**Confirmed defect 2 — per-tenant uniqueness violation.** `taxes.code` is
declared with a bare `->unique()` constraint, not
`unique(['tenant_id', 'code'])`. This violates the constitution's
per-tenant-uniqueness rule (the same rule that governs SKUs, coupon codes,
and slugs): two different tenants cannot both use the human-readable code
`VAT`, even though each tenant's tax rates are otherwise fully isolated by
`tenant_id`.

**Architectural gap — Module-First Architecture (Principle II).** Pricing's
`TaxStage` queries the `Tax` Eloquent model directly, cross-module, rather
than going through a contract Tax itself owns. Tax already has a
`TaxServiceInterface`/`TaxService`/Repository stack for its own CRUD, but
nothing in that stack is exposed for rate *resolution* — the one thing a
consumer actually needs at checkout time. This is the same
producer-owns-the-interface principle already applied throughout this
rollout (e.g. Shipping's `CarrierInterface`, Payment's dual-interface
pattern with Order).

**Vendor-guard tenant-context check.** The recurring
`App\Traits\ResolvesTenantContext` bug (`vendor-api` branch reading a
nonexistent `VendorAdmin.tenant_id` column, already fixed at the shared-trait
level in `047-shipping-audit`) was checked against Tax's read-only
`Vendor/TaxController`. Since the shared trait itself was already fixed in
047 (not a per-module patch), Tax's vendor controller — which resolves tenant
context through the same shared trait — inherits that fix automatically and
requires no further change here; this audit only needed to confirm the
inheritance, not re-fix the trait.

## Outcome

- `taxes.code`'s uniqueness constraint becomes tenant-scoped
  (`unique(['tenant_id', 'code'])`), matching the SKU/coupon/slug convention
  elsewhere in the codebase.
- Tax module exposes a `TaxResolverInterface` (owned by Tax, implemented by
  `TaxService` or a small dedicated resolver class) with a single
  `resolveRate(int $tenantId): ?string` method, encapsulating exactly the
  general-rate fallback logic `TaxStage` currently inlines.
- `Pricing\TaxStage` is updated to resolve `TaxResolverInterface` from the
  container instead of querying `Tax::query()` directly, removing the
  cross-module Model-layer reach-through.
- The `tax_class_id` mismatch is resolved toward the smallest-schema-change
  option: since no `TaxClass` entity exists anywhere and building one is out
  of scope for this audit, class-specific lookups are removed from the
  resolver's contract for now — `TaxResolverInterface::resolveRate()` returns
  only the general per-tenant rate, and `products.tax_class_id` is left as a
  schema-ready, currently-inert column for a future tax-class feature
  (documented as such, not silently ignored).

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Platform Admin | `admin-api` | Full tax rate CRUD across tenants | All tenants |
| Tenant Admin | `tenant-api` | Full tax rate CRUD | Own tenant |
| Vendor Admin | `vendor-api` | Read-only | Own active tenant workspace |
| Customer | `user-api` | Read-only (dropdown/display) | Own tenant context |
| *(internal)* Pricing module | — | Resolves the applicable rate during checkout pricing | Per tenant, no class filter |

## User Stories

- As a **Tenant Admin**, I want my tax code `VAT` to not collide with another tenant's own `VAT` code, so that tenant-scoped configuration is genuinely isolated.
- As a **Customer**, I want my cart total to always compute successfully, so that a latent schema mismatch never turns into a checkout-blocking error.
- As a **Pricing module maintainer**, I want to resolve tax rates through a contract Tax owns, so that Tax's own rate-resolution logic isn't duplicated or silently diverging across modules.

## Functional Requirements

### Tenant-Scoped Code Uniqueness

**REQ-054-001**: `taxes.code` uniqueness is enforced per-tenant
(`unique(['tenant_id', 'code'])`), not globally.
- Acceptance: Two different tenants can each create a tax row with `code =
  'VAT'`; the same tenant creating a second `VAT` row is rejected.

### Tax Rate Resolution Contract

**REQ-054-002**: Tax module exposes `TaxResolverInterface::resolveRate(int
$tenantId): ?string`, returning the active tax rate for the tenant (or
`null` if none is active), implemented using the same "most recent active
row" selection `TaxStage` already relies on.
- Acceptance: Calling the interface for a tenant with an active tax row
  returns that row's rate; calling it for a tenant with no active row
  returns `null`, matching `TaxStage`'s existing zero-rate fallback
  behavior exactly (no behavior change for the general-rate path).

### Cross-Module Consumer Fix

**REQ-054-003**: `Pricing\TaxStage` resolves tax rates via
`TaxResolverInterface` (container-resolved), not by querying the `Tax`
Eloquent model directly.
- Acceptance: `TaxStage` contains no direct reference to
  `Modules\Tax\App\Models\Tax`; its tax-line computation (exclusive/inclusive
  mode math) is unchanged — only the rate lookup is redirected through the
  interface.

### Dormant `tax_class_id` Column

**REQ-054-004**: The class-specific tax lookup path (querying by
`tax_class_id`) is removed from both `TaxStage` and the new resolver
contract; `products.tax_class_id` is documented as a schema-ready,
currently-unused column pending a future tax-class feature, not silently
dropped or backfilled.
- Acceptance: No code path queries `taxes` by a `tax_class_id` column that
  does not exist; the SQL-error condition described in Problem/Current State
  can no longer occur, because no code attempts that query anymore.

## Compliance Gaps

| Gap | Source | Severity |
|---|---|---|
| `Tax::query()->where('tax_class_id', ...)` in `Pricing\TaxStage` queries a column that does not exist on `taxes` — live SQL error the moment any product has a non-null `tax_class_id` | Code defect (cross-module) | **High** |
| `taxes.code` uses a bare global `unique()` instead of `unique(['tenant_id','code'])` | Constitution per-tenant-uniqueness rule (Principle I) | High |
| Pricing queries Tax's `Model` layer directly instead of through a Tax-owned contract | Constitution Principle II (Module-First Architecture) | Medium |
| `documentation/modules/tax.md` does not mention Pricing's existing `TaxStage` integration at all — describes `TaxCalculationService` as unbuilt "Future" work when checkout-time tax calculation is, in fact, already live (just architecturally misplaced) | Documentation drift | Medium |

## Success Criteria

- Two tenants can each register their own `VAT` tax code without collision.
- No cart/checkout pricing pass can throw a database error due to a
  nonexistent column, regardless of what value is stored on a product's
  `tax_class_id`.
- Pricing's tax-rate lookup goes through a contract owned by Tax, not a
  direct cross-module model query.

## Tenant Isolation Rules

- `taxes` is tenant-scoped via `tenant_id`, always resolved from context
  (authenticated claim / `X-Tenant-Id`), never from the request body — this
  was already correct and unaffected by this audit's findings.
- The corrected `unique(['tenant_id', 'code'])` constraint is itself a
  tenant-isolation fix: it stops one tenant's code choice from being blocked
  by another tenant's unrelated data, which is the specific failure mode the
  constitution's per-tenant-uniqueness rule exists to prevent.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| `Tax` | A tenant's named tax rate, optionally scoped to a country | Yes |
| `TaxTranslation` | Translatable `name` for a `Tax` row | Yes (via parent) |

## Reference Modules

- `Shipping` (`047-shipping-audit`) — the `CarrierInterface` producer-owns-the-contract pattern this spec's `TaxResolverInterface` mirrors.
- `Payment` (`051-payment`) — the dual-interface pattern precedent (a module exposing a narrow contract specifically for a cross-module consumer, distinct from its own internal service interface).

## Documentation Sources

- `documentation/modules/tax.md`
- `documentation/business-rules.md`
- `documentation/multitenancy.md`
- `.specify/memory/constitution.md`
- `Modules/Pricing/App/Services/Stages/TaxStage.php` (actual consumer code — source of the confirmed defects; not itself a documentation source but the ground truth this audit is written against)

## Edge Cases

- A tenant with zero active tax rows — `resolveRate()` returns `null`,
  `TaxStage` already handles this as a zero-rate, non-applied line (no
  behavior change).
- A product with a non-null `tax_class_id` set today (should not exist in
  current data since no UI ever sets it, but if manually seeded) — after this
  fix, the class value is simply ignored by tax resolution rather than
  causing an error; this is a behavior change from "crashes" to "silently
  falls back to the general rate," which is the correct interim behavior
  until a real tax-class feature is built.
- Multiple active tax rows for the same tenant (no country filter matching a
  specific one) — resolver keeps `TaxStage`'s existing "most recent by id"
  tie-break; not a new decision, just preserved.

## Assumptions

- Building a full `TaxClass`/tax-zone entity is out of scope for this audit
  — REQ-054-004 resolves the immediate defect via removal, not by building
  the missing feature, consistent with this rollout's "close the confirmed
  gap, don't invent the deferred feature" convention.
- `TaxStage`'s exclusive/inclusive tax-mode math itself is correct and out of
  scope; only its rate-*sourcing* mechanism changes.
- The vendor-guard tenant-context question required no code change here,
  since 047's shared-trait fix already covers Tax's vendor controller; this
  is noted in the spec for completeness, not as an open task.

## Dependencies

- **Requires**: None — Tax's own CRUD stack is unaffected; this audit only touches the resolver contract and its one consumer.
- **Affects**: `Pricing` (`Modules/Pricing/App/Services/Stages/TaxStage.php`) — the one file outside `Modules/Tax` this audit modifies.
- **Enables**: Removes a live latent defect before `Currency` (056) and later finance-tier modules that may also touch pricing/checkout math.

## Out of Scope

- Building a `TaxClass`/tax-zone/compound-rate engine (deferred per the
  module's own doc to "a later phase" — this audit does not pull that
  work forward).
- Per-tenant `tax_mode` (exclusive/inclusive) sourcing from a real Settings
  value instead of `config('pricing.tenant_tax_mode')` — unrelated to the
  two confirmed defects this audit closes.
- Any change to Tax's own CRUD/export/ACL surface — confirmed sound, not
  touched.

## Clarifications

### Session 2026-07-10

- Q: Since no `TaxClass` entity exists anywhere, should this audit (A) build a minimal `TaxClass` model/table so the existing class-specific lookup works as originally intended, or (B) remove the class-specific lookup path entirely and resolve tax by tenant only, treating `tax_class_id` as a dormant future-feature column? → A: (B) Remove the class-specific lookup for now; building a real tax-class feature is a separate, larger feature decision (rates per class, UI for assigning classes to products, etc.) that doesn't belong in a defect-closing audit — the immediate goal is to stop the live SQL-error risk with the smallest correct change, matching this rollout's established "smallest schema-change / smallest-MVP" resolution philosophy.
