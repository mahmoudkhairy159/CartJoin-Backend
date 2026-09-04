# Inventory Balances — Commerce oversight

Read-only, cross-tenant view of per-variant stock balances — one endpoint, one permission key.
Verified against source 2026-09-04.

## Backend contract (verified against source)

`Modules/Inventory/routes/admin-api.php` — a single route (`admin-api.php:8-10`), the only admin
route in the module. **The route group carries no middleware at all**; `auth:admin-api` +
`permission:inventory.balances.show` are applied in the controller constructor
(`InventoryBalanceController.php:20-21`):

| Verb | Path | Controller method |
|---|---|---|
| GET | `/api/admin/v1/inventory/balances` | `Admin\InventoryBalanceController::index` |

There is **no show, no create/update, no movements endpoint, no export** on the admin surface —
stock adjustments and locations are tenant/vendor-surface concerns. ACL: exactly one key,
`inventory.balances.show`.

### Index behaviour

- **Hand-rolled, not BaseController**: whitelist `$request->only(['tenantId','variantId',
  'locationId','lowStock'])` → `InventoryBalance::filter($filters)` → `->paginate(...)`
  (`InventoryBalanceController.php:24-32`).
- **Pagination param is `perPage` (camelCase), default 15** — this surface does **not** read
  `per_page`. `query-params.util.ts` must emit `perPage` here or the page size silently stays 15.
- Filters (`InventoryBalanceFilter`, camelCase): `tenantId`, `variantId`, `locationId`,
  `lowStock` (boolean — `whereRaw('(on_hand - reserved) <= low_stock_threshold')`).
  `vendorId`/`dateRange` exist in the filter class but are **not whitelisted → silently ignored**.
- No eager loads. No sorting support (fixed order).
- No show → no 404 semantics to model; unknown filter values simply return empty/200.

### Response shape

`InventoryBalanceResource`: `id`, `tenant_id`, `variant_id`, `location_id`, `on_hand` (int),
`reserved` (int), `available` (**derived** — `on_hand − reserved`), `low_stock_threshold`,
`is_low_stock` (computed bool), `created_at`, `updated_at`. No money fields, no labels.

**⚠ The collection does NOT use the standard pagination block.** `InventoryBalanceCollection`
emits `pagination: { total, count, per_page, current_page, total_pages }` — **no `last_page`, no
`from`, no `to`**, plus a `count` key nothing else returns. The shared `Paginated<T>` type needs a
tolerant variant here (make `last_page`/`from`/`to` optional; derive `last_page` from `total_pages`
client-side). This is the third pagination shape in the platform (see also
`settlements.md`'s `meta{}` envelope).

## Feature shape

```
src/app/features/inventory/
  inventory.permissions.ts          # inventory.balances.show only
  inventory.routes.ts               # '' only — no ':id' route exists
  models/inventory-balance.model.ts
  services/inventory-api.service.ts # list() only
  pages/inventory-balance-list/…    # doubles as RELATED_LIST embed (tenantId)
```

- List doubles as the embedded related-list: tenant detail → `tenantId`. `variantId` /
  `locationId` are scope-only keys (no pickers exist for them on this surface).
- The `lowStock` toggle is the screen's reason to exist: render it as a filter toggle that pins
  `lowStock=true`, highlighting rows where `is_low_stock` is set.
- Ints, not money: format quantities with the integer formatter; never the currency pipe.

## Constraints

1. Read-only: no mutation UI anywhere; there are no admin write endpoints.
2. Fixed sort; no sort controls. `perPage` (camelCase) only — no `per_page`.
3. No `X-Tenant-ID` anywhere; `?tenantId=` is the narrowing filter.
4. No show route: no detail screen, no 404 handling, no deep links.
5. Non-standard pagination block (above) — extend `Paginated<T>`, don't bend the data.
6. `documentation/modules/inventory.md:94-95` says `GET /api/admin/inventory/balances` — missing
   the `/v1` prefix; the real path is `/api/admin/v1/inventory/balances`. Its ACL section also
   lists keys (`inventory.export`, `inventory.locations.manage`) that exist only on
   `tenant_acl.php` or not at all; `config/acl.php` carries the single key above.
