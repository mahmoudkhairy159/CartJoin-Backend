# Quickstart: Verifying the ImportExport Implementation

## REQ-067-001 — Dry-run preview writes nothing

```bash
curl -X POST /api/tenant/v1/import-export/product/preview \
  -H "Authorization: Bearer <tenant-admin-jwt>" -F "file=@products.csv"
# Expect: row-level errors for bad rows; DB::table('products')->count() unchanged before/after.
```

## REQ-067-002 — Chunked queued execution

```bash
curl -X POST /api/vendor/v1/import-export/product/import \
  -H "Authorization: Bearer <vendor-admin-jwt>" -H "X-Tenant-Id: 1" -F "file=@large_products.csv"
# Expect: 202, {"job_id": "..."} — returns immediately.

curl /api/vendor/v1/import-export/imports/{jobId} -H "Authorization: Bearer <vendor-admin-jwt>"
# Expect: processed_rows increasing across successive polls.
```

## REQ-067-003 — Force-scoping

```bash
# File contains a row with tenant_id=999 / vendor_id=999 in some column
curl -X POST /api/vendor/v1/import-export/product/import \
  -H "Authorization: Bearer <vendor-7-jwt>" -H "X-Tenant-Id: 1" -F "file=@malicious.csv"
# Expect: every created product's actual tenant_id/vendor_id is 1/7 (the
# authenticated actor's own scope), never 999, regardless of file contents.
```

## REQ-067-005 — Formula injection escaping

```bash
curl -X POST /api/tenant/v1/import-export/product/export -H "Authorization: Bearer <tenant-admin-jwt>"
# Download the resulting file; confirm a field value starting with "=" is
# escaped (e.g. prefixed with a single quote) and does not execute as a formula.
```

## Regression check

```bash
php artisan test Modules/ImportExport/tests/Feature/
```
