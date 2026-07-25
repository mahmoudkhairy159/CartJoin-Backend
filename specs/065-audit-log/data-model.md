# Data Model: AuditLog Module Implementation

No new migrations. `audit_logs` (already migrated) is sufficient.

## Entities (existing schema, enum cast added)

### AuditLog (`audit_logs` table)

| Field | Type | Notes |
|---|---|---|
| `event` | enum → **new `AuditLogEvent` backed enum cast** | created/updated/deleted/restored/custom |
| `old_values`/`new_values` | json | Redacted (denylisted field names stripped) before storage |

Append-only by convention (`created_at` uses `useCurrent()`, no
`updated_at` column at all per the migration).

## New Backed Enum

- **`AuditLogEvent`** — all 5 values, with the standard helper set.

## New Contract (no schema)

### `AuditLogServiceInterface`

```php
record(string $event, Model $model, array $oldValues = [], array $newValues = [], $actor = null): void
```

Dispatches `RecordAuditLogJob` (queued), which performs the actual write —
resolving `tenant_id` from the model (if it has one) or `NULL`, capturing
actor/request context, applying the redaction denylist, and inserting one
`AuditLog` row.

## New Trait (no schema)

### `Auditable`

Matches the doc's own documented shape exactly — hooks `created`/`updated`/
`deleted`/`restored` and calls `record()`. Not applied to any model in this
spec (see spec.md's Out of Scope).

## Scheduled Job

### `PurgeAuditLogsJob`

Monthly. Archives rows older than `config('auditlog.retention_years', 2)`
to the app's default filesystem disk (per research.md R4), then deletes
them.
