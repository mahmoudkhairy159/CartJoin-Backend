# API Contract Deltas: Pricing Module — Compliance Audit

## Vendor surface (`api/vendor/v1/...` product-price endpoints)

| Route name | Before | After |
|---|---|---|
| Vendor product-price list/quote endpoints | Tenant resolved via broken `resolvedTenantId()` — silently wrong/null tenant | Requires a valid `X-Tenant-ID` resolving to an `approved` `tenant_vendors` row; missing/invalid/non-approved → 404 |
| `GET .../product-prices?active=1` | `active` filter silently ignored | `active` filter correctly narrows results |

## Tenant surface (`api/tenant/v1/...` product-price endpoints)

| Route name | Before | After |
|---|---|---|
| `GET .../product-prices?active=1` | `active` filter silently ignored | `active` filter correctly narrows results |

## Internal cross-module contracts (not HTTP-facing)

| Interface | Before | After |
|---|---|---|
| Coupon/Promotion/PriceList access from Pricing Stages | Direct Eloquent model queries | Via `CouponPriceResolverInterface`/`PromotionPriceResolverInterface`/`PriceListResolverInterface` |

## Response shape

No response field changes — the layering refactor (REQ-036-002) preserves identical computed price quotes for identical inputs.
