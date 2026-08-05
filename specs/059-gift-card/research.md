# Research Decisions: Secure Tenant Gift Cards

## R1 — Store-credit ownership

**Decision:** Wallet owns generic store/refund credit, goodwill adjustments, loyalty conversion, user account balances, and wallet holds. GiftCard owns card instruments and restoration to original cards.

**Rationale:** `documentation/modules/wallet.md` defines Wallet as the canonical per-user ledger. Duplicating it under `gift_cards.type=store_credit` creates competing balances, refund routing, and liability.

**Alternatives rejected:** Keep both representations; make GiftCard the Wallet backend. Both contradict current module boundaries and create migration/ownership ambiguity.

## R2 — Gift-card code storage

**Decision:** Generate with CSPRNG; normalize and look up by tenant-scoped keyed digest; store prefix/last-four for display; transmit raw code only through a controlled initial delivery/proof flow.

**Rationale:** A gift card is bearer value. Plaintext storage, URL queries, searchable code filters, and code route parameters expose monetary secrets.

**Alternatives rejected:** Plaintext with rate limiting; reversible permanent encryption. Rate limiting does not protect database/log leakage, and permanent recovery expands secret exposure without a stated requirement.

## R3 — Tender ordering

**Decision:** Compute discounts, tax, and shipping first; then apply gift-card tender to the payable total.

**Rationale:** Gift cards are payment instruments, not discounts. This preserves tax bases and makes vendor settlement independent of tender type.

**Alternatives rejected:** A Pricing `GiftCardStage` before tax. That changes taxable totals and conflates quote pricing with payment funding.

## R4 — Reservations

**Decision:** Use durable `gift_card_reservations` with active/consumed/released/expired states, TTL, idempotency key, and row locking.

**Rationale:** Read-only preview cannot prevent two order placements spending the same balance. Wallet already establishes a project precedent for holds, while GiftCard needs per-instrument holds.

**Alternatives rejected:** Debit at cart apply; debit only after payment. The first strands funds in abandoned carts; the second permits overcommit.

## R5 — Monetary representation

**Decision:** `DECIMAL(10,2)` columns, string DTOs, and bcmath operations.

**Rationale:** This is the repository’s explicit money convention.

**Alternatives rejected:** floats and minor-unit integers. Floats are unsafe; integers conflict with current project convention and currency precision assumptions.

## R6 — Purchased-card activation

**Decision:** Create pending instrument/purchase source, activate exactly once only from authoritative Payment paid/captured event, then deliver after commit.

**Rationale:** Prevents unfunded value and duplicate activation under webhook/event retries.

**Alternatives rejected:** activate at cart/order creation or before capture.

## R7 — Refund behavior

**Decision:** Restore the eligible gift-card-funded share to original instruments by compensating ledger credit. Refund-to-credit uses Wallet.

**Rationale:** Original-tender allocation is auditable and prevents refund-credit loops or over-restoration.

**Alternatives rejected:** issue a new card or generic GiftCard store-credit balance for every refund.

## R8 — Lifecycle and expiry

**Decision:** Explicit card state machine; reservations are separate; no expiry by default unless tenant policy is approved and snapshotted.

**Rationale:** Late jobs/races need terminal-state protection, and expiry law varies.

**Alternatives rejected:** infer status from dates/balance only; globally enabled expiry.

## R9 — Tenant and financial retention

**Decision:** Every financial table has direct tenant scope. Implementation must coordinate tenant offboarding/retention rather than silently cascade-delete liability records.

**Rationale:** Direct scope supports isolation/reconciliation; financial history may require preservation.

**Alternatives rejected:** scope redemptions only through relations and cascade all history.

## R10 — Cross-module contracts

**Decision:** GiftCard owns its service/integration contracts. Payment owns `system_credit`; Order owns order state/allocation; Refund owns approval; Wallet owns credit; SettlementPayout consumes allocation events.

**Rationale:** Producer-owned ports prevent controllers/services from reaching across module model layers and keep financial authority clear.

## R11 — Legacy scaffold data

**Decision:** Plan an explicit inventory/migrate/quarantine path for plaintext codes and legacy `store_credit`/`promotional` rows before enabling endpoints.

**Rationale:** Existing rows cannot be assumed absent, and silently reinterpreting them may duplicate Wallet or invalidate codes.

**Alternatives rejected:** destructive replacement migration or silent enum retention.
