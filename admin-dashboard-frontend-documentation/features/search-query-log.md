# Search Query Log — Ops (read-only, one endpoint)

What shoppers searched for, per tenant, with result counts — the raw material for merchandising
and zero-result fixes. Verified against source 2026-09-04.

## Backend contract (verified against source)

`Modules/Search/routes/admin-api.php` — a single route (`admin-api.php:15`):

| Verb | Path | Permission |
|---|---|---|
| GET | `/api/admin/v1/search/query-log` | `search-query-log.show` |

`auth:admin-api` sits on the route group (`:14`), the permission in the controller constructor.
That is the **entire** admin surface of the Search module — no aggregates, no top-terms endpoint,
no export. ACL: exactly `search-query-log.show`.

## Behaviour

- Hand-rolled filters (`SearchController.php:46-56`): `tenantId` (int), `zeroResultsOnly`
  (boolean — `result_count = 0`), `dateRange` (2-element array). Note the param is
  `zeroResultsOnly`, not an `isActive`-style flag.
- `per_page` read explicitly, default 15. Fixed `latest()` ordering — no sort control.
- **No user attribution**: rows carry no user id — privacy by omission. Do not design a
  "searches by customer" view from this data; it does not exist.

## Response shape

`SearchQueryLogResource`: `id`, `tenant_id`, `query` (raw string — render with bidi isolation
for Arabic UIs; it is user input), `result_count` (int), `filters` (decoded `filters_json` —
untyped; render as key/value chips, tolerate any shape), `created_at`.

Standard `data` + `pagination` envelope. No money, no enums, no labels.

## Feature shape

A single list screen: filter bar (tenant select, zero-results toggle, date range), table, and a
client-side "top queries" summary computed from the current page (the API provides no aggregate).
The zero-results toggle is the operational core — that filtered view is what a merchandiser
works from. Treat `query` as untrusted user input: escape on render (Angular does by default),
never `innerHTML`.

No `X-Tenant-ID`; `?tenantId=` narrows. `documentation/modules/search.md:65-66` agrees on the
route and filters (it omits `per_page` — minor).
