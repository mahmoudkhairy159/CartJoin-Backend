# Data Model: AuditLog

## `audit_logs`

| Column | Type | Rule |
|---|---|---|
| id | bigint | primary key |
| tenant_id | bigint nullable | NULL is platform-level; Tenant reads never include NULL |
| log_name | string nullable | activity channel |
| description | text | event description |
| subject_type/id | nullable morphs | changed model |
| causer_type/id | nullable morphs | authenticated actor |
| event | string nullable | created/updated/deleted/restored/custom/open package values |
| properties | json nullable | old/new/dirty values, redacted |
| batch_uuid | uuid nullable | package batch correlation |
| created_at/updated_at | timestamps | persistence timestamps |

Indexes: `tenant_id`, `tenant_id + subject_type + subject_id`,
`tenant_id + causer_type + causer_id + created_at`, `created_at`, `log_name`.

The model extends `Spatie\Activitylog\Models\Activity`; the package’s
polymorphic relationships are `subject` and `causer`.
