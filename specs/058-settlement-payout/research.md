# Research: SettlementPayout Module Implementation

## R1 — Resolving the state-machine contradiction

**Decision**: Approval is an action (creates a `Payout` row), not a fifth
persisted `Settlement` status; the schema's actual four values
(`open`/`closed`/`paid`/`disputed`) are authoritative.

**Evidence**: `settlements` migration's `status` enum:
`['open', 'closed', 'paid', 'disputed']`. The doc's Business Feature Brief
states the machine as `open → closed → approved → paid`. The doc's own
main "Key Workflows" section (workflow #2, "Approval") already describes
approval as "tenant admin reviews a closed settlement and approves it for
payout" — consistent with approval being the trigger for creating a
`Payout`, not a status change on the `Settlement` itself.

**Rationale**: The schema settles it — there is no fifth value to write.
Reading "approved" in the Brief as shorthand for "a Payout now exists"
reconciles both doc sections without adding an unused/unreachable enum
value.

**Alternatives considered**: Add `approved` to the schema — rejected per
Clarifications; would require a migration for a status this rollout's
"smallest correct fix" philosophy doesn't support introducing without a
concrete need beyond doc-literalism.

## R2 — Dependency reality: hard vs. lazy

**Decision**: `VendorPayoutAccountServiceInterface` (Vendor, real) is a hard
dependency, injected directly. `CommissionServiceInterface` (Commission,
057 — specced this same tier, not yet implemented) is consumed lazily.

**Evidence**: `Modules/Vendor/App/Contracts/VendorPayoutAccountServiceInterface.php`
exists with full CRUD, `verify()`/`unverify()`, vendor/tenant-scoped
lookups — genuinely real, shipped code. `Modules/Commission/App/Contracts/`
does not exist yet (057 is specced only, per this rollout's human-run
`/speckit.implement` rule).

**Rationale**: Matches the established rollout convention (`053-order-return`'s
mixed Inventory-hard/Refund-lazy consumption) — a producer's "real" status
is determined by whether its interface and implementation actually exist in
the codebase today, not by whether it has a spec.

## R3 — Missing `payout_schedule` config source

**Decision**: `settlementpayout.default_period_days` config value, interim,
isolated to one method.

**Evidence**: `grep -rln "payout_schedule"` across `Modules/Vendor` and
`Modules/Tenant` returns no matches — no such pivot column exists anywhere.

**Rationale**: Mirrors `053-order-return`'s `orderreturn.return_window_days`
pattern exactly — the smallest correct interim source, structured so a real
per-tenant-vendor setting can replace it later without changing
`generateSettlement()`'s signature.

## R4 — Confirming `payout_events.idempotency_key`'s global uniqueness is correct

**Decision**: No change — the bare `unique()` constraint is correct as-is.

**Evidence**: `specs/051-payment/data-model.md` documents
`payment_events.idempotency_key` as `"{provider}:{provider_event_id}"`,
computed at ingestion, also globally unique (not tenant-scoped) — this is
the established, correct precedent for provider-webhook idempotency keys in
this codebase, since a provider's own event ID is already globally unique
regardless of which tenant it belongs to.

**Rationale**: Unlike Tax's `code` (054) — a tenant-configurable human
value where global uniqueness genuinely blocked legitimate cross-tenant
reuse — a provider event ID has no analogous "same value, different
legitimate tenant" collision scenario. Checking this was worthwhile given
the pattern-matching risk (seeing "unique()" and assuming the same bug as
Tax), but it is confirmed correct.

## R5 — MVP payout execution scope

**Decision**: Manual/external payout recording only (tenant admin records a
`provider_reference` and marks a payout `paid`), not a live gateway
integration.

**Rationale**: Per the doc's own explicitly listed open decision ("manual
bank-transfer recording in MVP vs gateway payouts later"), and consistent
with this rollout's "smallest MVP" resolution philosophy — building a
Stripe-Connect-style live integration is a substantially larger scope than
a gap-closing IMPLEMENT spec should take on unilaterally.
