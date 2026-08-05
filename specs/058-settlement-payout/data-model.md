# Data Model: SettlementPayout Manual MVP

**Revised:** 2026-08-05

All tables are tenant-scoped. Existing migrations remain in history; implementation adds one create migration and additive alter migrations. Foreign keys to sibling-module business entities may remain soft references where project conventions require, but repositories validate ownership. Money remains fixed `decimal(12,2)` for compatibility with the existing SettlementPayout/Commission schema and is calculated with bcmath.

## 1. `tenant_vendor_settlement_settings` — new

| Column | Type | Rules |
|---|---|---|
| `id` | bigint | PK |
| `tenant_id` | FK tenants | cascade delete; resolved context |
| `vendor_id` | bigint | soft Vendor reference |
| `currency_id` | FK currencies | restrict delete |
| `cadence` | string enum | `weekly`, `biweekly`, `monthly`, `manual` |
| `timezone` | string | valid IANA identifier |
| `closing_day` | unsigned tinyint nullable | weekday 1–7 or month day 1–28 as defined by cadence |
| `payout_delay_days` | unsigned smallint | default 0 |
| `minimum_payout_amount` | decimal(12,2) | non-negative |
| `is_enabled` | boolean | default true |
| timestamps | timestamps | standard |

Constraints/indexes: unique `(tenant_id, vendor_id)`; index `(tenant_id, is_enabled)`. Schedule snapshots on settlements preserve history.

## 2. `settlements` — amend existing

Retain `tenant_id`, `vendor_id`, `period_start`, `period_end`, gross/commission/net amounts, timestamps. `period_end` is exclusive by contract.

Add/change:

| Column | Type | Rules |
|---|---|---|
| `settlement_number` | string | tenant-visible immutable identifier; unique per tenant |
| `currency_id` | FK currencies | required |
| `status` | string enum | `generating`, `closed`, `approved`, `payout_pending`, `paid`, `disputed`, `failed` |
| `carry_forward_amount` | decimal(12,2) | signed; default 0 |
| `settings_snapshot` | JSON | cadence/timezone/delay/minimum/currency used |
| `calculation_hash` | char(64) | hash of canonical ordered lines/totals |
| `closed_at` | timestamp nullable | set only on successful close |
| `approved_by_id/type` | nullable morph | finance actor |
| `approved_at` | timestamp nullable | approval evidence |
| `approval_note` | text nullable | sanitized |
| `dispute_reason` | text nullable | required in disputed state |
| `disputed_by_id/type` | nullable morph | actor |
| `disputed_at` | timestamp nullable | — |
| `failure_reason` | string nullable | sanitized generation failure |
| `paid_at` | timestamp nullable | matches paid payout |

Constraints/indexes:

- unique `(tenant_id, settlement_number)`;
- unique `(tenant_id, vendor_id, currency_id, period_start, period_end)`;
- index `(tenant_id, vendor_id, currency_id, status)`;
- index `(tenant_id, status, period_end)`.

Application validation rejects overlap beyond exact duplicates. A database overlap constraint is not portable across supported stores.

## 3. `settlement_lines` — amend existing

Retain tenant/settlement/source morph/amount/description/timestamps. Add:

| Column | Type | Rules |
|---|---|---|
| `vendor_id` | bigint | denormalized scope/check invariant |
| `currency_id` | FK currencies | equals settlement currency |
| `line_type` | string enum | `sale`, `commission`, `refund`, `return`, `chargeback`, `fee`, `manual_adjustment`, `carry_forward` |
| `source_event_key` | string | deterministic financial-effect identity |
| `effective_at` | timestamp | period eligibility |
| `original_settlement_line_id` | nullable FK self | compensating linkage; null on ordinary lines |
| `metadata` | JSON nullable | sanitized audit context |

Constraints/indexes:

- unique `(tenant_id, source_event_key)`;
- index `(tenant_id, settlement_id, line_type)`;
- index `(tenant_id, vendor_id, currency_id, effective_at)`.

Once the parent reaches `closed`, model/service guards reject update/delete. Corrections create new Commission adjustments and later lines.

## 4. `payouts` — amend existing

Retain tenant/vendor/settlement/amount/currency/provider/provider reference/status/paid timestamp/timestamps. Make `settlement_id` required for MVP and validate same scope.

Add/change:

| Column | Type | Rules |
|---|---|---|
| `payout_number` | string | unique per tenant |
| `vendor_payout_account_id` | bigint | soft Vendor reference; required |
| `destination_snapshot` | JSON | provider, holder label, masked reference only |
| `idempotency_key` | string | platform-generated stable key |
| `status` | string enum | `pending`, `processing`, `held`, `paid`, `failed`, `cancelled` |
| `transfer_reference` | string nullable | required on paid |
| `transferred_at` | timestamp nullable | required on paid |
| `proof_reference` | string nullable | optional MediaUpload reference/path token |
| `note` | text nullable | sanitized |
| `failure_code/reason` | string/text nullable | sanitized |
| `processing_at`, `failed_at`, `cancelled_at`, `held_at` | timestamp nullable | lifecycle evidence |
| `held_by_id/type` | nullable morph | platform/tenant finance actor |
| `hold_reason` | text nullable | required for held |

Constraints/indexes:

- unique `(tenant_id, payout_number)`;
- unique `(tenant_id, settlement_id)` — one payout/settlement in MVP;
- unique `(tenant_id, idempotency_key)`;
- unique `(tenant_id, provider, transfer_reference)` where non-null; because portable partial indexes are unavailable, service validation plus normalized non-null completion values and migration-compatible composite uniqueness are required;
- index `(tenant_id, vendor_id, status)` and `(tenant_id, status, processing_at)`.

## 5. `payout_events` — amend existing

Retain tenant/payout/event type/payload/idempotency key/created timestamp. Add `occurred_at`, `processed_at`, `processing_status` (`processed|ignored|failed`), and sanitized `failure_message`. Global unique `idempotency_key` remains valid because keys are namespaced platform identifiers.

Payload may contain transition metadata, actor identity, old/new statuses, and masked reference; never payout credentials or raw secret-bearing provider payloads.

## 6. Enums

All backed enums use the project's helper set.

| Enum | Values |
|---|---|
| `SettlementCadence` | weekly, biweekly, monthly, manual |
| `SettlementStatus` | generating, closed, approved, payout_pending, paid, disputed, failed |
| `SettlementLineType` | sale, commission, refund, return, chargeback, fee, manual_adjustment, carry_forward |
| `PayoutStatus` | pending, processing, held, paid, failed, cancelled |
| `PayoutEventType` | created, processing, held, released, paid, failed, retried, cancelled |
| `PayoutEventProcessingStatus` | processed, ignored, failed |

## 7. DTOs and Contracts

- `SettlementPeriod`: UTC start/end plus source timezone.
- `SettlementGenerationData`: tenant/vendor/currency/period/scheduled flag.
- `SettlementGenerationResult`: created/existing/no-activity outcome and optional settlement.
- `SettlementApprovalData`: settlement, payout account, actor, note, idempotency key.
- `ManualPayoutData`: provider, transfer reference/time, optional proof/note, actor, idempotency key.
- `SettlementPayoutServiceInterface`: scoped list/find, generate, dispute, resolve, adjust, approve, process, recordPaid, fail, retry, hold, release, cancel.
- `SettlementSettingServiceInterface`: scoped get/upsert and due-period resolution.

## 8. Invariants

1. Child tenant/vendor/currency values equal the parent settlement/payout.
2. `net_amount = SUM(lines.amount)` and hash matches canonical ordered line data.
3. Only closed and later statements have immutable lines.
4. Only approved statements create payouts; only paid payouts make statements paid.
5. Payout amount/currency equal the approved statement.
6. Destination snapshot is masked and immutable after creation.
7. Carry-forward keys identify the originating settlement and can be consumed once.
8. State transitions occur through services inside transactions, never model mass updates from controllers.
