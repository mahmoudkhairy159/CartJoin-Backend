# API Contract: Wallet Module — Implementation

## User surface (`api/user/v1`) — MODIFIED (replacing the stub)

| Route | Description |
|---|---|
| `GET /wallet` | Balance + recent ledger entries |
| `GET /wallet/ledger` | Paginated full history |
| `POST /cart/wallet-hold` | `{amount}` — place a checkout hold (split-payment aware) |
| `DELETE /cart/wallet-hold/{hold}` | Release a hold before checkout completes |

## Tenant surface (`api/tenant/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `POST /wallet/{userId}/adjust` | `tenantPermission:wallet.adjust` | `{type, amount, reason}` — elevated permission only |
| `POST /wallet/{userId}/freeze` | `tenantPermission:wallet.freeze` | — |
| `POST /wallet/{userId}/close` | `tenantPermission:wallet.freeze` | — |
| `GET /wallet/{userId}` | `tenantPermission:wallet.adjust` | 404 if cross-tenant |

## Admin surface (`api/admin/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `GET /wallet/reconciliation` | `permission:wallet.reconcile` | Cross-tenant drift report |

## Vendor surface — CONFIRMED UNCHANGED (empty)

No Vendor-facing Wallet capability exists per the doc's own Actors table
("tenant instrument; settlement covers vendor share"). `vendor-api.php`
remains empty.

## Internal Contract (no HTTP surface)

### `WalletServiceInterface` — `capture()` consumed by Order (lazy), `credit()` consumed by Refund (lazy), both once implemented.

## Response shape

`WalletAccountResource` exposes `balance`/`status`/`currency`.
`WalletLedgerEntryResource` exposes `type`/`amount`/`balance_after`/
`source`/`description`/`created_at`. `WalletHoldResource` exposes
`amount`/`status`/`reference`/`expires_at`.
