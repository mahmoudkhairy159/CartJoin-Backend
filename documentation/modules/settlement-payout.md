# Settlement Payout Module

> **Status:** Implemented (manual MVP) by [Feature 058](../../specs/058-settlement-payout/spec.md) — settings, transactional generation, persisted approval, manual payout lifecycle, dual-scoped vendor reads, queued jobs/exports, and tests. Provider adapters/webhooks, partial payouts, reserves, FX, and reconciliation imports remain out of scope.

**Namespace:** `Modules\SettlementPayout`

**Guards:** `admin-api`, `tenant-api`, `vendor-api`

**Priority:** P1 — marketplace finance

**Business baseline:** [Settlement Payout business requirements and delivery plan](../Feature%20Business%20Requirements/settlement-payout-business-requirements-and-plan.md)

## Responsibility

Tenant-funded contract prices appear as distinct sale and refund source
events, `price_list_funding` and `price_list_funding_reversal`. Settlement
uses the frozen commission components and successful original-line refunds.
Each source has a stable event key for replay and reconciliation.
Settlement window boundaries retain their UTC time on MySQL. Existing
date-only boundaries are preserved at midnight by the schema migration.

Create immutable, currency-specific settlement statements for one tenant-vendor relationship, approve payable statements, and record manual vendor payouts against verified per-relationship payout accounts. The module owns settlement periods, signed statement lines, settlement/payout lifecycle, manual transfer evidence, and finance-facing reconciliation exceptions.

It does not own payment capture, refund execution, commission calculation, payout-account credential management, or automatic provider transfers. Payment/Refund feed Commission; SettlementPayout consumes Commission's public contract. Vendor owns payout accounts.

## Current Implementation

Statements include store-funded merchandise coupons as `coupon_funding`
sale credits. A succeeded merchandise refund posts the proportional funding
debit as `coupon_funding_reversal`, separately from the customer refund and
commission reversal. Each effect has its own source key and participates in
statement totals and reconciliation.

Zero customer-paid items carrying store coupon funding stay pending in
Commission for targeted review. Neither the fee nor the funding credit
enters an automatic statement until review has established the vendor effect.

Present (manual MVP):

- **Schema:** `tenant_vendor_settlement_settings` (new) plus the finalized definitions in the original `settlements`, `settlement_lines`, `payouts`, and `payout_events` create migrations (currency, lifecycle/audit/snapshot/hash columns, deterministic `source_event_key`, destination snapshots, idempotency, period/payout uniqueness). Existing money stays `decimal(12,2)`; all migrations are reversible.
- **Domain:** six backed enums; five models (+ `TenantVendorSettlementSetting`) with factories; DTOs and stable-code exceptions; `SettlementMath`, `SourceEventKeyBuilder` support.
- **Repositories:** scoped Prettus repositories centralising tenant/vendor scope, locking, period-overlap, source-key/payout/reference lookups.
- **Services:** `SettlementSettingService` (US1 upsert/due-period), `SettlementGenerationService` (US2 idempotent close via `CommissionServiceInterface`), `SettlementPayoutService` (US3–US6 review/approval/lifecycle/admin ops). Cross-module access is contract-only — Commission's public contract was extended with `settlementSources()` for line-level enumeration.
- **HTTP:** Tenant (settings/settlements/payouts), Admin (cross-tenant reads + hold/release), Vendor (read-only, dual-scoped) controllers, form requests, resources, routes. ACL catalogs merged into `acl`/`tenant-acl`/`vendor-acl`. The out-of-scope User surface was removed.
- **Jobs:** `DiscoverDueSettlementPeriodsJob` fans out `CloseDueSettlementPeriodsJob` on `maintenance`. `GenerateSettlementJob` handles explicit asynchronous closes. Statement exports run on `exports`.
- **Tests:** period resolver (cadence/DST/closing-day), generation (reproducibility/idempotency/no-activity/hash/immutability), approval (eligibility/masking/idempotency), payout lifecycle (transitions/duplicate-reference/terminal-regression), vendor isolation (404 cross-scope).

Still out of scope (deferred): automatic payout-provider adapters/webhooks, partial payouts, rolling reserves, vendor receivables, FX conversion, automated reconciliation imports, dedicated finance dashboard UI, Customer/User APIs.

## Actors and Isolation

| Actor | Capabilities | Scope |
|---|---|---|
| Platform Finance Admin | Cross-tenant reads, exception review, payout hold/release | Permission-gated |
| Tenant Finance Admin | Settings, generation, review, approval, dispute, adjustment, manual payout | Resolved tenant |
| Vendor Admin | Read/export own statements and payouts | Auth vendor + resolved tenant + approved relationship |
| System | Scheduled generation, exports, notifications | Explicit tenant/vendor IDs |

`tenant_id` is never accepted from request data. Repository lookups apply tenant scope before returning a record. Vendor reads additionally apply vendor scope and approved membership. Wrong-scope access returns 404. There is no Customer/User surface.

## Business Rules

1. A settlement is unique by tenant, vendor, currency, and half-open period `[start, end)`.
2. New settlements use the vendor relationship's configured currency when a setting exists. Existing statements retain their original currency and terms.
3. Vendor credits are positive lines; commission/refund/return/fee deductions are negative.
4. `net_amount` equals the bcmath sum of immutable lines.
5. Each source financial effect has a deterministic tenant-unique `source_event_key` and can be included once.
6. Closed and later settlements cannot be edited. Corrections enter a future settlement.
7. A negative or below-minimum balance carries forward and creates no payout.
8. Approval is a persisted `closed → approved` transition with actor, timestamp, note, and calculation hash.
9. Approval requires a verified payout account matching both tenant and vendor.
10. A settlement has at most one active payout attempt and one successful full transfer. A confirmed unpaid cancellation can be recovered once as a linked replacement against a verified account. The cancelled attempt stays terminal.
11. A payout snapshots masked destination details so later account changes cannot redirect it.
12. Manual payout completion requires a unique external reference and transfer timestamp. Proof is optional until attachment support is available.
13. Paid and cancelled payouts are terminal; duplicate payout events are no-ops.
14. A positive payout delay counts local calendar days from the statement period end. Processing and the transfer timestamp must be at or after the stored UTC availability computed from the frozen statement terms.

## Lifecycle

```text
Settlement: generating → closed → approved → payout_pending → paid
                            ↘ disputed → closed
            generating → failed

Payout: pending → processing → paid
                          ↘ failed → pending (retry)
        pending → held → pending
        pending|processing|held|failed → cancelled → new pending replacement attempt
```

Approval and payout creation occur atomically. Recording a paid payout and marking its settlement paid also occur atomically.

## Data Model Direction

Feature 058 finalizes the four existing create-table migrations in place and adds `tenant_vendor_settlement_settings`. All enums are integer-backed/unsigned-tinyint columns. Stored flags are unsigned tiny integers (`0|1`), not database booleans.

| Table | Purpose | Required identity/idempotency |
|---|---|---|
| `tenant_vendor_settlement_settings` | Cadence, timezone, closing rule, payout delay, minimum, currency, last covered close boundary | unique `(tenant_id, vendor_id)` |
| `settlements` | Period statement and approval snapshot | unique `(tenant_id, vendor_id, currency_id, period_start, period_end)` |
| `settlement_lines` | Signed, traceable ledger | unique `(tenant_id, source_event_key)` |
| `payouts` | Manual transfer, availability, destination snapshot, and replacement origin | unique tenant settlement attempt, one live or paid attempt per settlement, and one replacement per predecessor; scoped idempotency key/reference |
| `payout_events` | Append-only transition evidence | global unique idempotency key |

Money follows the project's fixed-decimal/bcmath policy. Reverting the payout attempt schema requires that no replacement attempt has been recorded, because the former schema allowed a single row per settlement.

## Integrations

- **Commission (hard):** `CommissionServiceInterface::settlementTotals()` and `markSettled()`; manual corrections are Commission adjustments. SettlementPayout never imports Commission Eloquent models into controllers.
- **Vendor (hard):** `VendorPayoutAccountServiceInterface`; account must match tenant/vendor and be verified.
- **Currency (hard):** currency identity/precision.
- **Notification, AuditLog, Reports (optional):** integrate when bound; core finance transitions do not fail if an optional module is unavailable.

Automatic provider transfers/webhooks, reserves, partial payouts, FX, vendor receivables, and imported reconciliation cases are deferred.

## Planned API

### Tenant

- settlement settings: show/upsert;
- settlements: list, show, generate, approve, dispute, resolve dispute, create future adjustment;
- payouts: list, show, process, record paid, retry, recover an unpaid cancellation;
- queued statement export.

### Vendor

Read-only settlement and payout list/detail plus queued export, dual-scoped to the selected workspace.

### Admin

Cross-tenant read/reconciliation filters and explicit payout hold/release actions.

Routes use project prefixes/names, `ApiResponseTrait`, ACL middleware, Form Requests with the custom 422 envelope, API Resources, and eloquentfilter.

## Operations and Testing

Due-period discovery, settlement generation, exports, and notifications are queued. Jobs carry scalar tenant/vendor IDs and are safe to retry. Feature 058 must register its test directory in `phpunit.xml` and cover authentication, permissions, wrong-scope 404s, validation, generation/approval/payout state machines, immutable lines, verified-account enforcement, concurrency, carry-forward, and idempotency.

The scheduler discovers approved, enabled automatic schedules every 15 minutes and advances at most 12 windows per relationship per run. Weekly and monthly boundaries use the configured local closing day. Biweekly boundaries use a fixed two-week calendar anchored to the local ISO week of `1970-01-05`. The configured closing weekday sets the day within that week. The cursor starts at the calendar boundary containing the first settings date, or resumes from the last successfully covered boundary after downtime. Settlement windows are stored in UTC. Existing closed manual windows count toward coverage, and the scheduler closes only the uncovered portions. A blocked window leaves the cursor unchanged so it can be retried after finance resolves the issue.

An existing automatic schedule without a closing day starts once a finance admin saves a valid day. For an older schedule with no creation or update timestamp, the first run starts from the latest fully elapsed window.

## Dependencies

Hard: `Commission`, `Vendor`, `Currency`, `Tenant`, `VendorAdmin`.

Upstream data flow: `Order → Payment/Refund → Commission → SettlementPayout`.

Optional consumers/integrations: `Notification`, `AuditLog`, `media`, `Reports`, `Dashboard`.

## Delivery Reference

The authoritative requirements, scope decisions, phases, and definition of done are in [settlement-payout-business-requirements-and-plan.md](../Feature%20Business%20Requirements/settlement-payout-business-requirements-and-plan.md). The executable spec-kit artifacts are under [specs/058-settlement-payout](../../specs/058-settlement-payout/).

## Tenancy Ownership (Feature 077)

Settlements, lines, payouts, events, and tenant-vendor settlement settings are immutable `T-FIN`.


### Settlement detail and lines

The Admin endpoints require `auth:admin-api` and `permission:settlements.show-all`
for cross-tenant access. The `{settlement}` identifier is numeric.
Unknown parents return the standard 404 response (including the lines endpoint).
Missing authentication returns 401; missing permission returns 403.

| Method | Path | Route name | Query |
|---|---|---|---|
| GET | `/api/admin/v1/settlements/{settlement}` | `admin-api.settlements.show` | None |
| GET | `/api/admin/v1/settlements/{settlement}/lines` | `admin-api.settlements.lines.index` | `lineType`, `search`, `per_page`, `page` |
| GET | `/api/tenant/v1/settlements/{settlement}/lines` | `tenant-api.settlements.lines.index` | `lineType`, `search`, `per_page`, `page` |
| GET | `/api/vendor/v1/settlements/{settlement}/lines` | `vendor-api.settlements.lines.index` | `lineType`, `search`, `per_page`, `page` |

Tenant and vendor line endpoints require `settlements.show`. The tenant
endpoint uses the active tenant and the vendor endpoint also checks the active
vendor and the approved workspace link.

Show returns `{data: Settlement, success: true, statusCode: 200, message: string}`.
Settlement fields: `id`, `tenant_id`, `vendor_id`, `vendor_name`, `currency_id`,
`currency_code`, `settlement_number`, `period_start`, `period_end`, `gross_amount`,
`commission_amount`, `net_amount`, `carry_forward_amount`, `status`, `status_label`,
`lines_count`, `lines_summary`, `calculation_hash`, `closed_at`, `approved_at`,
`disputed_at`, `paid_at`, `approval_note`, `dispute_reason`, `failure_reason`,
`created_at`, `updated_at`.

`lines_summary` is an array of `{line_type: integer, line_type_label: string, amount: string}`,
with all eight enum values in order: 1 sale, 2 commission, 3 refund, 4 return,
5 chargeback, 6 fee, 7 manual adjustment, 8 carry forward. Missing types total
`"0.00"`. These are signed line sums, computed using bcmath, independent of pagination.
All money fields are decimal strings. Show does not embed the line rows.

Lines return `{data: {data: Line[], pagination: {total, per_page, current_page,
last_page, from, to}}, success: true, statusCode: 200, message: string}`.
Line fields: `id`, `settlement_id`, `currency_id`, `currency: {id, code, symbol}`
(or null if missing), `source_type`, `source_id`, `source_label`,
`source_settlement_id`, `order_id`, `refund_id`, `amount`, `line_type`,
`line_type_label`, `description`, `effective_at`, `source_effective_at`, and `created_at`.
Currency is eager-loaded; `source_label` uses the morph type's short readable name
and source ID (e.g. `Order #123`), or null without a source type. Raw `source_type`
is preserved. Timestamps use the standard model date serialization.

Rows sort by `effective_at ASC, id ASC`. `per_page` defaults to 15 and is clamped
to 1?100; `page` uses Laravel pagination. `lineType` filters the integer enum;
`search` retains SettlementLineFilter semantics: description, settlement number,
or tenant name/code. Other line filters are not accepted by this endpoint.
An empty statement returns `data: []`, total 0, and null `from`/`to`.

### Private finance statement downloads

| Operation | Endpoint under `/api/{admin|tenant|vendor}/v1` | Response |
|---|---|---|
| Request | `POST /{commissions|settlements}/export` | `202` with `data.job_id` and `data.status = queued` |
| Check status | `GET /{commissions|settlements}/exports/{id}` | `200` with `data.job_id`, `data.status`, `data.requested_at`, `data.completed_at`, and `data.expires_at`. A ready export includes `data.download_url`. A failed export includes `data.reason`. |
| Download | `GET /{commissions|settlements}/exports/{id}/download` | Private authenticated `text/csv` attachment if ready and unexpired |

Every request takes `currency_id`, `from`, and `to`. Dates are UTC unless you
provide an offset. `from` is inclusive and `to` is exclusive. Use date-only
values or whole-second timestamps. Admin requests also take `tenant_id` and
`vendor_id`. Tenant requests take `vendor_id` and use the resolved tenant.
Vendor requests use the current vendor and the approved workspace selected by
`X-Tenant-ID`.

| Export | Platform permission | Tenant permission | Vendor permission |
|---|---|---|---|
| Commission | `commission.report` | `commission.show` | `commission.show` |
| Settlement | `settlements.show-all` | `settlements.export` | `settlements.show` |

The Settlement CSV includes all closed statements and their immutable entries
posted at the statement's `closed_at`, plus paid transfers at `transferred_at`.
It shows a late effect's original economic timestamp separately. Credits
increase the balance owed to the vendor and debits decrease it. The amount paid
out is a debit at the transfer date. A carry forward appears with its original
line value and zero movement because the prior statement already posted it.
The CSV includes opening, running and closing payable balances for the selected currency
and linked settlement, order, refund, adjustment and payout identifiers where
the source provides them. The export reports `ledger_incomplete` when it cannot
verify an effect's posting date or scope, or the signed lines do not reconcile
to the closed statement total.

Private export metadata lives in `finance_statement_exports`. The exports queue
reloads the requesting operator, permission, tenant and approved seller link
before rendering and before publishing. Status and download verify the same
scope. Files expire 24 hours after request. The maintenance queue retries lost
dispatches and stalled or failed jobs within a limit of three total execution
attempts and cleans expired files. Expired, wrong-owner and wrong-workspace
requests return 404.

The web application and export and maintenance workers use the same private
`local` disk, matching the Reports export pattern.

## Recorded reconciliation and payable corrections — implementation in progress

The merchant lifecycle work adds an explicit automated reconciliation receipt;
it does not infer reconciliation from closing, approving, or paying a statement.
The generation producer retains a version-two expected signed-source document
inside its transaction. A separate maintenance job compares the actual immutable
lines, original source identities, currency, calculation hash, gross sales,
platform fees and net balance against that document. Original-order ownership
and test classification come through Order's public retained-evidence port.
Unknown provenance remains pending; test-adapter activity is excluded from the
genuine merchant milestone. A manual-only correction has no proven original
commercial transaction and cannot manufacture that milestone. Carry-only
statements require an earlier verified receipt for the carried balance.

`settlements:reconcile-merchant-statements` queues pending verification hourly
and repairs lost dispatches. It never moves money, approves a payout, changes
payment state, or silently reconstructs an origin for an old closed statement.
The first explicit successful check has its own occurrence and recording clocks
with six fractional digits. Reports enforce the exclusive knowledge cutoff on
both clocks. Earlier/unknown history prevents a first-ever timing claim.

The related financial corrections are being integrated with Commission and
Refund: vendor payable is positive original gross sales minus platform fees and
successful gross refunds, plus fee reversals and signed manual adjustments.
For example, a 100.00 sale with a 10.00 fee yields 90.00 before refunds. A refund
must remain a gross debit even when its commission rate is zero. Refund source
timing is actual settlement/success evidence, never its request creation time.

Carry-forward is a balance designation on the original statement, not another
line on that same statement. One incoming line consumes it on a later eligible
period in the same tenant/vendor/currency scope. The consumed original cannot
also be approved for payout. Generation and approval serialize on the tenant
row so an absent settings row does not defeat this invariant. Existing closed
or paid financial history is not rewritten: old inconsistent carry lines and
old fee-as-payable statements require explicit finance review, and do not gain
new reconciliation receipts automatically.

Approval, entry into processing and recording a payout as paid recheck line
signs, tenant/vendor/currency consistency, header totals and the calculation
hash. Processing/completion also require the payout amount to match its
statement and reject a balance already consumed by another statement. Existing
paid outcomes remain historical facts; these checks do not rewrite cash history.

Actual model hooks also prevent closed financial headers from being reopened,
rewritten or deleted, and block line changes/deletion/appends after close or
while disputed. They re-read persisted parents, so stale relations or a switch
of tenant context cannot bypass protection; a hidden/missing parent fails with
404. Legitimate review/payout metadata and lifecycle transitions remain possible.
Verification defers if the worker clock precedes the retained generation origin
or carry verification evidence; it cannot publish success before its inputs.

New statements can close only an elapsed half-open period: the end must be
strictly after the start and no later than the current UTC time. This is checked
in both the tenant request and the generation service. Closing future periods
would otherwise strand funding or refunds recorded later inside an already
closed window. An existing statement remains readable/idempotently retrievable;
the rule never rewrites history. A vendor without an approved relationship in
the current tenant workspace is hidden with 404 during generation.
Adjacent periods are distinct; their shared end/start belongs only to the later
period. SQL boundaries are normalized to UTC database timestamps. An exact
repeat returns its existing statement, while a partial overlap returns 409
instead of silently returning a statement for a different requested period.

Settlement close, availability promotion, and finance posting serialize on
the scoped tenant row. The close replays missing proven fee reversals in
bounded batches before reading adjustment sources. Only original commission
IDs written to the statement become settled.

A durable capture failure with retained proof of genuine funding blocks a
close when the failed line belongs to that vendor and currency and became
eligible in a covered interval. Settlement returns a conflict until capture
is repaired. Capture failures with missing funding evidence stay in the
capture repair queue.

Each close checks its requested window and any earlier closed periods for
the same vendor and currency. Financial effects in open gaps remain
available for their own statements. An effect that missed its original
closed period posts on the next eligible statement, which keeps the original economic timestamp in
`metadata.source_effective_at`. Existing source keys and historical reversal
keys prevent a second posting. A linked manual correction retains
`metadata.source_settlement_id` on its new settlement line.

New nonempty statements retain a source manifest. Approval, processing, and
completion compare source identities and amounts with that manifest in
addition to the existing signs, currency, totals, and checksum checks.
Statements from before the manifest requirement retain the historical
integrity checks and incompatible old balances require a separate linked
correction after finance review.
Explicit timezone offsets are converted to UTC before source selection and
storage, so equivalent offset/UTC requests share one statement. Periods use
whole seconds, matching the existing statement schema; unsupported fractional
boundaries are rejected rather than silently broadening a financial window.
Reconciliation and analytics evidence retain their separate microsecond clocks.

Model create/update/delete hooks enforce line immutability after close, even
when a statement is later disputed or the caller has cached its earlier state.
Moving a line to another parent does not bypass the original closed statement.

Current verification: the complete SettlementPayout module passed 62 tests
(276 assertions), including actual header/line mutation protection, context
switches, clock regression, carry proof, source signs, elapsed/adjacent/overlapping
periods, guarded HTTP validation and payout lifecycle.
The separate actual seven-source Reports integration passed four tests
(62 assertions), including genuine checkout, capture, fulfillment, commission
availability, statement generation and explicit verification. Isolated receipt
unit boundaries additionally use a mocked public Order provenance port. Source
integration and these suites overlap; they are not additive totals. Commission
late-refund/funding edge cases, dashboard integration, schema application and
release acceptance remain pending. This is not a completed release claim.

## Finance exception review

Manual and scheduled statement attempts open a tenant finance case when the
source read discovers a funded commission capture failure, an original refund
without frozen vendor ownership or established settlement time, an invalid
settled refund line, or an unproven automatic fee reversal. The case survives
rollback of the attempted close and records the exact source, tenant, vendor,
currency and first half-open source window. Repeated observations of a source update
one case and retain earlier reviews.

The maintenance queue also discovers zero-buyer-paid subsidy lines using
funding proof already retained by Commission. These cases identify excluded
lines for finance review. The pending fees and funding credits stay out of
settlements, and other eligible lines can still close.

Tenant finance users with the review permission can acknowledge a case with a
note or recheck the owner-module evidence. Capture rechecks require the original
commission snapshot and the absence of a corresponding active capture failure.
Refund rechecks require the scoped refund line or automatic reversal to have
its original evidence. Subsidy rechecks require the owner module to have
recognized availability with funding proof. The API retains the actor, note
and result of each review. Acknowledgment leaves the financial hold in place.
Once the evidence passes, settlement generation and payout approval proceed
through their usual workflows.

## Commission P2 payment assessment

| Option | Evidence available today | Decision |
|---|---|---|
| Provider reconciliation | Payment and Refund keep attempts, retained verified events, and scoped review cases. The installed provider lookup returns an unsupported result. Statement reconciliation checks internal source lines and totals. A manual payout keeps the operator's reference and transfer time. | Start with a read-only comparison against a source agreed with the provider and Finance. Keep discrepancies in review. A provider reference, statement check, or manual entry alone cannot verify an external transfer. |
| Automated seller transfers | SettlementPayout already checks an immutable statement, its currency and available balance, the payout delay, and the verified destination. The manual transition records a transfer that occurred elsewhere. | Keep transfers manual until an account-specific provider contract and an end-to-end reconciliation test prove that submission, retry, confirmation and recovery preserve one successful transfer per statement. |
| Seller-collected cash on delivery (COD) | Payment records tenant confirmation of buyer collection and retains the per-order tender allocation for new invoices. The ShippingProvider pilot can match a carrier remittance row with a booking, collection observation, and approved payment. The cash beneficiary remains unproven. | Keep seller-direct COD fee collection deferred until the funds recipient is established. A funded line accepted for settlement produces a positive sale credit and a fee debit in the existing payable ledger. That posting would overstate marketplace funds owed to a seller who already holds the sale proceeds. |

### Reconciliation and transfer gates

1. Agree on the provider account, currency, and live/test boundary. Retain each
   original payment, refund leg, or payout attempt and its scoped provider
   identity. Match incoming movements to this identity and exact amounts. For
   batch remittances, identify the bank credit, account and included source
   rows and reconcile gross, fees, net and currency before accepting the batch.
   Manual notes and unknown or conflicting matches stay in review.
2. For a future transfer adapter, retain one outbound attempt and its stable
   idempotency key before sending the instruction. Recheck the approved
   statement, payout delay, live attempt, verified recipient and destination
   binding at dispatch. An ambiguous response holds the attempt pending
   authoritative lookup. A replacement requires proven non-execution.
3. Apply verified terminal results through the ownership and state invariants
   in SettlementPayout. Reconcile the provider's terminal event to the
   provider and bank statements. The pilot must cover duplicate delivery,
   lost responses, delayed or out-of-order confirmations, wrong account or
   currency, revocation, and return of an already completed transfer. A
   returned transfer needs a separate financial record and review.

### Seller-collected COD accounting

Freeze the intended collector and beneficiary with the order or shipment
terms. Retain who actually received the cash, the scoped order and tender
identities, currency, amount, collection time and verification evidence. A
carrier observation describes collection. The matching remittance and
destination evidence describe where the collected funds went. See the
[Payment funding rules](payment.md#seller-allocation-and-invoice-recovery) and
[ShippingProvider remittance matching](shipping-provider.md#bosta-cod-remittance-reconciliation).

For a seller-proven receipt of 100.00 with a 10.00 commission and no other
funding components, recognize the 10.00 commission and track a 10.00 seller
receivable. The marketplace owes the seller 0.00 on that sale because the
seller already received the full 100.00. Clear the receivable against a
verified seller remittance, with a separate link to any authorized future
offset. A refund or commission reversal uses the original sale and the actual
refund payer to determine the remaining obligation. Unknown custody stays in
review, and historic statements retain their original entries.

The initial proposed pilot covers one seller order, one currency, and one
confirmed external cash collection, with explicit Finance ownership for
receivables and disputed entries. Mixed tender, split remittances,
cross-currency offsets, and ambiguous recipient evidence require separate
handling. The assessment leaves payout processing manual and Bosta bookings
disabled.
