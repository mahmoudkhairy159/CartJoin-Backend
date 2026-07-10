# Commission Module — Implementation

> **Status**: Draft
> **Spec Type**: IMPLEMENT
> **Phase**: Finance (Tier 8, per `specs/SPEC-KIT-BACKLOG.md`)
> **Feature ID**: 057
> **Module**: `Modules/Commission/`

## Overview

Commission calculates the marketplace's per-tenant-vendor revenue cut on
every vendor sale: a deterministic, auditable rate resolution, an immutable
commission record per order line, and clawback adjustments on refunds. It
feeds `SettlementPayout`, the next module in this tier.

## Problem / Current State

`Modules/Commission/` has real `CommissionRule`, `OrderItemCommission`, and
`CommissionAdjustment` models with filters, matching the doc's schema
exactly — but no Contracts/Services/Repositories/ACL exist. The only wired
controller (`User/CommissionController`) is a default Laravel resource stub
returning view placeholders, despite the doc never describing a User-facing
Commission surface at all — it isn't even the right guard for what this
module's actors are (Admin/Tenant/Vendor per the doc's own Actors table).
Empty Admin/Tenant/Vendor route/controller/request directories.

**Doc-internal inconsistency found and resolved**: the doc's main "Rules"
section states rule precedence as "product > category > vendor > tenant
default," but `commission_rules` has no `product_id` column at all — only
`vendor_id` and `category_id`. The doc's own "Business Feature Brief"
section describes a narrower MVP: "vendor-tenant pivot override → tenant
default → platform default," explicitly deferring category-specific rules
to "Phase 2." Product-level scoping is mentioned nowhere else, has no schema
support, and isn't even listed as a Phase 2 item — it is treated as a plain
documentation error, not a second requirement. This spec builds rate
resolution matching the schema and the Brief's own MVP scope: vendor-specific
rule (optionally category-filtered, since `category_id` already exists on
the table for future use) → tenant-default rule (`vendor_id`/`category_id`
both null) → `tenant_vendors.commission_percentage` → a platform-level
config default (interim source, mirroring `orderreturn.return_window_days`'s
established pattern in `053-order-return`).

**Namespace drift**: the doc's header states `Modules\MarketplaceOperations\App\Commission`,
but the real, implemented namespace is `Modules\Commission\App` — confirmed
via the actual model files. This spec treats the real namespace as
authoritative and corrects the doc.

**Dependency reality**: The doc's Key Workflow #1 assumes an
`OnOrderItemConfirmedListener` reacting to an order-item-confirmed domain
event fired once payment is captured. `Order` (050) and `Payment` (051) are
specced in this rollout but not yet implemented (per this rollout's
human-run `/speckit.implement` rule), and Order's own spec defines no such
domain event at all. This spec exposes `CommissionServiceInterface::calculate()`
as a directly-callable method instead of an event listener bound to a
nonexistent event — Order/Payment can call it directly once built, avoiding
speculative event-architecture for an event that doesn't exist yet.

## Outcome

`Modules/Commission` gains a full Controller→Service→Repository→Contract
stack across Admin/Tenant/Vendor surfaces (no User surface, correcting the
current stray User controller); a `CommissionServiceInterface` implementing
deterministic rate resolution, immutable per-order-item commission snapshots
computed with `bcmath`, and refund-triggered clawback adjustments consumed
lazily from Refund's specced-but-unbuilt `RefundServiceInterface` webhook
path (same lazy-consumption pattern OrderReturn (053) used for Refund).

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Platform Admin | `admin-api` | Manage platform-level default rate (config), cross-tenant commission reports | All tenants |
| Tenant Admin | `tenant-api` | Manage tenant-default and per-vendor/category commission rules, preview effective rate, record manual adjustments | Own tenant |
| Vendor Admin | `vendor-api` | Read own effective rate and earned/withheld commission amounts | Own vendor + active (approved) tenant workspace |

## User Stories

- As a **Tenant Admin**, I want a deterministic, previewable commission rate for any vendor/category combination, so that I can set pricing expectations before a sale happens, not discover the rate after the fact.
- As a **Vendor Admin**, I want to see exactly what commission was taken on each of my sales, so that I can reconcile it against my own records without disputing every line.
- As a **Tenant Admin**, I want a refund to reverse commission via a new adjustment entry, never a silent edit to the original record, so that the commission history stays a complete, auditable ledger.
- As a **maintainer**, I want Commission's calculation method directly callable (not event-bound), so that Order/Payment (050/051) can invoke it once built without this spec depending on a domain event that doesn't exist yet.

## Functional Requirements

### Rate Resolution

**REQ-057-001**: `CommissionServiceInterface::resolveRate(int $tenantId, int $vendorId, ?int $categoryId = null)` resolves the applicable commission rate deterministically: the highest-`priority` active `CommissionRule` matching `vendor_id` (optionally further matching `category_id` if the rule specifies one and it matches) → the tenant-default rule (`vendor_id` and `category_id` both null) → `tenant_vendors.commission_percentage` for that vendor/tenant pair → a platform-level config default (`commission.default_percentage`) as the final fallback.
- Acceptance: Given a vendor with both a vendor-specific rule and no tenant-default rule, the vendor-specific rule wins; given neither, `tenant_vendors.commission_percentage` is used; the resolution path used for a given calculation is recorded on the resulting `OrderItemCommission` row (not just the final number) so a dispute can be traced to which rule applied.

### Immutable Commission Snapshot

**REQ-057-002**: `CommissionServiceInterface::calculate(int $orderItemId): OrderItemCommission` computes `commission_amount` from the order item's immutable gross-amount snapshot and the resolved rate (via `bcmath`, matching the project's money-precision convention), writes one `OrderItemCommission` row, and is idempotent per order item (calling it twice for the same already-committed order item does not create a second row or double-charge commission).
- Acceptance: Calling `calculate()` for the same order item twice results in exactly one `OrderItemCommission` row; the row's `commission_percentage` reflects the rate at calculation time and is never recalculated retroactively when a `CommissionRule` changes later.

### Clawback on Refund

**REQ-057-003**: When a refund is issued against a commissioned order item, `CommissionServiceInterface::reverse(int $orderItemId, string $refundedGrossAmount)` writes a negative `CommissionAdjustment` proportional to the refunded amount — it never edits or deletes the original `OrderItemCommission` row.
- Acceptance: A partial refund (50% of an order item's gross) produces a `CommissionAdjustment` reversing 50% of that line's original commission, not the full amount; the original `OrderItemCommission` row is byte-identical before and after.

### Manual Adjustment

**REQ-057-004**: A Tenant Admin can record a manual `CommissionAdjustment` (goodwill/correction) with a required `reason` and the acting admin captured via the existing `nullableMorphs('actor')` column.
- Acceptance: Attempting to record an adjustment without a `reason` is rejected (422); every manual adjustment is attributable to a specific actor.

### Vendor-Scoped Read Access

**REQ-057-005**: A Vendor Admin can read their own effective rate and their own `OrderItemCommission`/`CommissionAdjustment` history, scoped to their own vendor id and the active (approved) tenant workspace — never another vendor's or another tenant's rows.
- Acceptance: A Vendor Admin's request for another vendor's commission data returns 404, not 403, reusing the dual-scoping pattern established across this rollout (`047`/`049`/`050`/`052`/`053`).

## Compliance Gaps

> IMPLEMENT spec — no business logic exists yet beyond models/migrations/filters; this section lists doc-internal inconsistencies found while speccing.

| Gap | Source | Severity |
|---|---|---|
| Doc's main "Rules" section describes a `product`-level rule precedence with no supporting `product_id` column anywhere, contradicting its own Business Feature Brief which defers even category-level rules to Phase 2 | `documentation/modules/commission.md` internal inconsistency | Resolved — MVP scope matches the actual schema; product-level dropped as a doc error |
| Doc header states namespace `Modules\MarketplaceOperations\App\Commission`; real, implemented namespace is `Modules\Commission\App` | Documentation drift | Medium |
| No `CommissionRuleType`/`CommissionRuleStatus` backed enums exist despite the migration defining exact enum value sets (`percentage`/`fixed`, `active`/`inactive`) | Constitution Principle III | Medium |
| A `User`-guard `CommissionController` exists as a raw Laravel resource stub despite the doc never describing a User-facing Commission surface | Scope/doc mismatch | Low |

## Success Criteria

- A commission rate can be previewed for any vendor/category combination before a sale occurs.
- Every commissioned order line has a traceable resolution path (which rule/fallback applied).
- A refund always produces a new reversal entry, never a retroactive edit to history.
- A Vendor Admin's commission visibility never crosses vendor or tenant boundaries.

## Tenant Isolation Rules

- `commission_rules`, `order_item_commissions`, `commission_adjustments` are
  all tenant-scoped via `tenant_id`, always resolved from context, never the
  request body.
- Vendor-guard commission reads are dual-scoped: `vendor_id` matches the
  authenticated Vendor Admin's own vendor id, `tenant_id` is resolved from
  context, and the `tenant_vendors` link must be `approved` — mirroring the
  pattern established in `047`/`049`/`050`/`052`/`053` rather than
  reinventing it.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| `CommissionRule` | A tenant's commission rate, optionally scoped to a vendor and/or category, with priority | Yes |
| `OrderItemCommission` | An immutable per-order-item commission snapshot | Yes |
| `CommissionAdjustment` | A clawback (refund-triggered) or manual adjustment against a vendor's commission ledger | Yes |

## Reference Modules

- `OrderReturn` (`053-order-return`) — the lazy-consumption pattern (`RefundServiceInterface` resolved via container, wrapped in `FeatureUnavailableException` when unbound) this spec's `reverse()` method reuses for the same not-yet-implemented `Refund` dependency.
- `Vendor` (already real) — `tenant_vendors.commission_percentage`, the confirmed real default-rate source this spec's resolution chain falls back to.
- `Tax` (`054-tax-audit`) — the producer-owns-the-contract pattern (`TaxResolverInterface`) this spec's `CommissionServiceInterface::resolveRate()`/`calculate()` mirrors as a directly-callable (not event-bound) contract for future consumers.

## Documentation Sources

- `documentation/modules/commission.md`
- `.specify/memory/constitution.md`
- `Modules/Vendor/Database/migrations/2026_06_20_040400_create_tenant_vendors_table.php` (confirms the real `commission_percentage` column)
- `specs/053-order-return/spec.md` (the lazy-Refund-consumption pattern this spec reuses)

## Edge Cases

- A vendor with no matching rule at any level and a `tenant_vendors.commission_percentage` of `0` — resolves to `0`, a legitimate (if unusual) zero-commission arrangement, not an error.
- Rounding drift when a `percentage`-type rate produces a fractional cent — resolved via `bcmath` with the project's standard 2-decimal money convention, consistent with every other financial module in this rollout.
- A refund larger than the original order item's gross amount (should not happen given Refund's (052) own amount-validation, but defensively) — `reverse()` caps the clawback at the original commission amount, never producing a clawback larger than what was originally charged.

## Assumptions

- Per the doc's own Business Feature Brief, category-specific rule precedence beyond a simple optional filter (i.e. a full "most-specific-wins with a recorded resolution trace" engine) is Phase 2; this MVP treats a category-matching vendor rule as simply a more specific vendor rule (both match `vendor_id`; a `category_id`-specific one is preferred when present), without a separate standalone category-only rule tier.
- The platform-level config default (`commission.default_percentage`) is an interim source, structured the same way as `053`'s `orderreturn.return_window_days` — a one-method read that can be replaced by a real Settings-backed value later without a signature change.
- `CommissionServiceInterface::calculate()` being directly callable (not event-bound) is the correct MVP shape given Order/Payment don't exist as real code yet; when they are implemented, their own service layer calls this method directly, the same way `OrderReturn`'s `restock()` calls Inventory's real interface directly.

## Dependencies

- **Requires**: `Vendor` (already real, supplies `tenant_vendors.commission_percentage`).
- **Enables**: `SettlementPayout` (058, next in this tier — aggregates `order_item_commissions` + `commission_adjustments` per vendor/period); `Refund`'s (052) webhook-confirmed refund path can call `reverse()` once both are implemented.

## Out of Scope

- Product-level commission rule precedence — no schema support, dropped as a doc error (see Compliance Gaps).
- Full category-specific "most-specific-wins with a recorded resolution trace" engine — Phase 2 per the doc's own Business Feature Brief.
- Commission on shipping fees, and tax-inclusive-vs-exclusive gross as the commission base — the doc's own listed open decisions; not resolved here, left as explicitly open for a future product decision (they affect the *base amount* calculation, not the rate-resolution/snapshot/clawback architecture this spec builds).
- Building an event-listener architecture bound to an Order/Payment domain event that doesn't exist yet — `calculate()` is directly callable instead (see Dependency reality).

## Clarifications

### Session 2026-07-10

- Q: Given the doc's main section describes a `product`-level rule precedence with no supporting schema column anywhere, and the Business Feature Brief's own MVP scope only goes down to vendor-level (deferring even category-level to Phase 2), should this spec (A) add a `product_id` column to build product-level rules now, or (B) treat the main section's "product" mention as a documentation error and scope MVP to vendor/tenant-default/`tenant_vendors` fallback, matching the Brief? → A: (B) Treat it as a doc error; building product-level commission rules is a larger feature decision than a defect/gap-closing IMPLEMENT spec should make on its own, and doing so would contradict the doc's own explicit Phase-2 deferral of the *simpler* category-level case — matching the schema and the Brief's own stated MVP is the smallest-correct-scope resolution, consistent with this rollout's established philosophy.
