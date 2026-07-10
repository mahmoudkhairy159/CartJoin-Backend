# API Contract: GiftCard Module — Implementation

## User surface (`api/user/v1`) — MODIFIED (replacing the stub)

| Route | Description |
|---|---|
| `GET /gift-cards/balance?code=GC-xxx` | Rate-limited (5 failed checks/IP/hour → 429), full code required |
| `POST /cart/gift-cards` | `{code}` — apply to current cart (preview only, no debit) |
| `DELETE /cart/gift-cards/{code}` | Remove from current cart |
| `GET /store-credit` | Own balance across all owned gift cards/credit |

## Tenant surface (`api/tenant/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `GET\|POST /gift-cards` | `tenantPermission:gift_cards.show/create` | List / issue |
| `GET /gift-cards/{code}` | `tenantPermission:gift_cards.show` | 404 if cross-tenant |
| `POST /gift-cards/store-credit` | `tenantPermission:gift_cards.grant_store_credit` | `{user_id, amount, notes}` |
| `PUT /gift-cards/{code}/cancel` | `tenantPermission:gift_cards.cancel` | — |
| `GET /gift-cards/liability-report` | `tenantPermission:gift_cards.show` | Sum of active balances |
| `GET /gift-cards/export` | `tenantPermission:gift_cards.export` | xlsx |

## Admin surface (`api/admin/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `GET /gift-cards` | `permission:gift_cards.show` | Cross-tenant read-only oversight |

## Vendor surface — CONFIRMED UNCHANGED (empty)

No Vendor-facing GiftCard capability exists per the doc's own Actors table
("tenant-funded instrument"). `vendor-api.php` remains empty.

## Internal Contract (no HTTP surface)

### `GiftCardServiceInterface` — consumed by Order (lazy, `redeem()`) and Refund (lazy, `issueStoreCredit()`), and directly by `Pricing\GiftCardStage` (`validate()`/`getBalance()`, real, hard dependency since GiftCard is the module being built now).

## Response shape

`GiftCardResource` exposes `code` (masked in list views per the doc's
"mask in UI" risk note — full code only on the single-record `show`
response to the owning Tenant Admin), `type`/`status` (enum labels),
`initial_balance`/`current_balance`, `expires_at`. `GiftCardTransactionResource`
exposes `type`/`amount`/`balance_after`/`reference`/`notes`/`created_at`.
