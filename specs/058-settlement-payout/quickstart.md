# Quickstart: Verify SettlementPayout Manual MVP

These scenarios are for the later human implementation pass. Replace placeholders with seeded IDs/tokens. Do not send `tenant_id` in bodies.

## 1. Configure a relationship

```bash
curl -X PUT /api/tenant/v1/settlement-settings/7 \
  -H "Authorization: Bearer <tenant-token>" -H "Content-Type: application/json" \
  -d '{"currency_id":1,"cadence":"weekly","timezone":"Africa/Cairo","closing_day":7,"payout_delay_days":2,"minimum_payout_amount":"100.00","is_enabled":true}'
```

Expect 200, resolved tenant scope, and no tenant field accepted from input.

## 2. Generate and reproduce

```bash
curl -X POST /api/tenant/v1/settlements/generate \
  -H "Authorization: Bearer <tenant-token>" -H "Content-Type: application/json" \
  -d '{"vendor_id":7,"currency_id":1,"period_start":"2026-08-01T00:00:00Z","period_end":"2026-08-08T00:00:00Z"}'
```

Expect 201 (or existing-result 200 on repeat), one period row, unique source keys, `closed`, and `net_amount == bcmath SUM(lines.amount)`. Concurrent repeats must return the same settlement.

## 3. Approval eligibility and idempotency

```bash
curl -X POST /api/tenant/v1/settlements/<id>/approve \
  -H "Authorization: Bearer <tenant-token>" -H "Idempotency-Key: approve-settlement-<id>" \
  -H "Content-Type: application/json" \
  -d '{"payout_account_id":42,"note":"Reviewed against weekly statement"}'
```

Expect 422 and no writes for an unverified/wrong-scope account. With a verified same-scope account, expect one `approved` settlement and one `pending` payout; a repeat/concurrent call returns that payout.

## 4. Manual transfer

```bash
curl -X POST /api/tenant/v1/payouts/<id>/process \
  -H "Authorization: Bearer <tenant-token>" -H "Idempotency-Key: process-payout-<id>"

curl -X POST /api/tenant/v1/payouts/<id>/record-paid \
  -H "Authorization: Bearer <tenant-token>" -H "Idempotency-Key: paid-payout-<id>" \
  -H "Content-Type: application/json" \
  -d '{"provider":"bank_transfer","transfer_reference":"BANK-2026-00091","transferred_at":"2026-08-10T11:00:00Z","note":"Treasury batch 44"}'
```

Expect payout and settlement paid atomically, a masked destination, and one event per key. Repeating the completion is a no-op; reusing the reference for another payout is rejected.

## 5. Late correction and carry-forward

Create a post-close Commission adjustment for the same tenant/vendor/currency, then generate the next period. Expect the old settlement and hash unchanged and one negative adjustment line in the new period. For a negative or below-minimum statement, expect no payout and one carry-forward line in the following period.

## 6. Isolation and permissions

```bash
curl /api/vendor/v1/settlements/<tenant-b-id> \
  -H "Authorization: Bearer <vendor-token>" -H "X-Tenant-ID: <tenant-a-id>"
```

Expect 404. Also verify 401 without auth, 403 without each ACL key, and Vendor mutation routes do not exist.

## 7. Human verification commands

Run only with repository-owner approval:

```bash
php artisan test Modules/SettlementPayout/tests
./vendor/bin/pint --test Modules/SettlementPayout
php artisan route:list --path=settlements
php artisan route:list --path=payouts
```

Also verify migration up/down in the approved test environment and regenerate/verify Postman collections after routes exist.
