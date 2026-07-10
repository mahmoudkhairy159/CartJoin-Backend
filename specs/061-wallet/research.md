# Research: Wallet Module Implementation

## R1 — Confirming no per-tenant-uniqueness bug exists

**Decision**: No fix needed. `wallet_accounts` has no `code`-style column at
all; `unique(['tenant_id', 'user_id'])` is already the correct tenant-scoped
constraint.

**Rationale**: Worth explicitly checking given the pattern found twice
already in this tier (Tax 054, Loyalty 060) — confirmed this module doesn't
share the same defect class.

## R2 — Hold mechanism is Wallet's own documented design, not an inconsistency

**Decision**: Build the hold/capture/release mechanism exactly as
documented; do not attempt to unify it with GiftCard's/Loyalty's read-only
preview approach.

**Evidence**: `documentation/modules/wallet.md`'s own "Key Workflows"
section #2 explicitly describes `WalletService::hold()` creating a real
`WalletHold` row at checkout, captured on confirmation or released on
failure/abandonment — and its own "Risks" note calls out "hold leakage on
crashed checkouts (TTL sweeper)" as a named risk with a named mitigation.

**Rationale**: This is a deliberately more robust design than GiftCard/
Loyalty's stateless preview (which relies on "nothing was written, so
nothing to clean up"). Since a hold is a real row, Wallet needs the sweeper
GiftCard/Loyalty don't; the doc anticipates this. Retrofitting GiftCard/
Loyalty to use holds instead of previews (or vice versa) is out of scope —
each spec was built to match its own module's documented design.

## R3 — Adopting the doc's own inline recommendations

**Decision**: Split payment (wallet + gateway) is in MVP scope; transfer
between users is never supported.

**Evidence**: The doc's own "Open decisions" line states both
recommendations explicitly: "wallet + gateway split payment in MVP
(recommended: yes, wallet first then charge remainder)? transfer between
users (recommended: never)?"

**Rationale**: Unlike every other module audited/implemented in this
rollout, this doc already did its own resolution work inline — no
`/speckit.clarify` question was needed since there's no genuine ambiguity
left to resolve.

## R4 — AuditLog: deferred, not blocking

**Decision**: Admin adjustments log via standard application logging
(mirroring `055-base-module-audit`'s `report()` convention); no hard
dependency on a real `AuditLog` contract.

**Evidence**: `grep` across `Modules/AuditLog` finds zero
Contracts/Services files — only Providers exist. `AuditLog` is not on
Tier 8's module list at all (it isn't even scheduled for a spec yet in this
rollout's backlog).

**Rationale**: The doc's own workflow assumes `AuditLog` exists and can be
written to, but nothing there is real yet — treating it as a hard
dependency would block this entire spec on a module that hasn't even been
speced. Standard logging is the smallest correct interim measure,
consistent with this rollout's "producer must actually exist to be a hard
dependency" rule.

## R5 — Correcting the GiftCard/Loyalty dependency assumption

**Decision**: Confirmed no functional dependency on GiftCard or Loyalty.

**Evidence**: `documentation/modules/wallet.md`'s own "Dependencies" line:
"`User`, `Order`, `Refund`, `Currency`, `AuditLog`, `Tenant`" — no mention
of GiftCard or Loyalty anywhere in the module's doc.

**Rationale**: `specs/SPEC-KIT-BACKLOG.md`'s tier-ordering note
("Depends on GiftCard (060) + Loyalty (061) per prompt.md ordering")
appears to reflect a *build-sequencing* convention (simpler value-store
modules built before Wallet) rather than an actual code dependency — this
spec does not import or consume either module's interface, and none of its
requirements reference gift cards or loyalty points at all.
