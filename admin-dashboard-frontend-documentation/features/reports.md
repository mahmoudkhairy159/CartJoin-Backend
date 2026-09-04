# Reports — Ops (snapshot reads + queued JSON exports)

Cross-tenant platform reports in ten fixed types. Reads are synchronous snapshots (fast, and
**never 404** — an unavailable report says so in-band); exports are queued jobs with a UUID,
a JSON download URL, and a 24-hour life. Verified against source 2026-09-04.

## Backend contract (verified against source)

`Modules/Reports/routes/admin-api.php` — three routes; permissions in the controller
constructor per action:

| Verb | Path | Permission | Notes |
|---|---|---|---|
| GET  | `/api/admin/v1/reports/{type}`          | `reports.show`   | Synchronous snapshot read |
| POST | `/api/admin/v1/reports/{type}/export`   | `reports.export` | Queues a job, returns `{job_id}` |
| GET  | `/api/admin/v1/reports/exports/{jobId}` | **auth only — no permission** | Job status/download |

- **The ten `{type}` values** (fixed map, `ReportsServiceProvider.php:50`): `revenue`, `orders`,
  `inventory`, `coupons`, `payments`, `shipping`, `products`, `users`, `refunds`, `profit`.
  They are **not an enum** — hand-write the union and the nav.
- **Unknown type is a 200, not a 404**: the payload is
  `{ report_type, available: false, reason: 'not_yet_available' }`. A not-yet-implemented report
  and a typo render identically — validate `type` client-side against the union first.
- Query params (only these): `period` — `daily | weekly | monthly` (default granularity via
  `period()` validation; anything else → **422** via `abort`), `from` / `to` — `Y-m-d`, 
  `from <= to` enforced, else **422**; defaults: from = today 00:00, to = from.

## Report payload

A **flat aggregate object** — no date bucketing, no row list, no pagination (exception:
`products` embeds `top_products`, ≤ 10 rows). Keys vary per type but follow the conventions:

- **Money is a bcmath string (2dp)**: `paid_total`, `refunded_total`, `net_revenue`,
  `discount_total`, `gross_sales`, `net_sales`, `commission_earned`, `platform_profit`,
  `vendor_payable`, `credit_note_total`, per-product `revenue`/`refunded`, … String end-to-end.
- Status/destination breakdowns arrive as maps keyed by **lowercased enum names**
  (`by_status: { "succeeded": 12, … }`) — plain strings, not enums; tolerate unknown keys.
- Reads hit the `commerce_report_snapshots` table maintained by a scheduled nightly job
  (01:00, fanned out per tenant). A snapshot miss → `available:false` — the UI should say
  "not generated yet", not "error".

## Export lifecycle (third export variant — plan §6.5)

1. `POST /reports/{type}/export` (same `period`/`from`/`to` params) → **`{ "job_id": "<uuid>" }`**.
2. Poll `GET /reports/exports/{jobId}` → cache-backed payload
   `{ status, actor_type, actor_id }` with `status ∈ queued | processing | ready | failed`
   (plain strings — **not** the §6.5-A `QUEUED|PROCESSING|…` names and **not** an enum).
   When `ready` it adds **`download_url`** and **`expires_at`** (now + 24h).
3. `download_url` points at a **JSON file** on the local disk (`reports/{jobId}.json`) — fetch it
   as a file (bearer-authenticated download) and save it; there is no CSV/stream.
4. **Actor-scoped**: the status endpoint 404s for a `jobId` requested by a *different* admin, and
   for missing/expired keys. Missing permission on the status endpoint is irrelevant — it is
   auth-only by design; ownership is the security boundary.
5. Job runs on the **`exports`** queue (`ExportReportJob`, `RunsWithoutTenancy`).

## Constraints

1. `<app-export-button mode="async">` fits, but with custom polling: status names differ from
   §6.5-A, the payload is cache-backed, and `EXPIRED` never appears — expiry just 404s. Handle
   the 404 as "expired — run it again".
2. Reports are cross-tenant platform-wide; there is no `?tenantId=` on any of the three routes.
3. Flat aggregates → KPI-card layouts (`commissions.md`/`loyalty.md` pattern), not data-tables
   (except `top_products`).
4. `documentation/modules/reports.md` agrees on all three routes, the ten types, the
   `not_yet_available` semantics, the `exports` queue and 24h availability — no drift.
