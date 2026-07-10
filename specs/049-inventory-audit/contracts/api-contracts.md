# API Contract Deltas: Inventory Module — Compliance Audit

## Vendor surface (`api/vendor/v1/inventory/balances`)

| Route | Before | After |
|---|---|---|
| `GET /inventory/balances` | Scoped by `vendorId` only — spans every tenant the vendor sells on | Additionally scoped by the resolved active `tenantId` |

## Vendor surface (`api/vendor/v1/inventory/adjustments`) — internal cleanup only

No route or response-shape change. `store()`'s tenant-resolution
implementation is simplified from a two-path fallback to a single call, once
`047-shipping-audit` ships. No client-visible behavior change.

## Response shape

No response field changes on any surface.
