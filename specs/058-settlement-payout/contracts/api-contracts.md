# API Contract: SettlementPayout Manual MVP

**Revised:** 2026-08-05

All routes use the project response envelope. IDs shown below are route parameters; `tenant_id` is never accepted in a request body. Decimal amounts are strings. Wrong-scope resources return 404.

## Tenant surface — `api/tenant/v1`

| Method | Path | Permission | Input / behavior |
|---|---|---|---|
| GET | `/settlement-settings` | `tenantPermission:settlement-settings.show` | Paginated current-tenant settings |
| PUT | `/settlement-settings/{vendor}` | `tenantPermission:settlement-settings.update` | currency, cadence, timezone, closing_day, delay, minimum, enabled |
| GET | `/settlements` | `tenantPermission:settlements.show` | Filters: vendor, currency, status, period range |
| POST | `/settlements/generate` | `tenantPermission:settlements.create` | vendor_id, currency_id, period_start/end; no tenant_id |
| GET | `/settlements/{settlement}` | `tenantPermission:settlements.show` | Detail + immutable lines + payout summary |
| POST | `/settlements/{settlement}/approve` | `tenantPermission:settlements.approve` | payout_account_id, optional note/idempotency key |
| POST | `/settlements/{settlement}/dispute` | `tenantPermission:settlements.dispute` | required reason |
| POST | `/settlements/{settlement}/resolve-dispute` | `tenantPermission:settlements.resolve-dispute` | required resolution note |
| POST | `/settlements/{settlement}/adjustments` | `tenantPermission:settlements.adjust` | signed amount, type/reason/source refs; creates future Commission adjustment |
| POST | `/settlements/{settlement}/exports` | `tenantPermission:settlements.export` | queued CSV export request |
| GET | `/payouts` | `tenantPermission:payouts.show` | Filters: vendor, status, currency, dates |
| GET | `/payouts/{payout}` | `tenantPermission:payouts.show` | Detail + event timeline; masked destination |
| POST | `/payouts/{payout}/process` | `tenantPermission:payouts.update` | idempotency key; pending → processing |
| POST | `/payouts/{payout}/record-paid` | `tenantPermission:payouts.update` | provider, transfer_reference, transferred_at, optional proof_reference/note |
| POST | `/payouts/{payout}/fail` | `tenantPermission:payouts.update` | failure code/reason |
| POST | `/payouts/{payout}/retry` | `tenantPermission:payouts.retry` | failed → pending |

## Vendor surface — `api/vendor/v1`

Every route requires approved workspace membership and is read-only.

| Method | Path | Permission | Behavior |
|---|---|---|---|
| GET | `/settlements` | `vendorPermission:settlements.show` | Own vendor + resolved tenant only |
| GET | `/settlements/{settlement}` | `vendorPermission:settlements.show` | 404 outside dual scope |
| POST | `/settlements/{settlement}/exports` | `vendorPermission:settlements.export` | Queued, authorization rechecked on download |
| GET | `/payouts` | `vendorPermission:payouts.show` | Own vendor + resolved tenant only |
| GET | `/payouts/{payout}` | `vendorPermission:payouts.show` | Masked destination/event timeline |

## Admin surface — `api/admin/v1`

| Method | Path | Permission | Behavior |
|---|---|---|---|
| GET | `/settlements` | `permission:settlements.show-all` | Cross-tenant filtered read |
| GET | `/payouts` | `permission:payouts.show-all` | Cross-tenant filtered read |
| GET | `/payouts/reconciliation` | `permission:payouts.reconcile` | held/failed/stale/missing-evidence filters |
| POST | `/payouts/{payout}/hold` | `permission:payouts.hold` | required reason; eligible states only |
| POST | `/payouts/{payout}/release-hold` | `permission:payouts.hold` | required resolution note |

## User surface

None. Remove the generated User controller and do not register a User route group.

## Response resources

`SettlementResource` includes number, vendor summary, currency, half-open period, status, decimal totals, carry-forward, lifecycle timestamps, approval/dispute summary, lines, and payout summary. `PayoutResource` includes number, settlement, amount/currency, status, provider/channel, masked destination, transfer reference/time, proof availability flag, failure/hold summary, timestamps, and events. Neither exposes full payout account references, raw payloads, or internal exception details.

## Error semantics

- 401 unauthenticated;
- 403 authenticated without permission;
- 404 wrong tenant/vendor or missing record;
- 409 may be used for a database-detected idempotency race returned as an existing result; business state violations use 422 with stable error code;
- 422 validation, invalid transition, unsupported currency, no verified account, below-minimum/non-positive approval.
