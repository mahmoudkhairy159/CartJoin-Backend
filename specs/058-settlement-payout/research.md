# Research: SettlementPayout Replan

**Reviewed:** 2026-08-05

## R1 — Module reality

**Finding:** The module has four models/migrations/filters but no production architecture or API. The User controller is a generated view stub outside the actor model.

**Decision:** Treat 058 as IMPLEMENT with schema correction, not an audit and not an empty scaffold. Remove the User surface.

## R2 — Approval state

**Finding:** Project finance requirements distinguish settlement review/approval from payout creation/execution. The old 058 spec treated approval as “a payout exists” because the original enum lacked `approved`.

**Decision:** Amend the schema and persist `approved`, approval actor/time/note/hash. A missing enum value is a scaffold gap, not authoritative business intent.

## R3 — Schedule ownership

**Finding:** No `payout_schedule` exists on `tenant_vendors`. A module-global day count cannot support different schedules/currencies/minimums for the same vendor across tenants.

**Decision:** Add `tenant_vendor_settlement_settings`, owned by SettlementPayout, unique on tenant/vendor. Snapshot effective settings into each settlement.

## R4 — Integration reality

**Finding:** Commission now has a real `CommissionServiceInterface` with `settlementTotals()` and `markSettled()`; Vendor has a real scoped payout-account service. The old lazy Commission dependency is stale.

**Decision:** Both are hard service-contract dependencies. If the Vendor contract lacks an efficient verified-account selector, extend the Vendor-owned interface/implementation in a dedicated task; never import its repository/model into SettlementPayout.

## R5 — Source of financial truth

**Finding:** Payment and Refund data flow into Commission, which owns captured commission rows, signed adjustments, currency, settlement state, and immutability. Directly aggregating Order/Payment/Refund would duplicate logic and violate module boundaries.

**Decision:** Commission is SettlementPayout's source boundary. One statement line maps to one Commission source/effect; `source_event_key` prevents repeat inclusion.

## R6 — Idempotency constraints

**Finding:** The original schema has no unique period, line source, or settlement payout constraint. The global payout-event idempotency key is safe when generated as a namespaced platform key, but manual references require scoped uniqueness.

**Decision:** Add composite period/source/payout/reference constraints. Keep global event idempotency uniqueness and define keys internally, never from tenant input alone.

## R7 — Money precision

**Finding:** Existing finance migrations use `decimal(12,2)` while current project guidance says fixed decimal/bcmath and commonly names `DECIMAL(10,2)`. Narrowing existing ledger columns risks overflow/data loss.

**Decision:** Preserve existing 12,2 columns and use matching precision for new settlement money fields. The non-negotiable invariant is fixed decimals plus bcmath, never floats. Record this exception as compatibility, not a new money convention.

## R8 — Manual payout boundary

**Finding:** A full provider implementation requires provider selection, secrets, adapter contract, webhook signature verification, uncertain outcomes, attempts, and reconciliation imports. None is necessary to prove a correct manual payout ledger.

**Decision:** MVP is manual transfer recording with processing/failed/retry/paid, unique reference, optional proof, destination snapshot, and internal events. Provider automation is a later spec amendment.

## R9 — Negative/below-minimum balances

**Finding:** Partial payouts, reserve consumption, and vendor receivables add policy/schema beyond current dependencies.

**Decision:** Carry the entire signed balance forward exactly once and create no payout. One currency per chain; no implicit FX.

## R10 — Empty periods

**Finding:** Always creating empty ad-hoc statements produces noise, while scheduled closing benefits from a continuous audit trail.

**Decision:** Scheduled due periods may close at zero; ad-hoc empty generation returns no activity without a row.

## R11 — Optional capabilities

**Finding:** AuditLog, MediaUpload, Reports, and advanced reconciliation are not safe hard blockers for core payout recording.

**Decision:** Core events provide an append-only audit baseline. Optional integrations resolve defensively and run after commit; proof attachment is optional but transfer reference/time are mandatory.

## R12 — Concurrency strategy

**Decision:** Use database uniqueness and transactional locking/atomic create as primary controls. Queue uniqueness/distributed locks may reduce duplicate work but cannot be the financial guarantee. Tests must exercise duplicate generation, concurrent approval, and duplicate manual completion.
