# Audit Logs — Ops (read-only)

Cross-tenant audit trail over Spatie activity-log records: list, show, and a **JSON-capped
export that is not a file download**. Verified against source 2026-09-04.

## Backend contract (verified against source)

`Modules/AuditLog/routes/admin-api.php` — three GETs; `auth:admin-api` on the group,
permissions in the controller constructor:

| Verb | Path | Permission |
|---|---|---|
| GET | `/api/admin/v1/audit-logs`        | `audit-logs.show`   |
| GET | `/api/admin/v1/audit-logs/export` | `audit-logs.export` |
| GET | `/api/admin/v1/audit-logs/{id}`   | `audit-logs.show`   |

ACL: exactly those two keys. Strictly read-only — no write routes or FormRequests exist in the
module at all. Unknown id → **404**.

## Behaviour

- `per_page` default 15; eager-loads `subject`/`causer` **but never serializes them** (only the
  morph type/id columns cross the wire).
- Filters (`AuditLogFilter`, camelCase): `search` (description/log_name/event/subject_type LIKE),
  `event`, `subjectType`, `subjectId`, `causerType`, `causerId`, `dateRange[2]`.
  **`tenantId` exists in the filter class but the admin controller strips it**
  (`$request->except(['tenant_id'])`) — the platform audit view is deliberately tenant-blind, so
  this screen has **no tenant filter and no tenant column filter param**; rows still carry
  `tenant_id` for display.
- No enums: `log_name`, `event`, `description` are free strings from the Spatie logger. Don't
  invent chip taxonomies from sample data — group client-side and tolerate new values.

## Response shape

`AuditLogResource`: `id`, `tenant_id`, `log_name`, `description`, `event`, `batch_uuid`,
`subject_type`, `subject_id`, `causer_type`, `causer_id`, `properties` (redacted JSON —
`auditlog.redacted_fields` is applied at write time; treat as untyped), `created_at`,
`updated_at`.

- **`subject_type`/`causer_type` are raw PHP FQCNs** (e.g. `Modules\User\App\Models\User`).
  Same policy as `orders.md`'s actors: never render them; map basename → label client-side via
  the shared `auditEntityType()` helper.
- `properties` is the interesting payload (old/new values). Render through the generic JSON
  viewer (`commissions.md`'s), not a fixed field list — its shape varies by event.

## The export that isn't

`GET /audit-logs/export` runs the **same filtered query, caps at 10,000 rows, and returns JSON
in the standard envelope** (`AuditLogResource::collection` inside `successResponse`) — **no CSV,
no stream, no job, no download**. It is neither of the plan §6.5 patterns (A: async job; B: sync
file stream); it's pattern B's route with pattern A's data. `<app-export-button>` does not apply —
build a "load up to 10k as JSON" affordance (or skip the button and rely on list filters), and do
not offer a file download that doesn't exist. Flag **AUDIT-OPEN-1** to the backend: either stream
a real CSV or rename the endpoint.

## Constraints

1. Read-only: no mutation UI anywhere.
2. Fixed sort (latest first via the repository); no sort controls beyond the base whitelist
   behaviour if forwarded — verify before rendering headers.
3. No `X-Tenant-ID`; and uniquely, **no `?tenantId=` either** (stripped server-side).
4. Recording is async (`PersistAuditLogJob`, queued) — a just-completed admin action may take a
   beat to appear; don't build "assert your own action appears" e2e steps without a retry.
5. `documentation/modules/audit-log.md` agrees on routes, keys, and the no-write rule; it does not
   mention that export is JSON-capped — the code above is authoritative.
