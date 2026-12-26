# Quickstart: Verifying the Inventory Audit Fixes

## REQ-049-001 — Vendor balance listing is tenant-scoped

```bash
# Vendor has products with balances in both Tenant A and Tenant B
curl /api/vendor/v1/inventory/balances \
  -H "Authorization: Bearer <vendor-admin-jwt>" -H "X-Tenant-Id: <tenant-A-id>"
# Expect: only Tenant A's balance rows for this vendor's products —
# NOT Tenant B's rows too.
```

## REQ-049-002 — Dead fallback removed (verify only after 047 ships)

```bash
grep -n "Auth::guard('vendor-api')->user()->tenant_id" \
  Modules/Inventory/App/Http/Controllers/Vendor/InventoryAdjustmentController.php
# Expect: no match (the fallback expression is gone), AFTER 047-shipping-audit's
# trait fix has been merged. Do not remove this before then.
```

## REQ-049-003 — Strict types

```bash
grep -L "declare(strict_types=1);" Modules/Inventory/App/Providers/*.php
# Expect: empty output
```

## Reservation engine regression check

```bash
php artisan test Modules/Inventory/Tests/Feature/ReservationEngineTest.php
# Concurrent-reservation race, confirm decrements both on_hand and reserved,
# release floors at zero, adjustment idempotency — all must pass.
```

## Recounts and reservations

Run `php vendor/bin/phpunit Modules/Inventory/Tests/Feature/ReservationEngineTest.php` against the isolated test database. A rejected hold, confirmation, recount item, movement or status write must roll back the balance and ledger together. Retrying the same operation must apply the quantity once. A two-line recount reads each balance under lock once and reports only the downward threshold crossing.
