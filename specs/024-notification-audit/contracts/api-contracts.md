# API Contract Deltas: Notification Module — Compliance Audit

No request/response shape changes, no route/name/middleware changes. All three requirements are internal (repository base class, transaction boundary, query efficiency) — no consumer-visible contract changes.

## Admin surface (`api/admin/v1/...`)

| Route name | Before | After |
|---|---|---|
| `admin-api.notifications.send` / broadcast endpoint | Same response shape; DB writes not atomic across the recipient loop | Same response shape; DB writes atomic (all-or-nothing) across the recipient loop; job dispatch timing shifts to post-commit (no consumer-visible difference — dispatch is fire-and-forget from the endpoint's perspective) |
| `admin-api.notifications.statistics` | Same payload shape, 6 queries | Same payload shape, 1 query |

## Tenant / User surfaces

No changes — read/mark-read/topic-subscription endpoints are untouched by all three requirements.
