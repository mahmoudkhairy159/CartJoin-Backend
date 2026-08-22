# Frontend notice — BranchAddress contract (updated 2026-08-22)

Paste the block below to the frontend agent/team. It is self-contained.

---

## Breaking API change: `BranchAddress.label` removed; full address fields accepted on write

### What changed

1. **`label` is gone.** It is no longer a column, request field, response field,
   translation key, or import/export workbook column.
2. **`address` remains translatable** in `branch_address_translations`
   (`branch_address_id`, `locale`, `address`).
3. **Write payload now accepts** the non-translatable address columns that were
   previously ignored by validation: `type`, `phone`, `city_id`, `state_id`,
   `country_id`, `postal_code` (plus existing `latitude` / `longitude`).
4. **Reads** eager-load and emit nested `city` / `state` / `country` when present.

### Affected endpoints

| Guard | Method + path | What changed |
|---|---|---|
| `admin-api` | `GET /api/admin/v1/tenant-branches[/{id}]` (+ by-tenant / list) | no `label`; nested geo; `type` / `type_label` |
| `admin-api` | `POST/PUT /api/admin/v1/tenant-branches[/{id}]` | accept full address object; drop `label` |
| `admin-api` | `POST …/export` + `…/import` (+ validate) | workbook: `address_{locale}` only (no `label_*`); export also emits type/phone/geo/postal |
| `tenant-api` | `GET/POST/PUT /api/tenant/v1/tenant-branches[/{id}]` | identical |
| `user-api` | `GET /api/user/v1/tenant-branches[/{id}]` | response only (storefront read-only) |

No route paths, verbs, permission keys or status codes changed.

### Request shape

```jsonc
"address": {
  "en": { "address": "12 Nile St" },
  "ar": { "address": "١٢ شارع النيل" },
  "type": 1,                    // BranchAddressType: 1=STORE, 2=WAREHOUSE, 3=OFFICE, 4=OTHER
  "phone": "+201000000000",
  "latitude": 30.0444,
  "longitude": 31.2357,
  "city_id": 1,
  "state_id": 1,
  "country_id": 1,
  "postal_code": "11511"
}
```

Validation (`ValidatesBranchAddress`, all four Store/Update requests):

- `address` — `required|array`
- `address.{locale}` — `required|array`
- `address.{locale}.address` — `required|string|max:5000`
- `address.type` — `nullable|integer|in:1,2,3,4`
- `address.phone` — `nullable|string|max:255`
- `address.latitude` / `longitude` — `required|numeric` with lat/lng bounds
- `address.city_id` / `state_id` / `country_id` — `nullable|integer|exists:…`
- `address.postal_code` — `nullable|string|max:255`

Do **not** send `address.{locale}.label` — it is rejected as an unknown nested key
only if you rely on strict clients; the whitelist simply ignores it on persist.

### Response shape

```jsonc
"address": {
  "id": 11,
  "tenant_id": 7,
  "branch_id": 4,
  "type": 1,
  "type_label": "Store",
  "phone": "+201000000000",
  "address": "12 Nile St",          // resolved for Accept-Language
  "latitude": 30.0444,
  "longitude": 31.2357,
  "city_id": 1,
  "state_id": 1,
  "country_id": 1,
  "postal_code": "11511",
  "city": { "id": 1, "name": "Cairo" },
  "state": { "id": 1, "name": "Cairo" },
  "country": { "id": 1, "code": "EG", "name": "Egypt" },
  "translations": {
    "en": { "address": "12 Nile St" },
    "ar": { "address": "١٢ شارع النيل" }
  },
  "created_at": "…",
  "updated_at": "…"
}
```

Display the top-level `address`; edit from `translations`. Use nested geo for
read-only display; send IDs on write.

### Branch `translations` (unchanged reminder)

Still a **locale-keyed object**, not a list:

```jsonc
"translations": { "en": { "name": "Downtown", "slug": "downtown" }, "ar": { … } }
```

### Migration / seed (fresh DB)

- `create_branch_addresses_table` — no `address`/`label` columns on the base table
- `create_branch_address_translations_table` — `address` only (no `label`, no backfill)
- `TenantBranchSeeder` — per-locale `address` only

Run: `php artisan module:migrate-fresh-ordered` then seed.

### Docs and collections

- `documentation/api-reference.md`, `database.md`, `modules/branch.md`, `modules/tenant.md`
- `documentation/postman/{Admin,Tenant,User} APIs.postman_collection.json`
  (rebuild: `node documentation/postman/_build_admin.cjs` etc.)
