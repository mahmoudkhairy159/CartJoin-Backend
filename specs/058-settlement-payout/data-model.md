# Data Model: SettlementPayout Module Implementation

No new migrations. Existing schema is sufficient (per Clarifications — no
`approved` status value needed).

## Entities (existing schema, enum casts added)

### Settlement (`settlements` table)

| Field | Type | Notes |
|---|---|---|
| `status` | enum → **new `SettlementStatus` backed enum cast** | open/closed/paid/disputed — no `approved` value (Clarifications) |
| `gross_amount`/`commission_amount`/`net_amount` | decimal(12,2) | Computed via `bcmath`, reproducible from `SettlementLine` rows |

### SettlementLine (`settlement_lines` table — unchanged)

`source` (`nullableMorphs`) already supports polymorphic linkage to
`OrderItemCommission`, `CommissionAdjustment`, or a future refund/return
source row.

### Payout (`payouts` table)

| Field | Type | Notes |
|---|---|---|
| `status` | enum → **new `PayoutStatus` backed enum cast** | pending/processing/paid/failed/cancelled |
| `settlement_id` | nullable bigint (soft ref) | Set when `approve()` creates the payout |

### PayoutEvent (`payout_events` table — unchanged)

`idempotency_key` (`"{provider}:{provider_event_id}"`, global unique) —
confirmed correct per research.md R4, no change.

## New Backed Enums

- **`SettlementStatus`** (`open`, `closed`, `paid`, `disputed`), **`PayoutStatus`** (`pending`, `processing`, `paid`, `failed`, `cancelled`) — both with the standard helper set.

## New Contracts (no schema)

- **`SettlementPayoutServiceInterface`**:
  - `generateSettlement(int $tenantId, int $vendorId, string $periodStart, string $periodEnd): Settlement` — aggregates Commission data (lazy) into a `closed` settlement with lines.
  - `approve(int $settlementId): Payout` — gated on a verified `VendorPayoutAccount` (hard dependency); throws a specific exception if none exists.
  - `execute(int $payoutId, string $providerReference): Payout` — records the manual/external payout confirmation.
  - `recordPayoutEvent(int $payoutId, string $eventType, array $payload, string $idempotencyKey): PayoutEvent` — idempotent event ingestion; a duplicate `idempotency_key` is a no-op, not an error.
  - `dispute(int $settlementId, string $reason): Settlement` — marks a settlement `disputed`.

## State / Lifecycle

`Settlement.status`: `open` (lines being written) → `closed` (generation
complete) → `paid` (once its `Payout` reaches `paid`); `disputed` branches
off `open` or `closed` for holds/investigation. No `approved` value exists;
"approval" is the action that creates a `Payout` row for a `closed`
settlement.

`Payout.status`: `pending` → `processing` → `paid`/`failed`; `cancelled` is
a terminal branch from `pending`/`processing`.
