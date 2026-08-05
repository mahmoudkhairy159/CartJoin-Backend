# Settlement Payout — Business Requirements and Delivery Plan

**Document status:** Approved planning baseline

**Last reviewed:** 2026-08-05

**Module:** `Modules/SettlementPayout`

**Spec-kit feature:** `specs/058-settlement-payout`

**Delivery type:** IMPLEMENT — correct and complete a partially scaffolded module

## 1. Purpose

SettlementPayout converts append-only commission activity into an auditable vendor statement and records payment of the approved amount. Every statement and payout belongs to one tenant-vendor relationship and one currency. Historical financial records remain reproducible after refunds, corrections, payout-account changes, retries, and configuration changes.

The first release is a manual bank-transfer workflow. Automatic provider execution, provider webhooks, reserves, partial payouts, automated bank reconciliation, and cross-currency conversion are later phases. Deferring those capabilities must not weaken the MVP's idempotency, audit, isolation, or data model.

## 2. Current-State Review

The module is not an empty scaffold. It contains four models, four migrations, four filters, route shells, and a stray User-facing resource controller. It does not contain the mandatory Controller → ServiceInterface → Service → Repository → Model stack, ACL catalogs, financial actions, resources, or tests.

The existing schema is insufficient for the documented business workflow:

- `settlements` has no currency, unique period identity, approval audit, close timestamp, or schedule snapshot.
- `settlement_lines` cannot distinguish two financial effects from one source or enforce exactly-once inclusion.
- `payouts` does not identify the selected payout account, snapshot its destination, or prevent duplicate payout creation/manual completion.
- `payout_events` can deduplicate an event but cannot describe processing state or occurrence time.
- no per-tenant/vendor schedule source exists.
- the existing `open|closed|paid|disputed` settlement enum cannot represent an approved-but-unpaid statement, despite approval being a separate finance action throughout project documentation.

Consequently, the earlier “no migration required” 058 plan is superseded.

## 3. Actors, Guards, and Scope

| Actor | Guard | MVP capabilities | Mandatory scope |
|---|---|---|---|
| Platform Finance Admin | `admin-api` | Read all settlements/payouts, view reconciliation exceptions, place/release exceptional payout holds | Explicit permission; cross-tenant access is never implicit |
| Tenant Finance Admin | `tenant-api` | Configure schedules, generate, review, approve, dispute, resolve, create manual adjustments, create payouts, record transfers, export | Resolved tenant only |
| Vendor Admin | `vendor-api` | Read/export own settlements and payouts | Authenticated vendor + resolved tenant + approved `tenant_vendors` link |
| Scheduler/queue worker | internal | Discover due periods, generate settlements, generate exports, send notifications | Explicit scalar tenant/vendor IDs; no session-derived context |

There is no Customer/User surface.

All tenant-owned lookups are repository-scoped. `tenant_id` never comes from request data. Wrong-tenant and wrong-vendor resource access returns 404, not 403. Vendor payout accounts are selected only from the same `(tenant_id, vendor_id)` relationship and must be verified.

## 4. Domain Definitions

- **Settlement:** one immutable statement for a tenant, vendor, currency, and half-open accounting period `[period_start, period_end)`.
- **Settlement line:** a signed ledger entry included exactly once. Vendor credits are positive; deductions are negative.
- **Source event key:** deterministic identifier for one financial effect, unique within a tenant, such as `commission:481` or `commission-adjustment:99`.
- **Approval:** an auditable state transition from `closed` to `approved`; it does not transfer funds.
- **Payout:** one transfer instruction for an approved settlement and a snapshot of one verified payout account.
- **Late adjustment:** a compensating entry included in a future settlement. Closed or later statements are never rewritten.
- **Reconciliation exception:** a payout requiring finance attention because it failed, is stale, lacks evidence, or conflicts with a manual reference.

## 5. Resolved Business Decisions

| Decision | MVP rule |
|---|---|
| Execution channel | Manual bank transfer only |
| Approval | Explicit Tenant Finance Admin action; persisted actor, timestamp, note, and calculation hash |
| Schedule | Per tenant-vendor relationship; `weekly`, `biweekly`, `monthly`, or `manual`; UTC storage with configured IANA timezone for boundaries |
| Currency | Exactly one currency per settlement; no conversion |
| Negative balance | Carry forward to the next eligible settlement; no payout |
| Minimum payout | Configured per relationship; below-minimum positive balances carry forward |
| Partial payouts | Not supported in MVP |
| Reserves/holdback | Deferred; schema must not fabricate reserve amounts |
| Manual adjustment authority | Tenant Finance Admin with `settlements.adjust`; reason required; maker-checker thresholds deferred |
| Payout evidence | Transfer reference and transfer timestamp required; proof attachment optional until MediaUpload integration is available |
| Financial retention | Records are not hard-deleted by application workflows |

## 6. Business Requirements

### BR-SP-001 — Tenant-vendor isolation

Every settlement, line, payout, event, and setting is tenant-scoped. A settlement additionally belongs to one vendor. Vendor reads are dual-scoped and require an approved tenant-vendor relationship. Jobs and exports carry explicit tenant/vendor identity. Cross-scope records are indistinguishable from missing records.

### BR-SP-002 — Settlement settings and period resolution

Each tenant-vendor relationship may define cadence, IANA timezone, closing day where applicable, payout delay days, minimum payout amount, currency, and enabled state. The unique key is `(tenant_id, vendor_id)`. Generation snapshots the effective settings. Periods are half-open and cannot overlap for the same tenant, vendor, and currency.

### BR-SP-003 — Deterministic generation

Generation consumes Commission's real `CommissionServiceInterface::settlementTotals()` contract and the underlying eligible commission/adjustment records for the requested tenant, vendor, currency, and period. It creates one signed line per source financial effect, derives all totals with decimal strings and bcmath, closes only after every line and summary is committed, and then calls `markSettled()` in the same coordinated transaction boundary.

Generation is idempotent and concurrency-safe. Database uniqueness prevents duplicate period statements and duplicate source-event inclusion. A period with no eligible activity is recorded as a zero-value closed statement only when a due scheduled period is being closed; an ad-hoc empty request returns a no-activity result and does not create noise.

### BR-SP-004 — Calculation and currency

Line signs are consistent: gross vendor revenue is positive; commission, refunds, returns, chargebacks, fees, and negative carry-forward are negative; corrections may have either sign. `net_amount` equals the sum of all line amounts. Summary values are derived, never independently accepted from an API. Money is stored as project-standard fixed decimals and calculated with bcmath, never floats.

### BR-SP-005 — Immutability and late corrections

Lines on `closed`, `approved`, `payout_pending`, or `paid` settlements cannot be updated or deleted. Refund/return commission clawbacks and manual corrections created after closure become uniquely keyed lines in the next eligible period. A negative or below-minimum net amount produces no payout and is carried forward exactly once.

### BR-SP-006 — Review, dispute, and approval

Only `closed` settlements may be approved or disputed. Approval requires an active tenant-vendor relationship, a positive payable amount meeting the minimum, supported matching currency, no dispute/hold, and a verified same-scope payout account. Approval persists the approver morph, timestamp, note, and calculation hash. Repeated approval is idempotent. Dispute and resolution require reasons and actor/timestamp metadata; resolution returns the statement to `closed`, not directly to `approved`.

### BR-SP-007 — Payout creation and destination snapshot

Approval creates at most one active payout for the settlement. The payout stores the verified payout-account ID plus masked, non-secret destination data. Later account edits cannot redirect it. Payout amount and currency equal the approved settlement. Sensitive external account references are never returned unmasked or copied into logs/events.

### BR-SP-008 — Manual transfer lifecycle

A Tenant Finance Admin transitions an eligible payout from `pending` to `processing`, then records `paid` with a provider/channel, unique external reference, transfer timestamp, optional proof reference, and note. Completion is idempotent. A failed transfer records a sanitized reason and may be retried by returning to `pending`; a paid or cancelled payout is terminal. Marking the payout paid atomically marks its settlement paid.

### BR-SP-009 — Events and reconciliation MVP

Every payout transition appends a `PayoutEvent` with an idempotency key. Duplicate keys are no-ops and out-of-order events cannot regress terminal states. Platform and tenant finance can filter failed, held, stale-processing, and paid-with-missing-evidence payouts. Advanced reconciliation cases/imports are deferred.

### BR-SP-010 — Statements, exports, notifications, and audit

Tenant and Vendor users can list/show statements and payouts and request CSV exports. Large exports run on the `exports` queue and re-check authorization at download. Lifecycle notifications contain no sensitive destination data. Until the AuditLog module is available, immutable settlement/payout events provide the finance audit trail; integration with AuditLog remains optional and must degrade safely.

## 7. State Machines

```text
Settlement:
generating → closed → approved → payout_pending → paid
                 ↘ disputed → closed
generating → failed

Payout:
pending → processing → paid
                    ↘ failed → pending (explicit retry)
pending → held → pending
pending|processing → cancelled
```

No transition may skip its eligibility checks. `paid` and `cancelled` payouts are terminal. Settlement lines become immutable when generation reaches `closed`.

## 8. MVP Data Model

Because the project is pre-production, the four original create-table migrations are updated in place; one settings create migration is added. No follow-up amendment migrations are retained.

### `tenant_vendor_settlement_settings`

Tenant/vendor unique identity; currency; cadence; timezone; closing day; payout delay; minimum payout amount; enabled flag; timestamps.

### `settlements`

Add `currency_id`, exclusive period semantics, `settlement_number`, expanded status, `closed_at`, approval actor morph/timestamp/note, `calculation_hash`, settings snapshot, carry-forward amount, failure reason, and a unique period key `(tenant_id, vendor_id, currency_id, period_start, period_end)`.

### `settlement_lines`

Add `vendor_id`, `currency_id`, `line_type`, `effective_at`, `source_event_key`, metadata, and optional original-line linkage. Add unique `(tenant_id, source_event_key)`. Keep the polymorphic source for traceability.

### `payouts`

Enforce the settlement relationship, add payout number, payout-account ID, masked destination snapshot, idempotency key, transfer/proof/failure/hold fields, lifecycle timestamps, and unique `(tenant_id, settlement_id)` plus `(tenant_id, idempotency_key)` and scoped external reference uniqueness.

### `payout_events`

Retain global idempotency uniqueness, add event occurrence/processing timestamps and sanitized failure metadata. Payloads must be redacted and contain no credentials.

All migrations are module-scoped, reversible, and compatible with MySQL and the SQLite PHPUnit environment. Every backed enum is integer-backed and stored in an unsigned tiny integer column. Stored binary flags use unsigned tiny integers (`0` or `1`), never database boolean columns.

## 9. API and Permissions

### Tenant API

| Method and path | Permission | Purpose |
|---|---|---|
| `GET /api/tenant/v1/settlement-settings` | `settlement-settings.show` | Read settings |
| `PUT /api/tenant/v1/settlement-settings/{vendor}` | `settlement-settings.update` | Upsert resolved-tenant settings |
| `GET /api/tenant/v1/settlements` | `settlements.show` | Scoped list |
| `POST /api/tenant/v1/settlements/generate` | `settlements.create` | Generate an ad-hoc/due period |
| `GET /api/tenant/v1/settlements/{settlement}` | `settlements.show` | Statement detail |
| `POST /api/tenant/v1/settlements/{settlement}/approve` | `settlements.approve` | Approve and create payout |
| `POST /api/tenant/v1/settlements/{settlement}/dispute` | `settlements.dispute` | Open dispute |
| `POST /api/tenant/v1/settlements/{settlement}/resolve-dispute` | `settlements.resolve-dispute` | Resolve to closed |
| `POST /api/tenant/v1/settlements/{settlement}/adjustments` | `settlements.adjust` | Create future Commission adjustment |
| `GET /api/tenant/v1/payouts` | `payouts.show` | Scoped list |
| `GET /api/tenant/v1/payouts/{payout}` | `payouts.show` | Detail |
| `POST /api/tenant/v1/payouts/{payout}/process` | `payouts.update` | Claim manual transfer |
| `POST /api/tenant/v1/payouts/{payout}/record-paid` | `payouts.update` | Record transfer evidence |
| `POST /api/tenant/v1/payouts/{payout}/retry` | `payouts.retry` | Retry failed transfer |

### Vendor API

Read-only `GET /settlements`, `GET /settlements/{id}`, `GET /payouts`, and `GET /payouts/{id}` plus queued export requests, all dual-scoped.

### Admin API

Read-only global settlement/payout listing and reconciliation-exception filters plus explicit payout hold/release actions under `payouts.reconcile` and `payouts.hold` permissions.

All responses use `ApiResponseTrait`; validation uses Form Requests with the project `failedValidation()` envelope; resources expose decimal strings and masked destinations.

## 10. Architecture and Integrations

The module follows Controller → ServiceInterface → Service → Repository → Model. Repositories centralize every tenant/vendor constraint. Services own transactions and state machines. Scheduled discovery and generation use queued jobs with scalar identifiers.

Hard dependencies:

- Commission: `CommissionServiceInterface` for settlement totals, source eligibility, manual adjustments, and `markSettled()`.
- Vendor: `VendorPayoutAccountServiceInterface` for scoped verified-account selection.
- Currency: currency identity and precision validation.
- Tenant/VendorAdmin: resolved context and approved tenant-vendor membership.

Optional dependencies degrade safely: Notification, AuditLog, MediaUpload, and Reports. Payment and Refund feed Commission; SettlementPayout does not query their Eloquent models directly.

## 11. Delivery Plan

1. **Schema and domain:** consolidate the final pre-production schema into the original create migrations, add the settings create migration, implement integer-backed enums/state transitions, immutable-line protections, repositories, and factories.
2. **Settings and generation:** per-relationship settings, period resolver, Commission adapter, idempotent transactional generation, scheduled discovery.
3. **Review and approval:** statement reads, disputes, adjustments, approval snapshot/checksum, verified payout-account selection.
4. **Manual payout MVP:** payout creation, processing/paid/failed/retry lifecycle, destination snapshots, payout events.
5. **Surfaces and operations:** Tenant/Vendor/Admin controllers, ACL, resources, filters, reconciliation view, queued exports, notifications.
6. **Verification and documentation:** PHPUnit feature/unit tests, concurrency/idempotency coverage, Postman regeneration task, module documentation, operational quickstart.

Automatic provider adapters/webhooks, reserves, partial payouts, currency conversion, and imported reconciliation cases require a later specification amendment.

## 12. Acceptance and Definition of Done

- A concurrent repeat generation produces one period settlement and one line per source event.
- `net_amount` is exactly reproducible from immutable signed lines.
- Commission rows are marked settled only when their settlement closes successfully.
- Approval cannot succeed without a verified payout account from the same tenant-vendor relationship.
- One settlement creates at most one payout; one manual reference cannot complete two payouts in the same provider scope.
- Late corrections never change historical lines or totals.
- Negative and below-minimum balances carry forward exactly once and create no payout.
- A wrong tenant/vendor receives 404 on every resource surface.
- Vendor APIs are read-only; there is no User API.
- Paid/cancelled payouts cannot regress and duplicate events do not repeat effects.
- All long-running exports and scheduled generation are queued.
- `Modules/SettlementPayout/tests` is registered in `phpunit.xml`; tests cover 401, 403, 404, 422, success, state transitions, concurrency, and idempotency.
- Documentation, contracts, data model, quickstart, tasks, and checklist describe the same MVP without unresolved contradictions.

## 13. Operational Metrics

Track settlement generation failures, close-to-approval time, approval-to-paid time, unpaid balance age, negative carry-forward value, failed/stale payouts, disputes, reconciliation exceptions, and duplicate attempts prevented. Duplicate completed transfers have a target of zero.
