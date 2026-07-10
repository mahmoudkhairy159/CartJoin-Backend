# Research: Tax Module Audit

## R1 — Confirming the `tax_class_id` SQL-error defect

**Decision**: Treat this as a confirmed, high-severity live defect, not a
hypothetical.

**Evidence**:
- `Modules/Product/Database/migrations/2026_06_20_050300_create_products_table.php:32` — `$table->unsignedBigInteger('tax_class_id')->nullable();` exists on `products`.
- `Modules/Tax/Database/migrations/2026_06_20_290300_create_taxes_table.php` — no `tax_class_id` column anywhere in the `taxes` schema.
- `grep -rln "TaxClass" Modules` — zero matches. No `TaxClass` model, migration, or table exists.
- `Modules/Pricing/App/Services/Stages/TaxStage.php::resolveRate()` — queries `Tax::query()->where('tax_class_id', $taxClassId)` whenever `taxClassIdFor()` returns non-null (i.e. whenever a product has `tax_class_id` set).

**Rationale**: This query would throw `Illuminate\Database\QueryException`
("Unknown column 'tax_class_id'") the instant it runs, for any product with a
non-null `tax_class_id`. It has not manifested yet purely because nothing in
the codebase currently sets that column (no CRUD writes to it), but the
column is real, nullable, and writable — a single manual update or a future
admin UI would trigger it immediately, in the middle of a customer's
cart/checkout flow.

**Alternatives considered**: Build a minimal `TaxClass` table so the intended
class-specific lookup actually works — rejected for this audit (see spec's
Clarifications: a real tax-class feature is a larger, separate feature
decision, not a defect fix).

## R2 — Tenant-scoped uniqueness convention

**Decision**: `taxes.code` unique index changes from `unique()` to
`unique(['tenant_id', 'code'])`.

**Rationale**: Matches the constitution's explicit rule ("Slugs, SKUs, coupon
codes, etc. are unique per tenant, not globally") and the precedent already
established across the rollout (Coupon, Product SKU, Promotion). `taxes.code`
is functionally the same category of tenant-configurable identifier.

**Alternatives considered**: Leave global uniqueness and instead prefix codes
per-tenant at write time (e.g. `{tenant_id}-VAT`) — rejected as a workaround
that pollutes the stored value instead of fixing the actual constraint;
inconsistent with how every other per-tenant-unique field in this codebase is
handled (constraint-level, not value-mangling).

## R3 — Where the rate-resolution contract should live

**Decision**: `TaxResolverInterface` is owned and bound by `Modules\Tax`,
consumed by `Modules\Pricing` via the container — not a Pricing-owned "lazy
port" (`FeatureUnavailableException` pattern), because Tax is a fully real,
already-implemented module today (unlike Refund-from-OrderReturn's
perspective in `053`). This mirrors Shipping's `CarrierInterface` and
Inventory's already-real `InventoryServiceInterface` consumption pattern in
`053-order-return` — a genuinely-existing producer is hard-bound, not
lazily resolved.

**Rationale**: Constitution Principle II: "producer owns cross-module
interfaces" when the producer already exists. Tax exists and is stable; the
"lazy port" pattern is reserved for producers that are specced-but-unbuilt.

**Alternatives considered**: Have Pricing define and own the interface
(consumer-owned port) — rejected; that pattern is specifically for
not-yet-built producers, and would leave Tax's actual resolution logic
duplicated or drifting from Pricing's copy.

## R4 — Scope of the resolver contract (general rate only, no tax-class)

**Decision**: `TaxResolverInterface::resolveRate(int $tenantId): ?string` —
tenant-only, no `taxClassId` parameter.

**Rationale**: Per Clarifications, building a real tax-class feature is out
of scope; the contract should reflect only the rate-resolution capability
that actually exists and is safe today (general per-tenant rate), not encode
a parameter for a feature that doesn't exist yet. Adding an unused/ignored
parameter would be worse than omitting it — a caller could reasonably expect
it to do something.

**Alternatives considered**: Keep a `$taxClassId` parameter that's silently
ignored, for forward API compatibility — rejected; a parameter that looks
functional but does nothing is a foot-gun, not forward-compatibility. When a
real tax-class feature is built, the interface can gain the parameter then,
alongside the schema that makes it meaningful.

## R5 — Vendor-guard tenant-context check

**Decision**: No code change needed in Tax for this concern.

**Evidence**: `Modules/Tax/App/Http/Controllers/Vendor/TaxController.php`
resolves tenant context through the shared `App\Traits\ResolvesTenantContext`
trait, which was fixed at the shared-trait level in `047-shipping-audit`
(reads `X-Tenant-Id` header for the `vendor-api` guard branch instead of the
nonexistent `VendorAdmin.tenant_id` column). Tax's vendor controller inherits
this fix automatically since it consumes the same shared trait, not a
module-local copy.

**Rationale**: Confirms the audit-time check without duplicating work already
done repo-wide in 047.
