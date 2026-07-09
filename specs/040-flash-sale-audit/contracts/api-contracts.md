# API Contract Deltas: FlashSale Module — Compliance Audit

## Admin / Tenant surfaces (`api/{admin,tenant}/v1/flash-sale/flash-sales`)

| Route name | Before | After |
|---|---|---|
| `POST /flash-sale/flash-sales/{id}/activate`, `/end`, `/cancel` | No transaction/lock — race-prone under concurrent scheduled jobs | Wrapped in `DB::transaction()`/`lockForUpdate()` — same response shape, race-safe |
| `POST /flash-sale/flash-sale-products` (Tenant) | `product_variant_id` validated globally | Must belong to a product in the requesting tenant's catalog — 422 otherwise |

## User surface (`api/user/v1/flash-sale/...`)

No route changes. Price resolution behavior at checkout gains re-verification (REQ-040-002), which is an internal `Pricing`/`Order` integration concern, not a FlashSale-surface API change — no request/response shape change to any FlashSale endpoint.

## New internal contract (no HTTP surface)

| Component | Purpose |
|---|---|
| `OrderConfirmed` event listener (`Modules/FlashSale/App/Listeners/IncrementFlashSaleSoldCount`) | Consumes the platform's order-confirmation event; not an HTTP endpoint |

## Response shape

No response field changes on any surface.
