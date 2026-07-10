# Quickstart: Verifying the Wallet Implementation

## REQ-061-001 — Hold, capture, release

```bash
curl -X POST /api/user/v1/cart/wallet-hold -H "Authorization: Bearer <user-jwt>" \
  -d '{"amount": 30.00}'
# Expect: 201, a new active WalletHold; account's "available" balance reduced by 30.

php artisan tinker
>>> $svc = app(\Modules\Wallet\App\Contracts\WalletServiceInterface::class);
>>> $svc->capture($holdId); // simulating order confirmation
>>> // Expect: hold status = captured; one new debit WalletLedgerEntry; balance reduced by 30.
```

## REQ-061-003 — Frozen wallet rules

```bash
php artisan tinker
>>> $svc->freeze($walletAccountId);
>>> $svc->credit($userId, $tenantId, '10.00', $refund); // Expect: succeeds
>>> $svc->hold($walletAccountId, '10.00', $cart); // Expect: rejected with a specific reason
```

## REQ-061-005 — Approval-gated adjustment

```bash
curl -X POST /api/tenant/v1/wallet/42/adjust \
  -H "Authorization: Bearer <tenant-admin-without-wallet.adjust-permission-jwt>" \
  -d '{"type": "credit", "amount": 20.00, "reason": "Goodwill"}'
# Expect: 403 (missing wallet.adjust permission).

curl -X POST /api/tenant/v1/wallet/42/adjust \
  -H "Authorization: Bearer <tenant-admin-WITH-wallet.adjust-permission-jwt>" \
  -d '{"type": "credit", "amount": 20.00, "reason": "Goodwill"}'
# Expect: 201; ledger entry attributed to the acting admin.
```

## REQ-061-006 — Reconciliation

```bash
php artisan tinker
>>> \Modules\Wallet\App\Models\WalletAccount::find($id)->update(['balance' => 999999]); // simulate drift
>>> $svc->reconcile($id);
# Expect: false (flagged), and the drift is NOT silently corrected.
```

## Regression check

```bash
php artisan test Modules/Wallet/tests/Feature/
```
