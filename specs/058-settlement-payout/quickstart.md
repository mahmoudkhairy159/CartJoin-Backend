# Quickstart: Verifying the SettlementPayout Implementation

## REQ-058-001 — Settlement generation reproducibility

```bash
curl -X POST /api/tenant/v1/settlements/generate \
  -H "Authorization: Bearer <tenant-admin-jwt>" -H "Content-Type: application/json" \
  -d '{"vendor_id": 7, "period_start": "2026-06-01", "period_end": "2026-06-30"}'
# Expect: 201; the returned settlement's net_amount equals the sum of its own lines[].amount.
```

## REQ-058-002 — Approval gated on verified payout account

```bash
curl -X POST /api/tenant/v1/settlements/{id}/approve -H "Authorization: Bearer <tenant-admin-jwt>"
# For a vendor with NO verified VendorPayoutAccount: expect a specific rejection reason, no Payout created.
# For a vendor WITH one: expect 200/201 and exactly one new Payout row.
```

## REQ-058-003 — Idempotent payout event processing

```bash
php artisan tinker
>>> $svc = app(\Modules\SettlementPayout\App\Contracts\SettlementPayoutServiceInterface::class);
>>> $svc->recordPayoutEvent($payoutId, 'paid', [], 'manual:ref-123');
>>> $svc->recordPayoutEvent($payoutId, 'paid', [], 'manual:ref-123'); // duplicate
# Expect: exactly one payout_events row for this idempotency_key; Payout transitions to paid exactly once.
```

## REQ-058-004 — Late adjustment carries forward

```bash
# Simulate a refund landing after period close (via Commission's reverse(), once real)
# Expect: the closed settlement's stored totals are unchanged; a negative
# SettlementLine appears in the NEXT generated settlement for that vendor.
```

## REQ-058-006 — Vendor scoping

```bash
curl /api/vendor/v1/settlements/{another-vendors-settlement-id} -H "Authorization: Bearer <vendor-admin-jwt>" -H "X-Tenant-Id: 1"
# Expect: 404, not 403.
```

## Regression check

```bash
php artisan test Modules/SettlementPayout/tests/Feature/
```
