# Quickstart: Verifying the SupportTicket Audit Fixes

## REQ-062-001 — Tenant resolution on submission

```bash
curl -X POST /api/user/v1/support-tickets \
  -H "Authorization: Bearer <user-jwt>" -H "X-Tenant-Id: 1" \
  -d '{"subject": "Order issue", "description": "..."}'
# Expect: 201.

curl /api/tenant/v1/support-tickets -H "Authorization: Bearer <tenant-1-admin-jwt>"
# Expect: the ticket just submitted now appears — previously it would never
# have appeared (tenant_id was always NULL).
```

## REQ-062-002 — Threaded messaging with visibility enforcement

```bash
curl -X POST /api/tenant/v1/support-tickets/{id}/messages \
  -H "Authorization: Bearer <tenant-admin-jwt>" \
  -d '{"body": "Investigating internally", "visibility": 2}'
# Expect: 201 — internal message created.

curl /api/user/v1/support-tickets/{id}/messages -H "Authorization: Bearer <user-jwt>"
# Expect: the internal message from above is NOT present in this response.

curl -X POST /api/user/v1/support-tickets/{id}/messages \
  -H "Authorization: Bearer <user-jwt>" -d '{"body": "Any update?"}'
# Expect: 201, always visibility = public regardless of any input.
```

## Regression check

```bash
php artisan test Modules/SupportTicket/tests/Feature/
```
