# API Contract Deltas: Cart Module — Compliance Audit

## User surface (`api/user/v1/cart`)

| Route name | Before | After |
|---|---|---|
| `POST /cart/items`, `POST /cart/coupon`, `DELETE /cart/coupon`, `POST /cart/shipping-estimate` | Missing/unresolvable `X-Tenant-Id` → uncaught `TypeError`, raw framework 500 | Missing/unresolvable `X-Tenant-Id` → clean 422 via `ApiResponseTrait`, matching `index()`/`update()`/`destroy()`'s existing behavior |
| `POST /cart/items` | `variant_id` accepted for any variant that exists (no tenant check); no distinct-line cap enforced | Rejected with 404 if the variant's product belongs to a different tenant than the resolved `X-Tenant-Id`; rejected with 422 if the cart already holds `cart.max_items` distinct lines |
| `GET /cart` | A cross-tenant or oversold line had no dedicated issue signal | `issues[]` gains two new possible codes: a cross-tenant class code and `insufficient-stock` |
| (internal) `CartService::validate()` | Only checked `is_active` flags | Also checks tenant match and stock sufficiency; remains report-only (never mutates quantity) |

## Response shape

No response field changes — `issues` (an array on the cart item resource)
already exists; this audit only adds new possible string values to that
array, and does not change its type or add a new top-level field.
