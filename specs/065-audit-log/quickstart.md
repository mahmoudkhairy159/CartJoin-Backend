# AuditLog Quickstart

1. Install/update dependencies so `spatie/laravel-activitylog:^4.0` is
   available, then migrate the module table.
2. Add `Auditable` to a throwaway model and configure fillable fields including
   `password`; create and update it. Confirm the queued job contains a subject,
   event, dirty properties, and tenant ID, while `password` is absent.
3. Run the job synchronously in a local harness and confirm one `audit_logs`
   row is written; invoke `failed()` with an exception and confirm it is
   reported.
4. Inspect routes: Admin and Tenant expose only index/show/export; User and
   Vendor expose no AuditLog routes.
5. Seed rows for two tenants and one platform row. Confirm Admin can see all,
   Tenant A sees only tenant A, and Tenant B cannot show Tenant A’s row.
6. Create an expired and a recent row, run `PurgeAuditLogsJob`, and confirm
   only the expired row is archived/deleted.

Tests are intentionally not run by the agent; the repository requires human
confirmation before test execution.
