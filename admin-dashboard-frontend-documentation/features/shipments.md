# Shipments — Commerce oversight

> **Status: NOT BUILDABLE — backend blocker.** Verified against source 2026-09-04. The two admin
> routes exist and the resource is sound, but the permission middleware alias they depend on is
> never registered, so **every request to this surface fails** — see Constraint 1. Nothing on the
> frontend can work around a missing middleware alias. Fix `SHIP-OPEN-1` before Phase 11 UI work.

## Scope

Platform-admin **read-only cross-tenant oversight** of shipments: a list and a detail view, both
`GET`. No create, no update, no tracking-event append, no export — every shipment write lives on
the tenant and vendor surfaces. Planned as one of the Commerce-oversight screens
(`frontend-implementation-plan.md` §3.4, Phase 11 — Layer 8 `Shipping`), listed in §10 as
"Shipments — 2 — index, show".

Source: `Modules/Shipping/routes/admin-api.php`,
`Modules/Shipping/App/Http/Controllers/Admin/ShipmentController.php`,
`Modules/Shipping/App/resources/Admin/Shipment/ShipmentResource.php`,
`Modules/Shipping/App/Filters/ShipmentFilter.php`, `Modules/Shipping/config/acl.php`,
`Modules/Shipping/App/Enums/ShipmentStatus.php`.

## Endpoints

Base: `/api/admin/v1` · Guard: `auth:admin-api` (route group, `admin-api.php:14`) · permission in
the **controller constructor** (`ShipmentController.php:23`).

| Operation    | Method | Path                  | Permission        | Frontend method |
| ------------ | ------ | --------------------- | ----------------- | --------------- |
| List shipments | `GET` | `/shipments`         | `shipments.show`  | `list(query)`   |
| Show shipment  | `GET` | `/shipments/{id}`    | `shipments.show`  | `show(id)`      |

- ACL carries exactly one key: `shipments.show` (`config/acl.php`). No export, no dropdown.
- `per_page` is honoured via `BaseController::handleIndex` — **default 10**, not 15
  (`BaseController.php:176`). Sorting: `sortBy`/`sortDirection` accepted, whitelist
  `id, created_at, updated_at` only.
- Unknown id → **404** (BaseController's `handleNotFoundException` maps the
  `basemodule::app.not-found` exception correctly — this surface does **not** share the Orders
  500 quirk).

## Response shape

`ShipmentResource` (`resources/Admin/Shipment/ShipmentResource.php`):

```jsonc
{
  "id": 301, "tenant_id": 4, "order_id": 9001, "vendor_id": 7,
  "status": 5,                        // ShipmentStatus — INT-backed
  "status_label": "In Transit",       // localized via Accept-Language
  "carrier": "Aramex", "tracking_number": "…", "tracking_url": "https://…",
  "shipping_method_id": 2,
  "shipped_at": "…", "delivered_at": null,
  // whenLoaded relations:
  "tenant":         { "id": 4, "name": "…" },
  "shipping_method": { "id": 2, "name": "…", "type": 1, "type_label": "Flat Rate" },
  "vendor":         { "id": 7, "name": "…" },          // nullable
  "events": [ /* ShipmentEventResource[]: id, shipment_id, tenant_id, status, status_label,
                  description, location, occurred_at, created_at */ ],
  "created_at": "…", "updated_at": "…"
}
```

- **Index eager-loads `['tenant','shippingMethod','vendor','events']`; show does NOT override the
  base default `['tenant']`** (`BaseController.php:124-127`) — the detail payload is *thinner*
  than the list row: no `shipping_method`, no `vendor`, no `events`. Do not build the detail
  timeline from `show`; hydrate it from the list row or flag `SHIP-OPEN-2`.
- **No money fields anywhere** on this surface — nothing to format as currency.
- `ShipmentStatus` (int): 1 pending, 2 picked, 3 packed, 4 dispatched, 5 in_transit, 6 delivered,
  7 returned. `ShippingMethodType` (int): 1 flat_rate, 2 weight_based, 3 free, 4 pickup.

## Filters

Controller whitelist = the BaseController default (`$request->only(['search','status','tenantId',
…'])`) → `ShipmentFilter` implements `search` (carrier/tracking LIKE), `status`, `tenantId`,
`orderId`, `vendorId`, `dateRange` — but **only `search`, `status`, `tenantId` survive the
whitelist on admin**. `orderId`/`vendorId`/`dateRange` exist in the filter class yet are
unreachable here; unknown whitelist keys (`blocked`, `verified`, …) match no filter method and are
silently ignored. Render exactly three filter controls; an order-detail→shipments related tab via
`?orderId=` is **not possible on this surface** until the backend whitelists it.

## Constraints

1. **BLOCKER — the `adminPermission` middleware alias does not exist.** The constructor calls
   `$this->middleware('adminPermission:shipments.show')` (`ShipmentController.php:23`), but
   `bootstrap/app.php:57` registers only `permission` → `CheckPermission`; no `adminPermission`
   alias exists anywhere. Resolving these routes throws and both endpoints **500 for every
   caller**, authenticated or not. Backend fix: use the standard `permission:` alias. (**SHIP-OPEN-1**)
2. **Show is thinner than index** (see shape above) — inverted from the usual contract. Treat as
   a backend gap (**SHIP-OPEN-2**); until fixed, the detail screen should take its
   method/vendor/events data from the list row it navigated from, with `show` used only for the
   scalar fields.
3. **The `events` timeline arrives pre-ordered by the relation default** — sort client-side by
   `occurred_at` before rendering, as with the order status timeline (`orders.md`).
4. Read-only, `X-Tenant-ID` never sent, `?tenantId=` narrows, and the owning-tenant column is
   satisfied properly here — `tenant` **is** eager-loaded and serialized with `{id, name}`
   (unlike Orders, which needs the client-side dropdown workaround).

## Error Handling

| Status | Where | Rendering |
| ------ | ----- | --------- |
| 500 | **every request** until SHIP-OPEN-1 is fixed | Blocked-feature notice, not a retry loop |
| 404 | unknown id on show (after the fix) | Not-found state |
| 403 | missing `shipments.show` | Toast + `/forbidden`; never log out |

## Known Limitations and Open Questions

- **SHIP-OPEN-1** — unregistered `adminPermission` alias (Constraint 1). *Blocks the feature.*
- **SHIP-OPEN-2** — `showWith()` not overridden: detail omits `shipping_method`, `vendor`,
  `events` that `index` already loads.
- **`orderId`/`vendorId`/`dateRange` filters are dead on admin** (whitelist) — order→shipments
  drill-down needs a one-word backend whitelist addition.
- `documentation/modules/shipping.md:138-139` documents only the index route and lists ACL keys
  (`shipping.shipments.show`, `shipping.export`) that do not exist; the code above is
  authoritative.
