# API Contract: RecommendationEngine Module — Implementation

## Public/User surface (`api/user/v1`) — MODIFIED (replacing the stub)

| Route | Auth | Description |
|---|---|---|
| `GET /products/{id}/related` | None (public) | Similar products, live-filtered |
| `GET /recommendations/recently-viewed` | None if a guest session id is used, or `auth:user-api` for a logged-in list | Redis-backed |
| `GET /recommendations/personalized` | `auth:user-api` required | Always returns the unavailable shape in this MVP |
| `GET /products/{id}/frequently-bought-together` | None (public) | Always returns the unavailable shape in this MVP |

## Tenant surface (`api/tenant/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `PUT /recommendations/exclusions` | `tenantPermission:recommendations.manage` | `{product_id, scope}` |
| `POST /recommendations/pins` | `tenantPermission:recommendations.manage` | `{product_id, related_product_id}` |
| `GET /recommendations/performance` | `tenantPermission:recommendations.manage` | View rail performance |

## Admin/Vendor surface — CONFIRMED UNCHANGED (empty)

No Admin or Vendor capability exists per the doc's own Guards header and
Actors table. Both route files stay empty.

## Response shape

```json
// Available
{ "products": [ { "id": 1, "name": "...", "score": 0.87 } ] }

// Unavailable (frequently-bought-together, personalized)
{ "available": false, "reason": "not_yet_implemented" }
```
