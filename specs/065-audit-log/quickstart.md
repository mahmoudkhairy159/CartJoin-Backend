# Quickstart: Verifying the AuditLog Implementation

## REQ-065-001 — Async recording with redaction

```bash
php artisan tinker
>>> $svc = app(\Modules\AuditLog\App\Contracts\AuditLogServiceInterface::class);
>>> $svc->record('updated', $someModel, ['password' => 'old-secret'], ['password' => 'new-secret']);
# Expect: returns immediately; a RecordAuditLogJob is queued, not executed inline.

>>> \Illuminate\Support\Facades\Queue::assertPushed(\Modules\AuditLog\App\Jobs\RecordAuditLogJob::class);

>>> // After the job runs:
>>> \Modules\AuditLog\App\Models\AuditLog::latest()->first()->old_values;
# Expect: 'password' key is redacted (e.g. '[REDACTED]'), not the real old value.
```

## REQ-065-003 — Immutability

```bash
grep -n "Route::put\|Route::post\|Route::delete" Modules/AuditLog/routes/admin-api.php Modules/AuditLog/routes/tenant-api.php
# Expect: no match — only GET routes exist.
```

## REQ-065-004 — Tenant scoping

```bash
curl /api/tenant/v1/audit-logs -H "Authorization: Bearer <tenant-1-admin-jwt>"
# Expect: only tenant 1's own rows, never tenant 2's or platform-wide (NULL) rows.
```

## REQ-065-005 — Purge job

```bash
php artisan tinker
>>> \Modules\AuditLog\App\Jobs\PurgeAuditLogsJob::dispatchSync();
# Expect: rows older than config('auditlog.retention_years') are archived then deleted; recent rows untouched.
```

## Regression check

```bash
php artisan test Modules/AuditLog/tests/Feature/
```
