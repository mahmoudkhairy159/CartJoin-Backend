# API Contract: Loyalty Module — Implementation

## User surface (`api/user/v1`) — MODIFIED (replacing the stub)

| Route | Description |
|---|---|
| `GET /loyalty/account` | Own balance, tier, lifetime points |
| `GET /loyalty/transactions` | Own ledger history |
| `POST /cart/loyalty-points` | `{points_to_redeem}` — apply to current cart (preview only) |
| `DELETE /cart/loyalty-points` | Remove from current cart |

## Tenant surface (`api/tenant/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `GET\|PUT /loyalty/program` | `tenantPermission:loyalty.program.manage` | Earn rules, redemption ratios |
| `GET\|POST /loyalty/tiers` | `tenantPermission:loyalty.tiers.manage` | List / create |
| `GET\|PUT\|DELETE /loyalty/tiers/{tier}` | `tenantPermission:loyalty.tiers.manage` | 404 if cross-tenant (via parent program) |
| `GET /loyalty/accounts` | `tenantPermission:loyalty.accounts.view` | List tenant's accounts |
| `GET /loyalty/accounts/{user}` | `tenantPermission:loyalty.accounts.view` | 404 if cross-tenant |
| `POST /loyalty/accounts/{user}/adjust` | `tenantPermission:loyalty.accounts.adjust` | `{points, reason}` — manual credit/debit |
| `GET /loyalty/export` | `tenantPermission:loyalty.export` | xlsx |

## Admin surface (`api/admin/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `GET /loyalty/programs` | `permission:loyalty.program.manage` | Cross-tenant read-only oversight |

## Vendor surface — CONFIRMED UNCHANGED (empty)

No Vendor-facing Loyalty capability in this MVP per the doc's own Actors
table ("vendor-funded boosts Phase 2"). `vendor-api.php` remains empty.

## Response shape

`LoyaltyAccountResource` exposes `points_balance`/`lifetime_points_earned`/
`tier` (nested). `LoyaltyTransactionResource` exposes `type`/`points`/
`balance_after`/`reference`/`expires_at`/`notes`.
