# API Contract: Review Module — Implementation

## Public surface (`api/user/v1`) — no auth

| Route | Description |
|---|---|
| `GET /products/{slug}/reviews` | Approved only, paginated |
| `GET /products/{slug}/reviews/summary` | Avg, distribution |
| `GET /products/{slug}/questions` | Published questions + answers |

## User surface (`api/user/v1`) — auth required

| Route | Description |
|---|---|
| `POST /products/{productId}/reviews` | `{rating, title?, body?}` — `is_verified_purchase` always `false` in this pass |
| `PUT\|DELETE /products/{productId}/reviews/{review}` | Own review only |
| `POST /reviews/{review}/helpful` | `{vote}` |
| `POST /reviews/{review}/images` | Max 5 per review |
| `POST /products/{productId}/questions` | `{question}` |

## Tenant surface (`api/tenant/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `GET /reviews` | `tenantPermission:reviews.show` | List |
| `PUT /reviews/{review}/approve` | `tenantPermission:reviews.approve` | — |
| `PUT /reviews/{review}/reject` | `tenantPermission:reviews.reject` | `{reason}` |
| `POST /reviews/{review}/respond` | `tenantPermission:reviews.respond` | `{body}` |
| `GET /reviews/export` | `tenantPermission:reviews.export` | xlsx |
| `GET\|PUT /review-settings` | `tenantPermission:review_settings.manage` | `review_auto_approve` |
| `GET\|POST /questions` | `tenantPermission:reviews.show` | — |
| `PUT /questions/{question}/publish` | `tenantPermission:reviews.approve` | — |
| `POST /questions/{question}/answer` | `tenantPermission:reviews.respond` | — |

## Vendor surface (`api/vendor/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `POST /reviews/{review}/respond` | `vendorPermission:reviews.respond` | Own product only, one reply per review |
| `POST /questions/{question}/answer` | `vendorPermission:reviews.respond` | Own product only |

## Admin surface (`api/admin/v1`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `GET /reviews` | `permission:reviews.show` | Cross-tenant abuse pattern oversight |
| `DELETE /reviews/{review}` | `permission:reviews.reject` | Platform-level takedown |

## Response shape

`ReviewResource` exposes `rating`/`title`/`body`/`status`/
`is_verified_purchase` (always `false` currently)/`helpful_count`/
`images[]`/`response` (nested, if any). `ProductRatingSummaryResource`
exposes `avg_rating`/`review_count`/distribution counts.
