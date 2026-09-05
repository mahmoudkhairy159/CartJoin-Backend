# Dashboard Widgets — Overview

One endpoint powering the landing screen: `GET /dashboard/widgets/{key}` — one widget per call,
four fixed admin keys, three period values. **There is no key-registry endpoint** — the frontend
hardcodes the keys. Verified against source 2026-09-04.

## Backend contract (verified against source)

`Modules/Dashboard/routes/admin-api.php` — a single route (`admin-api.php:9`); permission in the
controller constructor (`['auth:admin-api', 'permission:dashboard.show']`):

| Verb | Path | Permission |
|---|---|---|
| GET | `/api/admin/v1/dashboard/widgets/{key}?period=today|7d|30d` | `dashboard.show` |

- **Admin widget keys (exactly four**, hardcoded in `DashboardService::KEYS['admin-api']`,
  `DashboardService.php:17`): `overview`, `payment_health`, `vendor_approvals`, `support`.
- `period` accepts `today | 7d | 30d` (`WidgetRequest`, sometimes-validated); default `today`.
  Unknown key **or** invalid period → **404** (`dashboard::app.errors.not-found`) — the service
  throws `ModelNotFoundException`, the controller maps it properly.
- ACL: single key `dashboard.show`.

## Response shape

Envelope `{ data, success, statusCode }` where `data` is:

```jsonc
{
  "key": "payment_health",
  "period": "7d",
  "available": true,
  "data": { … },                 // widget-specific — see below
  "generated_at": "2026-09-04T…",
  "cache_ttl_seconds": 300
}
```

Widget payloads (raw arrays, no Resources):

| Key | `data` contents |
|---|---|
| `overview` | Full platform metric set: `revenue` (**money string** via bcmath 2dp), `orders`, `tenants`, `vendors`, `failed_payments`, `pending_vendor_approvals`, `open_support_tickets` — ints otherwise |
| `payment_health` | `{ failed_payments: <int> }` |
| `vendor_approvals` | `{ pending_vendor_approvals: <int> }` |
| `support` | `{ open_support_tickets: <int> }` |

Server-side cache: `Cache::remember` keyed
`dashboard:admin-api:{actorId}:{tenantId|0}:{vendorId|0}:{key}:{period}:base`, TTL
`dashboard.cache_ttl_seconds` (default 300). Identical repeat calls within 5 minutes are served
from cache — do not build a spinner-heavy auto-refresh faster than that. (Note:
`documentation/modules/dashboard.md` describes a currency discriminator in the cache key; the code
has none — the key ends at `:base`.)

## Constraints

1. **Keys are hardcoded client-side** (`nav.config`/dashboard page), period is a segmented
   control — three values only.
2. Four sequential GETs render the landing screen (one per widget); fire them in parallel,
   **each with its own skeleton state** — one slow widget must not block the other three.
   Use the loading interceptor's opt-out for background refreshes.
3. `revenue` is the only money field — string formatting rules apply; every other number is an
   int counter.
4. Widgets are read-only telemetry; there is no drill-down endpoint behind them. Link `failed_payments`
   → `/payments?status=failed`, `pending_vendor_approvals` → the tenant-vendors screen,
   `open_support_tickets` → `/support-tickets` — client-side navigation, not API-driven.
5. 404 on a widget means the key registry changed — degrade to a hidden tile, not a crash.

## Landing dashboard presentation follow-up (2026-09-05)

The existing `src/app/features/dashboard/dashboard.component.scss` now wraps quick-link text,
provides keyboard-equivalent surface feedback, limits hover lift to fine pointers, mirrors RTL
arrows, and bounds decorative entry motion with reduced-motion support. Data/widget contracts
and component logic are unchanged. The shared route/card/button refinements, Tagus references,
reusable snippets, and verification limits are in [UI/UX polish](ui-ux-polish.md).
