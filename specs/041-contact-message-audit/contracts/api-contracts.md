# API Contract Deltas: ContactMessage Module — Compliance Audit

## User surface (`api/user/v1/contact-messages`)

| Route name | Before | After |
|---|---|---|
| `POST /contact-messages` | No rate limit; doc claims guest access, code requires auth | Rate-limited (`throttle`); doc corrected to state authenticated-customer-only |

## Admin surface (`api/admin/v1/contact-message/...`)

| Route name | Before | After |
|---|---|---|
| `GET/POST /contact-message/reports`, `/reports/export` | Crashes with fatal error on any exception | Returns a graceful error response |
| `PATCH /contact-message/contact-messages/{id}/status` | `updated_by` writes may violate FK constraint for tenant admins (N/A on Admin surface — `admin-api` writes always succeed since it's the actor the FK expects) | No behavior change for Admin surface (already worked) |
| `/reports/export` | No rate limit | Rate-limited |

## Tenant surface (`api/tenant/v1/contact-message/...`)

| Route name | Before | After |
|---|---|---|
| `PATCH /contact-message/contact-messages/{id}/status` | Throws a DB integrity-constraint violation | Succeeds, writing a correctly-typed polymorphic `updated_by` |

## Response shape

No response field changes on any surface — `updated_by_id`/`updated_by_type` are internal audit fields, not currently exposed in any API Resource.
