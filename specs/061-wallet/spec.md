# Wallet Module — Implementation

> **Status**: Draft
> **Spec Type**: IMPLEMENT
> **Phase**: Finance (Tier 8, per `specs/SPEC-KIT-BACKLOG.md`)
> **Feature ID**: 061
> **Module**: `Modules/Wallet/`

## Overview

Wallet maintains a tenant-scoped, ledger-derived store-credit balance per
user — funded by refund-to-credit, goodwill adjustments, and usable as a
checkout payment method via a hold/capture/release mechanism. It is the
final module in Tier 8.

## Problem / Current State

`Modules/Wallet/` has real `WalletAccount`, `WalletLedgerEntry`, `WalletHold`
models with filters, matching the doc's schema exactly —
`wallet_accounts.unique(['tenant_id', 'user_id'])` is already correct (no
per-tenant-uniqueness bug here, unlike Tax's 054/Loyalty's 060 findings —
there is no `code` column on this module at all). No Contracts/Services/
Repositories/ACL exist; the only wired controller (User guard) is a default
Laravel resource stub. `vendor-api.php` is correctly empty — the doc's own
Actors table explicitly states Vendor Admin has no capability at all
("tenant instrument; settlement covers vendor share").

**Design note — deliberately different from GiftCard/Loyalty, not an
inconsistency.** GiftCard (059) and Loyalty (060) use a read-only cart-time
preview with no permanent write until order placement/delivery. Wallet's
own doc specifies a different, more explicit mechanism: a real
checkout-time `WalletHold` row (`active` → `captured` on order confirmation,
or `released` on payment failure/cart abandonment, with a TTL sweeper for
leaked holds). This spec builds Wallet exactly as its own doc specifies —
the difference from its siblings is intentional per-module design, not a
gap to reconcile across modules.

**Doc's own open decisions already include recommendations.** Unlike other
modules in this rollout, the doc pre-answers its own two open questions:
"wallet + gateway split payment in MVP (recommended: yes, wallet first then
charge remainder)" and "transfer between users (recommended: never)." This
spec adopts both recommendations directly as MVP scope, since the author
already did the resolution work.

**Dependency reality.** `Order` (050) and `Refund` (052) are specced in this
rollout but not yet implemented (per this rollout's human-run
`/speckit.implement` rule) — hold-capture-on-confirmation and
refund-to-wallet crediting are consumed lazily. `AuditLog` (referenced in
the doc's admin-adjustment workflow) has zero Contracts/Services anywhere in
the codebase either — it is also just a scaffold, not even specced yet in
this rollout's backlog. Admin adjustments proceed without a hard `AuditLog`
dependency; standard application logging is the interim measure.

**Corrected assumption.** `specs/SPEC-KIT-BACKLOG.md`'s tier-ordering note
states Wallet depends on GiftCard (059) + Loyalty (060). The doc's own
"Dependencies" list (`User`, `Order`, `Refund`, `Currency`, `AuditLog`,
`Tenant`) does not include GiftCard or Loyalty at all — confirmed via
reading the doc directly. These are three independent sibling value-store
instruments (gift cards, points, wallet credit), not a functional dependency
chain; this spec does not consume either module's interface.

## Outcome

`Modules/Wallet` gains a full Controller→Service→Repository→Contract stack
across Admin/Tenant/User surfaces (no Vendor surface, confirmed correct per
the doc); a `WalletServiceInterface` implementing atomic
hold/capture/release balance math, an append-only ledger, frozen-wallet
accept-credit-reject-debit enforcement, approval-gated admin adjustments,
and a reconciliation check verifying `balance == SUM(ledger entries)`.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Platform Admin | `admin-api` | Cross-tenant reconciliation oversight | All tenants |
| Tenant Admin | `tenant-api` | Approval-gated credit/debit adjustments, freeze/close accounts | Own tenant |
| Customer | `user-api` | View balance + ledger, pay with wallet at checkout | Own `(tenant, user)` account |

Vendor Admin has no Wallet capability at all — confirmed correct per the
doc's own Actors table.

## User Stories

- As a **Customer**, I want to pay part of my order with my wallet balance and the rest by another method, so that I don't have to spend my entire balance or nothing at all.
- As a **Customer**, I want an abandoned checkout to release my held balance back automatically, so that I don't lose access to funds I never actually spent.
- As a **Tenant Admin**, I want manual adjustments to require approval, so that a single admin can't silently move funds without oversight.
- As a **Platform Admin**, I want a reconciliation check confirming every wallet's cached balance matches its ledger, so that a bug can never silently drift the two out of sync undetected.

## Functional Requirements

### Checkout Hold, Capture, Release

**REQ-061-001**: `WalletServiceInterface::hold(int $walletAccountId, string $amount, $reference): WalletHold` atomically checks available balance (`balance` minus the sum of other `active` holds) and creates an `active` `WalletHold` if sufficient — never allowing total active holds to exceed the account's actual balance; `capture(int $holdId): WalletLedgerEntry` (called by Order at confirmation, lazily consumed) converts an `active` hold into a `debit` ledger entry and marks it `captured`; `release(int $holdId): void` marks an `active` hold `released` without any ledger effect.
- Acceptance: Two concurrent hold requests whose combined amount exceeds the account's balance never both succeed; a captured hold's amount is debited exactly once; a released hold has zero effect on `balance`.

### Split Payment Support

**REQ-061-002**: A checkout can use wallet balance for part of an order's total, with the remainder charged via another payment method — per the doc's own recommended MVP resolution ("wallet first then charge remainder").
- Acceptance: A hold for less than the order's full total is valid and does not require covering the entire amount.

### Frozen/Closed Wallet Rules

**REQ-061-003**: A `frozen` wallet accepts new credits (refund-to-wallet, admin credit) but rejects any new debit/hold attempt with a specific reason; a `closed` wallet rejects both. Holds already `active` before a freeze/closure still resolve normally (capture or release).
- Acceptance: Attempting to place a new hold against a frozen wallet is rejected with a specific reason, not a generic error; an already-active hold against a wallet frozen after the hold was placed still captures/releases normally.

### Refund-to-Wallet Crediting

**REQ-061-004**: `WalletServiceInterface::credit(int $userId, int $tenantId, string $amount, $source): WalletLedgerEntry` writes a `credit` ledger entry and increases `balance`, callable by `Refund` (052, lazily consumed once implemented) when a user chooses store credit over original-payment-method reversal.
- Acceptance: A refund-to-wallet credit is traceable to the originating refund via the ledger entry's polymorphic `source`.

### Approval-Gated Admin Adjustment

**REQ-061-005**: A Tenant Admin's manual credit/debit adjustment is gated behind a distinct, elevated permission (`wallet.adjust`, assignable only to specific senior tenant admins — not the general tenant-admin permission set), requires a `reason`, and immediately writes the ledger entry attributing the acting admin. `AuditLog` integration (per the doc's own workflow) is deferred — standard application logging is the interim measure, since `AuditLog` itself has no real Contracts/Services anywhere in the codebase yet.
- Acceptance: An adjustment without a `reason` is rejected (422); a Tenant Admin without the `wallet.adjust` permission cannot submit an adjustment at all (403); every successful adjustment is attributable to a specific actor.

### Reconciliation

**REQ-061-006**: `WalletServiceInterface::reconcile(int $walletAccountId): bool` verifies `wallet_accounts.balance == SUM(wallet_ledger_entries.amount by type)` for the account, flagging (not silently correcting) any drift for manual investigation.
- Acceptance: A wallet whose cached `balance` has been made to drift from its ledger sum (e.g. via direct DB manipulation in a test) is flagged by `reconcile()`, never silently auto-corrected.

## Compliance Gaps

> IMPLEMENT spec — no business logic exists yet beyond models/migrations/filters; this section lists gaps found while speccing.

| Gap | Source | Severity |
|---|---|---|
| No `WalletAccountStatus`/`WalletLedgerEntryType`/`WalletHoldStatus` backed enums exist despite the migrations defining exact enum value sets | Constitution Principle III | Medium |
| `specs/SPEC-KIT-BACKLOG.md`'s tier note states a GiftCard/Loyalty dependency the doc's own Dependencies list doesn't support | Backlog documentation drift | Low — corrected in this spec, no code impact |

## Success Criteria

- No concurrent hold request can ever cause total active holds to exceed a wallet's actual balance.
- A frozen wallet always accepts credits and always rejects debits, with a specific reason on rejection.
- Every balance change is traceable to a specific, append-only ledger entry.
- A reconciliation check always correctly flags (never silently hides) a balance/ledger mismatch.

## Tenant Isolation Rules

- `wallet_accounts`, `wallet_ledger_entries`, `wallet_holds` are all
  tenant-scoped via `tenant_id`, always resolved from context, never the
  request body. `wallet_accounts.unique(['tenant_id', 'user_id'])` already
  correctly prevents cross-tenant balance mixing (confirmed, no change
  needed) — matching the doc's own rule: "Wallet balances are scoped to one
  tenant and cannot transfer across tenants."

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| `WalletAccount` | A single user's store-credit balance within one tenant | Yes |
| `WalletLedgerEntry` | An append-only ledger entry (credit/debit) against an account | Yes (via parent) |
| `WalletHold` | A provisional balance reservation for an in-progress checkout | Yes (via parent) |

## Reference Modules

- `GiftCard` (`059-gift-card`) / `Loyalty` (`060-loyalty`) — sibling value-store modules with a deliberately different (read-only preview) mechanism; referenced here only to confirm the difference is intentional, not something this spec should retrofit.
- `Refund` (`052-refund`) — the amount-validation-inside-`DB::transaction()`+`lockForUpdate()` money-safety convention this spec's `hold()` reuses.
- `Commission` (`057-commission`) / `SettlementPayout` (`058-settlement-payout`) — the lazy-consumption pattern this spec's `capture()`/`credit()` reuse for Order/Refund.

## Documentation Sources

- `documentation/modules/wallet.md`
- `.specify/memory/constitution.md`
- `specs/SPEC-KIT-BACKLOG.md` (the corrected GiftCard/Loyalty dependency note)

## Edge Cases

- A hold that expires (`expires_at` passed) without being captured or
  released — the TTL sweeper (a scheduled job, per the doc's own risk note
  "hold leakage on crashed checkouts (TTL sweeper)") marks it `released`,
  restoring available balance.
- A refund-to-wallet credit for a user with no existing `WalletAccount` yet
  — `credit()` provisions the account first (mirrors `getOrCreateAccount()`
  patterns elsewhere in this tier), then writes the entry.
- An admin adjustment submitted but never approved — no ledger effect,
  ever; it simply remains pending until approved or explicitly rejected.

## Assumptions

- Per the doc's own recommendation, split payment (wallet + gateway) is in
  MVP scope; transfer between users is explicitly never supported, per the
  doc's own recommendation.
- `AuditLog` integration for admin adjustments is deferred to whenever
  `AuditLog` itself is specced/implemented in this rollout — standard
  application logging (`Log::info()`/`report()`-style, matching this
  rollout's `055-base-module-audit` observability convention) is the
  interim measure, not a blocking dependency.
- The reconciliation job itself (scheduled, comparing `balance` to ledger
  sum across all accounts) is built as a job entry point calling
  `reconcile()` per account; the doc's own TODO ("scheduled reconciliation
  job") is satisfied by this, not deferred further.

## Dependencies

- **Requires**: `Currency` (already real, supplies `currency_id` FK), `User` (already real).
- **Enables**: `Order` (050, once implemented) calls `hold()` at checkout and `capture()` at confirmation; `Refund` (052, once implemented) calls `credit()` for refund-to-wallet. Completes Tier 8 (Finance).

## Out of Scope

- Transfer between users — explicitly never, per the doc's own recommendation.
- Full `AuditLog` integration — deferred until `AuditLog` itself is specced/implemented; standard logging is the interim measure.
- A wallet payment-gateway-style external integration (this is an internal ledger only, not a real payment processor) — matches the doc's own scope ("wallet payment method integration at checkout" TODO refers to Order/Cart wiring the hold mechanism in, not an external gateway).

## Clarifications

_(none — the doc's own two open decisions already include explicit
recommendations, adopted directly; no ambiguity required a
`/speckit.clarify` question)_
