# SettlementPayout Module — Implementation

> **Status**: Draft
> **Spec Type**: IMPLEMENT
> **Phase**: Finance (Tier 8, per `specs/SPEC-KIT-BACKLOG.md`)
> **Feature ID**: 058
> **Module**: `Modules/SettlementPayout/`

## Overview

SettlementPayout groups a vendor's captured revenue, commissions, refunds,
and adjustments for a period into a settlement statement, then executes the
actual payout against a verified payout account. It closes the finance loop
that Commission (057) starts.

## Problem / Current State

`Modules/SettlementPayout/` has real `Settlement`, `SettlementLine`,
`Payout`, `PayoutEvent` models with filters, matching the doc's schema
exactly — but no Contracts/Services/Repositories/ACL exist. The only wired
controller (`User/SettlementPayoutController`) is a default Laravel resource
stub returning view placeholders, despite the doc's own Actors table never
describing a User-facing surface at all (Tenant Admin / Vendor Admin /
Platform Admin only). Empty Admin/Tenant/Vendor route/controller/request
directories.

**Doc-internal inconsistency found and resolved**: the doc's "Business
Feature Brief" section describes a payout state machine
`open → closed → approved → paid`. The actual `settlements` migration's
`status` enum is `open, closed, paid, disputed` — there is no `approved`
value anywhere in the schema. This spec treats the schema as authoritative:
approving a closed settlement is an **action** (creates a `Payout` row and
begins payout execution) rather than a fourth persisted `Settlement` status;
`disputed` — the real branch state the Brief's four-state description
omitted entirely — is the hold/investigation path off `closed` (or `open`,
for pre-close disputes).

**Dependency reality — real vs. missing.** `Modules\Vendor\App\Contracts\
VendorPayoutAccountServiceInterface` already exists as a real,
fully-implemented contract (`is_verified` flag, vendor/tenant-scoped CRUD,
`verify()`/`unverify()`) — this is the doc's "payout only to a verified
account" dependency, and it is genuinely real code today. This spec
consumes it directly, the same way `OrderReturn` (053) consumed Inventory's
real `InventoryServiceInterface`. `Commission` (057) is specced in this same
tier but not yet implemented (per this rollout's human-run
`/speckit.implement` rule); this spec consumes its
`CommissionServiceInterface` lazily (container resolution wrapped in
`FeatureUnavailableException`), the same way `OrderReturn` consumed the
specced-but-unbuilt `RefundServiceInterface`.

**Missing config source.** The doc's Key Workflow #1 references a
`payout_schedule` (a tenant-vendor pivot setting controlling weekly/biweekly/
monthly period cadence) that does not exist anywhere in the codebase — no
such column on `tenant_vendors` or any other table. This spec reads a
module-level config default instead (mirroring `053-order-return`'s
`orderreturn.return_window_days` interim-config pattern), structured so a
real per-tenant-vendor setting can replace it later without a signature
change.

**Confirmed non-issue**: `payout_events.idempotency_key`'s bare global
`unique()` constraint was checked against the same per-tenant-uniqueness
concern raised in Tax's audit (054) — but it is correct as-is. Unlike Tax's
`code` (a tenant-configurable human value), `payout_events.idempotency_key`
mirrors Payment's own `payment_events.idempotency_key` precedent
(`051-payment`): it is computed as `"{provider}:{provider_event_id}"`, which
is inherently globally unique regardless of tenant. No fix needed here.

## Outcome

`Modules/SettlementPayout` gains a full Controller→Service→Repository→
Contract stack across Admin/Tenant/Vendor surfaces (no User surface,
correcting the current stray User controller); a
`SettlementPayoutServiceInterface` implementing period-based settlement
generation (aggregating Commission's `order_item_commissions`/
`commission_adjustments` lazily), the approval→payout-execution flow gated
on a verified `VendorPayoutAccount`, and the late-adjustment-carries-forward
rule.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Tenant Admin | `tenant-api` | Close/approve settlements, record payouts, manual adjustments | Own tenant |
| Vendor Admin | `vendor-api` | View own settlement statements/balances, manage own payout account (via Vendor module) | Own vendor + active (approved) tenant workspace |
| Platform Admin | `admin-api` | Cross-tenant reconciliation, holds, failed/disputed payout oversight | All tenants |

## User Stories

- As a **Tenant Admin**, I want a settlement statement to reference every contributing order/refund/commission row, so that its totals are reproducible and defensible in a dispute.
- As a **Vendor Admin**, I want to see my own settlement statements and balances per tenant workspace, so that I can reconcile payouts without cross-tenant confusion.
- As a **Tenant Admin**, I want a payout to only ever go to a verified payout account, so that a typo'd or fraudulent bank detail can't silently receive marketplace funds.
- As a **Tenant Admin**, I want a refund that lands after a settlement has closed to appear in the *next* period, not rewrite the closed statement, so that every past statement stays an immutable, auditable record.

## Functional Requirements

### Settlement Generation

**REQ-058-001**: `SettlementPayoutServiceInterface::generateSettlement(int $tenantId, int $vendorId, string $periodStart, string $periodEnd)` aggregates Commission's `order_item_commissions` and `commission_adjustments` for the vendor within the period into a `Settlement` (`open` while lines are being written, `closed` once complete) with one `SettlementLine` per contributing source row (polymorphic `source`), computing `gross_amount`/`commission_amount`/`net_amount` via `bcmath`.
- Acceptance: A closed settlement's `net_amount` is exactly reproducible by summing its own `SettlementLine` rows; every line traces back to a specific source record.

### Approval and Payout Execution

**REQ-058-002**: A Tenant Admin can approve a `closed` settlement, which creates a `pending` `Payout` row only if the vendor has at least one `is_verified = true` `VendorPayoutAccount` (via `VendorPayoutAccountServiceInterface`) — otherwise the approval is rejected with a specific "no verified payout account" reason.
- Acceptance: Approving a settlement for a vendor with no verified payout account fails with a clear, specific reason before any `Payout` row is created; approving one for a vendor with a verified account creates exactly one `Payout`.

**REQ-058-003**: `PayoutService::execute()` (or equivalent) transitions a `pending` `Payout` toward `paid`/`failed` as confirmed by `PayoutEvent` rows (idempotency-keyed via `"{provider}:{provider_event_id}"`, mirroring Payment's (051) established webhook-idempotency convention); once a `Payout` reaches `paid`, its parent `Settlement` also transitions to `paid`.
- Acceptance: A duplicate provider confirmation event (same idempotency key) never double-processes a payout; a `Settlement` never shows `paid` while its `Payout` is still `pending`/`processing`.

### Late Adjustment Handling

**REQ-058-004**: A refund/chargeback/adjustment that lands after its settlement has already `closed` (or `paid`) is never retroactively edited into that settlement — it is carried into the vendor's next `open`/newly-generated settlement as a negative `SettlementLine`.
- Acceptance: A refund processed the day after period close produces a negative line in the *next* settlement period, not a modification to the already-closed one; the closed settlement's stored totals are unchanged.

### Settlement Window Configuration

**REQ-058-005**: The settlement period cadence (weekly/biweekly/monthly) is a per-tenant-vendor configurable value; since no `tenant_vendors`-level `payout_schedule` setting exists yet in this rollout, this spec reads a module-level config default (`settlementpayout.default_period_days`) as an interim source, isolated to one method so a future per-tenant-vendor override can replace it without a signature change.
- Acceptance: The default cadence is used consistently by settlement generation; swapping in a real per-tenant-vendor source later is a one-method change.

### Vendor-Scoped Read Access

**REQ-058-006**: A Vendor Admin can read only their own settlement statements, payouts, and payout events, scoped to their own vendor id and the active (approved) tenant workspace.
- Acceptance: A Vendor Admin's request for another vendor's settlement/payout data returns 404, not 403.

## Compliance Gaps

> IMPLEMENT spec — no business logic exists yet beyond models/migrations/filters; this section lists doc-internal inconsistencies found while speccing.

| Gap | Source | Severity |
|---|---|---|
| Doc's Business Feature Brief describes a 4-state machine `open → closed → approved → paid` with no `approved` value in the actual schema, and omits the real `disputed` branch entirely | `documentation/modules/settlement-payout.md` internal inconsistency | Resolved — schema treated as authoritative; approval is an action, not a persisted status |
| Doc's Key Workflow references a `payout_schedule` tenant-vendor pivot setting that doesn't exist anywhere in the codebase | Dependency-reality gap | Medium — resolved via interim config default |
| A `User`-guard `SettlementPayoutController` exists as a raw Laravel resource stub despite the doc never describing a User-facing surface | Scope/doc mismatch | Low |
| No `SettlementStatus`/`PayoutStatus` backed enums exist despite the migrations defining exact enum value sets | Constitution Principle III | Medium |

## Success Criteria

- A settlement's totals are always reproducible from its own line items.
- A payout can never be approved/executed against an unverified payout account.
- A closed settlement's stored totals never change after the fact; late adjustments always land in a future period.
- A Vendor Admin's settlement/payout visibility never crosses vendor or tenant boundaries.

## Tenant Isolation Rules

- `settlements`, `settlement_lines`, `payouts`, `payout_events` are all
  tenant-scoped via `tenant_id`, always resolved from context, never the
  request body.
- Vendor-guard reads are dual-scoped: `vendor_id` matches the authenticated
  Vendor Admin's own vendor id, `tenant_id` is resolved from context, and
  the `tenant_vendors` link must be `approved` — mirroring the pattern
  established in `047`/`049`/`050`/`052`/`053`/`057` rather than
  reinventing it.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| `Settlement` | A vendor's aggregated revenue/commission/adjustment statement for a period | Yes |
| `SettlementLine` | One contributing source row (polymorphic) within a settlement | Yes (via parent) |
| `Payout` | A payout execution against a settlement | Yes |
| `PayoutEvent` | An idempotency-keyed provider confirmation event for a payout | Yes (via parent) |

## Reference Modules

- `Commission` (`057-commission`) — the lazy-consumption pattern (`CommissionServiceInterface` resolved via container, wrapped in `FeatureUnavailableException` when unbound) this spec's `generateSettlement()` reuses for the same not-yet-implemented dependency.
- `Vendor` (already real) — `VendorPayoutAccountServiceInterface`, the real, hard dependency this spec's approval-gating (REQ-058-002) calls directly.
- `Payment` (`051-payment`) — the `"{provider}:{provider_event_id}"` webhook-idempotency convention this spec's `PayoutEvent` handling reuses.
- `OrderReturn` (`053-order-return`) — the general pattern of mixing one hard (real) dependency with one lazy (specced-but-unbuilt) dependency in the same spec.

## Documentation Sources

- `documentation/modules/settlement-payout.md`
- `.specify/memory/constitution.md`
- `Modules/Vendor/App/Contracts/VendorPayoutAccountServiceInterface.php` (confirms the real, hard dependency)
- `specs/057-commission/spec.md` (the lazy-Commission-consumption contract this spec consumes)
- `specs/051-payment/data-model.md` (the idempotency-key convention this spec reuses)

## Edge Cases

- A vendor with zero contributing rows in a period — `generateSettlement()`
  still produces a `Settlement` with `net_amount = 0` and no lines, rather
  than skipping the period silently (keeps the audit trail continuous even
  for a quiet period).
- A vendor's payout account is unverified *after* a `Payout` was already
  created and paid — no retroactive effect; verification is only checked at
  approval time (REQ-058-002), not re-checked post-payout.
- Negative running balance after heavy refunds in a period (doc's own listed
  risk) — per Assumptions, this MVP allows a settlement's `net_amount` to go
  negative and carries it forward as a negative starting line in the next
  period, rather than invoicing the vendor separately (the doc's own
  "simpler" option between its two listed alternatives).

## Assumptions

- Per the doc's own open decision ("manual bank-transfer recording in MVP
  vs. gateway payouts later"), this MVP scopes `PayoutService::execute()` to
  recording a manual/external payout reference (tenant admin marks a payout
  `paid` with a `provider_reference`), not a live gateway integration
  (Stripe Connect-style) — the smallest correct MVP, deferring gateway
  integration to a later phase.
- A negative settlement balance carries forward rather than triggering a
  separate vendor invoice (see Edge Cases) — the simpler of the doc's own
  two listed risk-mitigation options.
- REQ-058-005's config-based settlement cadence is an interim source,
  explicitly structured to be swapped for a real per-tenant-vendor
  `payout_schedule` value later without a signature change.

## Dependencies

- **Requires**: `Vendor` (already real, supplies `VendorPayoutAccountServiceInterface`), `Commission` (057, this same tier — supplies `CommissionServiceInterface`, consumed lazily).
- **Enables**: Completes the finance-tier revenue pipeline (Commission → SettlementPayout); a future real `Payment`/`Refund` implementation feeding `Commission` will flow through to real settlement data without this spec needing changes.

## Out of Scope

- Live payout gateway integration (Stripe Connect-style automatic transfers) — manual/external payout recording only, per Assumptions.
- A real per-tenant-vendor `payout_schedule` setting sourced from a Settings/pivot table — this spec uses a module-level config default instead, per REQ-058-005's interim design.
- Holdback/reserve percentage policy (doc's own listed open decision) — not resolved or encoded here.
- A reconciliation dashboard UI (doc's own listed TODO) — the underlying `permission:payouts.reconcile` read endpoint is built; a dedicated dashboard view is a frontend/reporting concern outside this spec.

## Clarifications

### Session 2026-07-10

- Q: The doc's Business Feature Brief lists a 4-state settlement machine including "approved," but the actual schema has no such status value (only open/closed/paid/disputed) — should this spec (A) add an `approved` value to the schema to match the Brief literally, or (B) treat approval as an action that creates a `Payout` row without a new persisted status, matching the existing schema? → A: (B) Match the existing schema; adding a new enum value to satisfy a doc section that already elsewhere (the main Rules/Workflows section) describes approval as leading directly into payout creation is an unnecessary schema change — the Brief's "approved" is best read as shorthand for "a Payout now exists for this closed settlement," not a fifth thing to persist, consistent with this rollout's smallest-schema-change philosophy.
