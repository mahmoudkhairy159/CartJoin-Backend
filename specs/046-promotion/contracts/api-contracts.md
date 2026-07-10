# API Contract: Promotion Module — Implementation

## Tenant surface (`api/tenant/v1/promotions`) — NEW

| Route | Guard/Permission | Description |
|---|---|---|
| `GET /promotions` | `auth:tenant-api` + `tenantPermission:promotions.show` | List own-tenant promotions, filterable |
| `POST /promotions` | `auth:tenant-api` + `tenantPermission:promotions.create` | Create a draft promotion with rules + rewards |
| `GET /promotions/{id}` | `auth:tenant-api` + `tenantPermission:promotions.show` | Show one (404 if cross-tenant) |
| `PUT /promotions/{id}` | `auth:tenant-api` + `tenantPermission:promotions.update` | Update a promotion (404 if cross-tenant) |
| `DELETE /promotions/{id}` | `auth:tenant-api` + `tenantPermission:promotions.destroy` | Delete a promotion (404 if cross-tenant) |
| `POST /promotions/{id}/activate` | `auth:tenant-api` + `tenantPermission:promotions.update` | `draft` → `active`, runs REQ-046-002's overlap validation |

## User surface (`api/user/v1/promotions`) — REMOVED

The existing `Route::apiResource('promotions', PromotionController::class)`
under `auth:user-api` is removed entirely. Per the module's own documented
actor table, User is `public` and only ever sees an applied promotion as a
discount line inside the Cart/Order response — it has no direct promotion
management surface. `Modules/Wishlist`'s and `Modules/Cart`'s User
controllers are not affected; this only removes Promotion's own incorrect
scaffold route.

## Internal contract (not HTTP) — `PromotionResolverInterface`

| Method | Consumer | Description |
|---|---|---|
| `resolve(PromotionCartContext $ctx): PromotionResolution` | `Modules\Pricing\App\Services\Stages\PromotionStage` | Replaces the stage's direct `Promotion::where('status', true)...` query (and its bug) with one interface call |

## Response shape

New Tenant CRUD responses use the standard
`{data, success, statusCode, message}` envelope via `ApiResponseTrait`, with
`PromotionResource` exposing `id`, `name`, `type`, `status`, `starts_at`,
`ends_at`, `priority`, `is_stackable`, and nested `rules`/`rewards` collections.
No existing response shape changes — the User-facing cart/checkout discount
line (produced by `Pricing`, not Promotion) is unaffected in format, only in
correctness (it now actually reflects `active` promotions).
