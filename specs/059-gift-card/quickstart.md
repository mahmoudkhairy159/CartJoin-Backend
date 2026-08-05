# Validation Quickstart: Secure Tenant Gift Cards

This is a human-run validation guide, not an instruction for the planning agent to execute tests.

## Preconditions

- Feature `059` implementation tasks are complete.
- GiftCard test suite is registered in `phpunit.xml`.
- Product, Cart, Order, Payment, Refund, Currency, User, Tenant, Notification, and Wallet contracts required by the scenarios are available.
- Test environment uses isolated tenants and known currencies; no production codes/data are used.

## Static review

1. Confirm every new PHP file declares strict types.
2. Confirm controllers inject only service interfaces and use `ApiResponseTrait`/Resources.
3. Confirm repositories are the only application layer applying manual tenant filters.
4. Confirm admin/tenant routes have guard plus one ACL middleware and vendor routes remain empty.
5. Confirm no request accepts `tenant_id`, no route/query contains a raw code, and filters cannot search digest/code fragments.
6. Confirm money parameters/columns use bcmath strings and `DECIMAL(10,2)`.
7. Confirm transaction rows cannot be updated/deleted through public contracts.

## Human-run test commands

Run only after explicit repository-owner approval:

```bash
php artisan test Modules/GiftCard/tests
php artisan test --filter=GiftCardTenantIsolationTest
php artisan test --filter=GiftCardReservationConcurrencyTest
php artisan test --filter=GiftCardIdempotencyTest
./vendor/bin/pint --test
```

## End-to-end scenarios

### A. Purchase and activation

Create a gift-card product order, confirm Payment, replay the paid event, and verify one active card, one opening credit, one delivery job, masked responses, and no raw code in captured logs/events.

### B. Tenant isolation and enumeration

Use tenant A's public ID/code under tenant B. Resource access must be 404; code proof must be generically unusable. Repeat failures until throttled without revealing status/existence.

### C. Reservation concurrency

Race two placements whose total exceeds available value. Verify active/consumed reservations and ledger never exceed card balance; retry each idempotency key and verify no duplicates.

### D. Mixed and fully covered payment

Apply two cards after discounts/tax/shipping. Verify the external-payment remainder. When remainder is zero, verify Payment records `system_credit` and does not call a gateway.

### E. Release/expiry races

Race reservation consume with release/expiry. Exactly one terminal reservation outcome wins; no value is lost or duplicated.

### F. Refund restoration and Wallet boundary

Refund a mixed-tender order twice. Restore only the original card-funded amount, once. Route generic refund credit to Wallet and verify no `store_credit` GiftCard is created.

### G. Liability/reconciliation

Verify issued/available/reserved/redeemed/restored/expired/cancelled totals by currency. Intentionally create a test-only mismatch and confirm reconciliation reports it without secrets.

## Expected completion evidence

- All approved tests pass.
- Ledger/cache/reservation differences are zero for normal fixtures.
- Negative auth/isolation scenarios pass.
- Code redaction review passes.
- Documentation, Postman collections, schedules, queue names, and operational recovery notes match the implementation.
