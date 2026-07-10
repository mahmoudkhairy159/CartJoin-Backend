# Quickstart: Verifying the GiftCard Implementation

## REQ-059-001 — Code generation, validation, rate limiting

```bash
curl "/api/user/v1/gift-cards/balance?code=GC-BADCODE-XXXXXXXXXXXXXXXX"
# Repeat 6 times from the same IP within an hour — expect 429 on the 6th attempt.
```

## REQ-059-002 — Atomic redemption under concurrency

```bash
php artisan tinker
>>> $svc = app(\Modules\GiftCard\App\Contracts\GiftCardServiceInterface::class);
>>> $card = \Modules\GiftCard\App\Models\GiftCard::factory()->create(['current_balance' => 100]);
>>> // Simulate two concurrent redemption attempts for 80 each (only one should fully succeed)
>>> // via parallel requests or a dedicated concurrency test using DB transactions
```

## REQ-059-003 — Cart checkout preview

```bash
curl -X POST /api/user/v1/cart/gift-cards -H "Authorization: Bearer <user-jwt>" \
  -H "Content-Type: application/json" -d '{"code": "GC-TENANT1-ABCD1234EFGH5678"}'
# Expect: cart's grand_total reduced by the card's balance (or the outstanding
# total, whichever is less). No gift_card_transactions row written yet.

php artisan tinker
>>> \Modules\GiftCard\App\Models\GiftCardTransaction::where('gift_card_id', $cardId)->count();
# Expect: 0 (no permanent debit at cart-preview stage).
```

## REQ-059-004 — Store credit issuance

```bash
curl -X POST /api/tenant/v1/gift-cards/store-credit \
  -H "Authorization: Bearer <tenant-admin-jwt>" -H "Content-Type: application/json" \
  -d '{"user_id": 42, "amount": 25.00, "notes": "Goodwill credit"}'
# Expect: 201; a new store_credit GiftCard usable immediately at checkout.
```

## REQ-059-005 — Liability report

```bash
curl /api/tenant/v1/gift-cards/liability-report -H "Authorization: Bearer <tenant-admin-jwt>"
# Expect: total matches SUM(gift_cards.current_balance) WHERE status = 'active' for this tenant.
```

## Regression check

```bash
php artisan test Modules/GiftCard/tests/Feature/
php artisan test Modules/Pricing/tests/Feature/
```
