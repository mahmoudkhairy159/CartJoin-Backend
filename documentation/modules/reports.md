# Reports Module

> **Status:** Implemented — P2 snapshot-backed reporting (revised 2026-08-06)

**Namespace:** `Modules\Reports`  
**Guards:** `admin-api`, `tenant-api`, `vendor-api`  
**Routes:** `api/admin/v1`, `api/tenant/v1`, `api/vendor/v1`

## Responsibility

Reports reads finalized transactional data during scheduled generation and
serves exact-period snapshots. It never mutates orders, payments, inventory,
coupons, products, users, or shipments and never runs a heavy aggregate during
a report read.

## Registered report types

`revenue`, `orders`, `inventory`, `coupons`, `payments`, `shipping`,
`products`, `users`, `refunds`, and `profit` are backed by the current live
source tables.

The coupon report counts each confirmed invoice redemption once at store and
platform scope when at least one benefiting order was paid. It sums the
frozen merchandise and shipping shares of paid orders, and the vendor view
uses only that vendor's shares. Legacy order-anchored records keep their
original order attribution and report date. Currency rows
identify their currency and show total and shipping-only savings.
`discount_total` is null when the report spans multiple currencies.

`campaigns` contains one row per store, coupon identity, recorded code and
currency with activity in the selected period. Store and platform snapshots
also include `campaign_vendors` with the same metrics for each seller.
Vendor snapshots show that seller's figures in `campaigns`.

Rows for generated codes include `batch_id` and `batch_name`. The
`batches` section rolls up activity per batch and currency across its codes.
Store and platform snapshots also include `batch_vendors`, which breaks the
same metrics down by seller. Vendor snapshots limit the batch totals to that
vendor's own order attribution. Batches appear when at least one code has
activity in the selected window.

| Field | Definition |
|---|---|
| `reserved_uses` | Redemptions placed in the period that still hold a usage slot at snapshot generation. |
| `confirmed_uses` | Paid invoice redemptions confirmed in the period. Legacy order-linked rows retain their original placement-date basis. |
| `discount_total` | Confirmed merchandise and shipping savings combined. |
| `shipping_discount_total` | The shipping portion of the confirmed discount total. |
| `refund_count`, `refunded_total` | Succeeded refunds on coupon-benefiting orders, dated by settlement. They include refunds for purchases confirmed in earlier periods. The amount is the customer refund for the order, independent of coupon savings. |

The store total counts a shared invoice once even when it appears under two
vendors. A null vendor covers first-party orders and legacy uses without
proven seller attribution. An ambiguous legacy refund is omitted. Existing
snapshots retain their summary until regenerated. An authorized coupon export
builds and saves a fresh snapshot for the requested period in the export queue.

`top-categories`, flash-sale comparison, cross-tenant vendor consolidation, and
moderation queue remain explicitly unavailable until their source attribution
is reliable. The API returns `available: false` and
`reason: not_yet_available`; it does not fabricate zero data.

### Period semantics

`from`/`to` are inclusive calendar dates. Every generator filters with a
sargable half-open timestamp range (`col >= from 00:00:00 AND col < to+1day
00:00:00`) rather than `DATE(col)`, so the same SQL runs on MySQL and SQLite.

- Captured money (revenue, profit) is keyed on `orders.paid_at` /
  `payments.paid_at` with payment status in `paid | partial_refund | refunded`.
- Refunded money is keyed on settlement: `refunds.status = succeeded` and
  `COALESCE(refunds.settled_at, refunds.updated_at)` in range.
- Commission ledger rows (`order_item_commissions`, `commission_adjustments`)
  are keyed on `created_at`, mirroring `CommissionSettlementQuery`.

### Vendor attribution (AUTH-001)

Vendor ownership of an order is the **frozen `order_items.vendor_id`
snapshot** captured at placement. No generator joins `products.vendor_id`
(products are mutable and deletable). An order belongs to a vendor when
`EXISTS (order_items WHERE order_id = orders.id AND vendor_id = :vendor)`;
the EXISTS keeps one row per order so a historical multi-vendor order is
counted once. Since 079-multi-vendor-checkout every order is single-vendor by
construction and the single checkout payment carries `payments.invoice_id`
with `payments.order_id = NULL`, so vendor-scoped money is measured at the
**order** level, never through `payments.order_id`.

### `revenue`

Tenant / admin scope (payments are the source of truth):

```json
{
  "paid_total": "350.00",
  "refunded_total": "30.00",
  "net_revenue": "320.00",
  "payment_count": 2
}
```

Vendor scope (order level, EXISTS on `order_items.vendor_id`):

```json
{
  "paid_total": "200.00",
  "refunded_total": "30.00",
  "net_revenue": "170.00",
  "order_count": 1
}
```

| Field | Meaning |
|---|---|
| `paid_total` | Gross captured. Tenant: `SUM(payments.amount)`; vendor: `SUM(orders.grand_total)` of the vendor's captured orders. |
| `refunded_total` | `SUM(refunds.amount)` succeeded and settled in range (vendor scope: only refunds whose order carries that vendor's items). |
| `net_revenue` | `paid_total − refunded_total`. |
| `payment_count` / `order_count` | Row count of the source used. |

### `products`

`top_products[].revenue` is net of refunds — `SUM(line_total −
refunded_amount)` — and each row also reports `refunded`
(`SUM(refunded_amount)`). Vendor scope filters on `order_items.vendor_id`.

### `refunds`

Population = refunds **created** in the period (count, `by_status`,
`by_destination`, `pending_total`). `refunded_total` is money that left the
business, measured on settlement so it reconciles with `revenue` and `profit`.

```json
{
  "refund_count": 2,
  "by_status": { "pending": 1, "succeeded": 1 },
  "by_destination": { "original_payment": 2 },
  "refunded_total": "30.00",
  "pending_total": "10.00",
  "credit_note_count": 1,
  "credit_note_total": "30.00"
}
```

| Field | Meaning |
|---|---|
| `refund_count` | Refunds created in range. |
| `by_status` | Count keyed by `RefundStatus` name (`pending`, `manual_pending`, `succeeded`, `failed`). Only statuses present appear. |
| `by_destination` | Count keyed by `RefundDestination` name (`original_payment`, `wallet`). |
| `refunded_total` | `SUM(amount)` of succeeded refunds settled in range. |
| `pending_total` | `SUM(amount)` of `pending` + `manual_pending` refunds created in range. |
| `credit_note_count` / `credit_note_total` | `credit_notes` issued in range; total is `SUM(grand_total)`. |

Vendor scope returns the same shape, restricted to refunds (and credit notes,
through `credit_notes.refund_id → refunds.order_id`) whose order has
`order_items.vendor_id = vendor`.

### `profit`

The period P&L computed from the ledgers. All money fields are bcmath
strings (`DECIMAL(12,2)` semantics).

Tenant / admin scope:

```json
{
  "gross_sales": "350.00",
  "refunds": "30.00",
  "net_sales": "320.00",
  "discounts": "10.00",
  "tax_collected": "20.00",
  "shipping_collected": "5.00",
  "commission_earned": "28.50",
  "commission_reversed": "3.00",
  "commission_adjustments": "-3.00",
  "net_commission": "25.50",
  "vendor_payable": "294.50",
  "platform_profit": "25.50",
  "first_party_sales": "50.00",
  "tenant_profit": "75.50",
  "order_count": 3,
  "refund_count": 1
}
```

| Field | Definition |
|---|---|
| `gross_sales` | `SUM(orders.grand_total)` for orders with `payment_status IN (paid, partial_refund, refunded)` and `paid_at` in range. |
| `refunds` | `SUM(refunds.amount)` succeeded and settled in range. |
| `net_sales` | `gross_sales − refunds`. |
| `discounts` / `tax_collected` / `shipping_collected` | `SUM(orders.discount_total / tax_total / shipping_total)` over the same orders. |
| `commission_earned` | `SUM(order_item_commissions.commission_amount)` with status `available` or `settled`, created in range. |
| `commission_reversed` | `SUM(commission_amount)` with status `reversed`, created in range. Reported only; never part of `earned`. |
| `commission_adjustments` | `SUM(commission_adjustments.amount)` created in range (signed; refund clawbacks are negative). |
| `net_commission` | `commission_earned + commission_adjustments` — same semantics as `CommissionSettlementQuery`. |
| `vendor_payable` | `net_sales − net_commission`: owed to vendors before payouts. |
| `platform_profit` | `net_commission` — the marketplace's own earnings. |
| `first_party_sales` | `SUM(line_total − refunded_amount)` of order items with `vendor_id IS NULL` on the captured orders (tenant-owned catalog). |
| `tenant_profit` | `net_commission + first_party_sales`. |
| `order_count` / `refund_count` | Captured orders / succeeded refunds in range. |

Vendor scope (every aggregate restricted to that vendor's orders, commissions,
and adjustments):

```json
{
  "gross_sales": "200.00",
  "refunds": "30.00",
  "net_sales": "170.00",
  "commission_charged": "16.00",
  "vendor_earnings": "154.00",
  "order_count": 1,
  "refund_count": 1
}
```

| Field | Definition |
|---|---|
| `commission_charged` | The vendor's `net_commission` (`earned + adjustments`). |
| `vendor_earnings` | `net_sales − commission_charged`. |

Admin (platform) snapshots pass `tenant_id = NULL` and aggregate across all
tenants, exactly like the other generators.

## API

```text
GET  /api/{admin|tenant|vendor}/v1/reports/{type}
POST /api/{admin|tenant|vendor}/v1/reports/{type}/export
GET  /api/{admin|tenant|vendor}/v1/reports/exports/{jobId}
GET  /api/{admin|tenant|vendor}/v1/reports/exports/{jobId}/download
```

Tenant scope comes from the authenticated tenant admin. Vendor scope requires
the authenticated vendor, `X-Tenant-ID`, and an approved `tenant_vendors`
relationship; wrong scope returns 404. Admin snapshots use nullable
`tenant_id` for cross-tenant aggregation.

## Generic export download contract — 19 November 2026

The legacy generic export flow (`ExportReportJob` / `ExportTenantReportJob`)
now publishes durable, actor-bound private downloads; the useless unsigned
`Storage::disk('local')->url(...)` link is no longer produced.

- **Enqueue** (`POST reports/{type}/export`) freezes an immutable request
  tuple in the new module-owned `report_export_files` table: `public_id`
  (the jobId UUID), report type, original tenant/vendor scope, granularity
  (`tinyInteger` `ReportGranularity` enum), window, owning actor
  (`CohortActorType`), and an exact 24-hour `expires_at`. The transient
  `reports:export:{jobId}` cache entry remains for legacy status parity.
- **Execution** re-checks current identity, `reports.export` permission,
  tenant binding and vendor workspace approval; any loss fails the run
  closed (`access_revoked`, no artifact). Runs are claimed with a CAS on the
  original attempt counter plus a monotonic increment (`queued → processing`),
  so a stale pre-recovery row snapshot can never reuse or reset an attempt
  number. Each attempt writes its own attempt-owned staging file
  (`reports/{publicId}-a{attempt}.json.part`). Publication is atomic under a
  current-claim row lock: the enclosed transaction verifies this exact
  unexpired attempt still owns the run, moves the staging file into the
  pinned artifact, and only then marks it ready — readers never see ready
  without the published file, and failed I/O never advertises readiness. A
  late, stale or superseded attempt cannot resurrect status, displace a
  newer artifact, or delete another attempt's staging file (it removes only
  its own). Profit definition-v2 gating is unchanged. Any execution failure
  is recorded durably inside `handle()` under the still-known fenced claim
  and rethrown; the framework `failed()` callback resolves from the original
  queued payload without runtime claim state and can therefore never demote
  a newer attempt.
- **Status** (`GET reports/exports/{jobId}`) serves cohort rows first, then
  the durable row, then the legacy cache entry (binding-only, transitional).
  Durable payloads: `queued|processing` →
  `{status, actor_type, actor_id, report_type, definition_version: null}`;
  `ready` → adds `expires_at` (+ `definition_version: 2` for profit; a
  non-v2 profit row reports `failed` / `definition_changed` and the
  historical file is preserved but withheld); `failed` → adds `reason`
  (`definition_changed`, `not_generated`, `access_revoked`).
  No unsigned `download_url` is ever emitted.
- **Download** (`GET reports/exports/{jobId}/download`, route name
  `reports.download`, `whereUuid`) serves cohort exports through their
  unchanged dedicated contract first; every other id resolves the durable
  row independently bound to public id, enqueuing actor and original
  tenant/vendor scope, re-checks current identity/permission/workspace,
  exact expiry, profit-v2, the pinned derived path
  (`reports/{publicId}.json`, symlink and canonical-containment checks), and
  streams a private `Cache-Control: private, no-store` JSON attachment named
  `{report_type}.json`. Wrong resource, tenant, actor, permission or
  workspace is 404; missing route permission is 403; unauthenticated or
  deactivated actors are 401. Admin requests carry no scope parameter: the
  stored explicit tenant filter stays authoritative and a since-deleted
  scope tenant/vendor closes access (never silently widened to global).
- **Legacy limits.** Cache-only pre-migration entries keep binding-only
  status semantics; their downloads are provable only for `admin-api`
  (scoped legacy entries carry no verifiable workspace scope and stay 404 —
  owners re-request and receive a durable export). The known old-profit
  artifact withholding and `artifactProfitVersion` classification are
  preserved; unknown legacy ownership is never guessed.
- **Maintenance.** `ReconcileReportExports` (queue `maintenance`, every five
  minutes) deletes expired pinned artifacts and abandoned attempt-owned
  staging files (`reports/{publicId}-a{attempt}.json.part`, discovered per
  public id within one bounded listing per pass), advances a durable
  `cleaned_at` cursor so bounded 100-row passes cannot starve and failed
  deletions retry, fails stalled processing leases, and re-dispatches lost
  queued runs. Cleanup metadata survives cache eviction and actor
  deletion; no foreign keys are used so metadata also survives tenant and
  vendor record changes.

## Storage and jobs

The existing `commerce_report_snapshots` table stores the report key, exact
period, JSON payload, and generation time. Replacement is logical and
transactional because the legacy table has no unique constraint.

- `GenerateReportsSnapshotsJob`: daily at 01:00; failures are isolated per
  tenant and report type.
- `CleanOldReportSnapshotsJob`: weekly; removes snapshots older than 90 days.
- `ExportReportJob` / `ExportTenantReportJob`: use the `exports` queue and
  make a private result available for exactly 24 hours through the
  authenticated download contract above.

See [specs/064-reports/spec.md](../../specs/064-reports/spec.md) for the
complete requirements and implementation boundary.

## Retained customer cohorts — 19 November 2026

The `customer-cohorts` report is a dedicated monthly retained-fact report, separate from legacy `users` counts and financial revenue reports. See [definitions, APIs, coverage, queue recovery and acceptance](../planning/32-retained-customer-cohorts.md). `reports.generate` authorizes queued generation; reads use exact existing snapshots. Cohort exports are durable private authenticated downloads with current actor permission and vendor approval checks. Unknown legacy history is exposed, never backfilled.

## Retained shopping funnel — development checkpoint, 19 November 2026

`shopping-funnel` measures new, optionally admitted 24-hour journeys with five ordered stages. It does not repurpose old recommendation counters, infer historical abandonment or count verified humans. Its daily-entry window, queues and dedicated private exports are separate from the monthly cohort definition. See [the report contract, coverage and recovery rules](reports-shopping-funnel.md). Source collection is off by default and requires its own versioned browser choice; this implementation record does not imply live deployment.


## Recorded order operations (development checkpoint)

The dedicated `reports/order-operations` snapshot/generation/private-export API separates three populations: all first-party and vendor child orders placed in the selected days; cancellation events occurring in those days; and accepted vendor commitments due in those days. The primary cancellation share is observed at a frozen exclusive UTC cutoff with no30-day truncation. Known open orders stay in the placement denominator. Unknown history suppresses overall rates rather than becoming zero or seller fault.

First-party orders retain dispatch progress, supported latency and cancellation coverage even without a vendor SLA. No first-party clock is invented from shipping ETA. Exact whole-order evidence and source-owned historical refinements remain distinct from labels, partial parcels and mutable current status. Nearest-rank latency summaries declare sample counts; integer microsecond subtraction precedes whole-second flooring. A supported original whole-order receipt is not erased when later refinement coverage is incomplete; overall SLA rates still require complete relevant proof.

See [the complete operational wire and invariants](order-operations-report-wire.md) and [planning34](../planning/34-order-operations-performance.md). Reports consumes bounded Order, Shipping and MarketplaceOps interfaces, never foreign transactional models. Source-only legacy diagnostics are separate for placement, event and due populations. Vendor scope contains only frozen own participation; current workspace approval is checked again for queued work and private downloads. Customer signup origin is never a commerce/report scope.

Generation and export reuse Reports' durable actor/work enums with independent storage and definitions. Work has three attempts, broker-loss repair, fencing and monotonic publication. Duplicate export requests share one actor/scope/snapshot/request-day budget. Exact owned private files expire after24hours, while central cleanup metadata survives owner deletion. `reports.operations_source_is_test` is a trusted server-only default-false producer flag, never a request option. Test failure alone is not captured test provenance. Essential COD operations do not require cash collection.

Focused API/work/schema and real retained-source integration have development tests. Final combined regressions, dashboard/browser/media acceptance, reviewed development schema application and master publication are tracked separately; no live deployment or automatic seller action is implied. Automatic fulfillment remains defaultOFF outside explicitly scoped tests.


## Profit fee and manual balance attribution

The profit summary keeps platform fees separate from signed vendor balance adjustments. `commission_adjustments` contains only negative automatic REFUND/RETURN fee reversals bound to the original commission tenant, vendor, currency, order and item, and a succeeded matching refund. MANUAL, CORRECTION and GOODWILL amounts are exposed separately as `manual_vendor_adjustments` and `manual_vendor_adjustment_count`; positive values are vendor credits and negative values are vendor debits. They do not change `net_commission`, `platform_profit`, or `tenant_profit`.

Original AVAILABLE/SETTLED fee snapshots remain compatible. A fully REVERSED fee enters the earned original only if it has a recorded availability or prior settlement marker; PENDING and unfunded reversed snapshots cannot imply earned commission merely from confirmation. The eligible original fee is included once and its automatic negative reversal is applied once. A full same-period reversal therefore nets to zero instead of subtracting a fee whose original was discarded.

Original fee recognition uses the recorded availability time where present, otherwise its legacy creation time. A reversal is recognized at the later of its own creation and the original availability time. This prevents an early reversal from appearing in a closed period before its fee was first eligible. A later-period fee reversal may legitimately produce negative net commission for that period.

`vendor_earnings` and `vendor_payable` retain their existing commerce subtotal semantics for compatibility. They exclude manual balance adjustments, opening/carry balances and actual transfers and must not be presented as a reconciled cash balance or an instruction to pay. The report reads existing ledgers only and never changes a fee, adjustment, refund, order or payment.


## Banner performance

`GET /api/tenant/v1/reports/banner-performance` uses `reports.show` and the
authenticated tenant workspace. It reads retained, non-test observations from
the storefront measurement journey. The date range selects impression dates
in UTC and can include today. Clicks are attributed to the impression even
when recorded on the following day. The API returns counts, CTR as a ratio,
placement totals and paginated banner-by-placement rows. [Banner API contract](../api-reference.md#banners-tenant)

## Profit definition-v2 cache maintenance (development, 19 November 2026)

New profit snapshots retain `definition_version: 2`. Old or unversioned profit snapshots return `available: false` with `reason: definition_changed`; GET reads never regenerate data. Other report definitions and customer cohorts are unchanged. The explicit `php artisan reports:refresh-legacy-profit` maintenance command only queues refresh jobs for existing legacy profit cache identities in bounded ID pages. Workers recheck the original row ID, tenant, storage key and exact historical window, plus tenant existence and current workspace approval. Valid existing global vendor cache identities remain global. Repeated jobs skip already refreshed rows. Refresh replaces derived cache data only; it never changes financial ledgers. Manual vendor balance adjustments remain separate from recognized platform fees.

Profit exports fail with `definition_changed` or `not_generated` instead of publishing an unavailable report. New export statuses retain their report type and verified definition version. After checking actor ownership, legacy ready statuses inspect a safe local artifact path (at most 16 MiB): a known old profit payload has its current download status withheld while the historical file is preserved. Missing-type, malformed, absent or oversized artifacts remain unclassified and retain existing generic export behavior; no report type is guessed.

Separate existing export delivery limitation — resolved 19 November 2026: the local disk uses `storage/app/private`, `serve: true` and private visibility. The legacy unsigned `Storage::disk('local')->url(...)` download links are no longer produced; generic exports are delivered through the authenticated, actor-bound download contract documented above, with durable `report_export_files` ownership/cleanup metadata. Cache-only legacy entries retain binding-only status semantics and admin-only provable downloads; scoped legacy entries stay closed until their owners re-request.
