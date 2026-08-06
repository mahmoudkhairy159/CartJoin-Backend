# Reports data model

No migration is added. The existing `commerce_report_snapshots` table is the
projection store.

| Field | Rule |
|---|---|
| `tenant_id` | nullable only for admin/platform snapshots |
| `report_type` | registered string key |
| `period_granularity` | `daily`, `weekly`, or `monthly` |
| `period_start`, `period_end` | exact inclusive reporting window |
| `data` | JSON payload owned by the generator |
| `generated_at` | snapshot generation timestamp |

Logical uniqueness is `(tenant_id, report_type, period_granularity,
period_start, period_end)`. Existing indexes support tenant/type/period reads;
the repository must enforce logical replacement because the current table has
no unique constraint.

Payloads are versionless stable arrays for this feature. Money is serialized as
decimal strings; counts are integers. Every payload includes `report_type`,
`period_start`, `period_end`, and `available: true`.
