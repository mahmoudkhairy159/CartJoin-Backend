# API Contract Deltas: Area Module — Compliance Audit

No request/response shape changes and no route/name/middleware changes to any existing Tenant/Vendor/User endpoint. This documents the one real API-facing delta: the admin countries export endpoint becomes usable.

## Admin surface (`api/admin/v1/...`)

| Route name | Before | After |
|---|---|---|
| `admin-api.area.countries.export` | `permission:countries.export` middleware present, but the key doesn't exist in `config('acl')` → **every admin request 403s regardless of grant** | Same middleware, key now registered in `config/acl.php` → admins granted `countries.export` get 200 with the export file, others get 403 |

## Tenant / Vendor surfaces

No route changes. `config/tenant_acl.php` and `config/vendor_acl.php` are added as structural files with no new middleware wired to any route in this audit — existing Tenant/Vendor read endpoints (`index`, `show`, `getByCountryId`, `getByStateId`) behave identically before and after.

## Migration

Not an API contract, but noted here since it affects deployability: `php artisan migrate:rollback` on the Cities migration goes from throwing an error to completing cleanly. No API-visible change (rollback is an ops/dev operation, not a runtime endpoint).
