# API Contract Deltas: Wishlist Module — Compliance Audit

## User surface (`api/user/v1/wishlist`)

| Route name | Before | After |
|---|---|---|
| `POST /wishlist/items`, `DELETE /wishlist/items/{variantId}`, `POST /wishlist/items/{variantId}/move-to-cart` | Missing/unresolvable `X-Tenant-Id` → uncaught `TypeError`, raw framework 500 | Missing/unresolvable `X-Tenant-Id` → clean 422 via `ApiResponseTrait`, matching `GET /wishlist`'s existing behavior |
| `POST /wishlist/items` | `variant_id` validated only for global existence (`exists:product_variants,id`) | Additionally rejected with 404 if the variant's product belongs to a different tenant than the resolved `X-Tenant-Id` |
| `POST /wishlist/items/{variantId}/move-to-cart` | `isAvailable()` checks only `is_active` flags | `isAvailable()` also requires the variant's product tenant to match the wishlist's tenant — a legacy cross-tenant item is blocked here too |
| `GET /wishlist` | Cross-tenant legacy item (if any existed) had undefined availability behavior | Explicitly shown in the response, `is_available` false — same badge convention as an inactive/out-of-stock item |

## Response shape

No response field changes — `is_available` (or equivalent computed flag exposed
by `WishlistItemResource`) already exists for the out-of-stock case; this audit
only changes what conditions can make it `false`. No new field is added.
