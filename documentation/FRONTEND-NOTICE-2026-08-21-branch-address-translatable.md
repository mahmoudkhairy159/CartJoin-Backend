# Frontend notice — Tenant branch address is now translatable (2026-08-21)

Paste the block below to the frontend agent/team. It is self-contained.

---

## Breaking API change: `BranchAddress.address` and `.label` are now translatable

`branch_addresses.address` and `branch_addresses.label` have moved into a new
`branch_address_translations` table (`branch_address_id`, `locale`, `address`, `label`,
unique on `(branch_address_id, locale)`). Existing rows were copied into **every** configured
locale by the migration, so no address text was lost.

Everything else on `branch_addresses` is unchanged and stays non-translatable:
`type`, `phone`, `latitude`, `longitude`, `city_id`, `state_id`, `country_id`, `postal_code`.

### Affected endpoints

| Guard | Method + path | What changed |
|---|---|---|
| `admin-api` | `GET /api/admin/v1/tenant-branches` | response: `address.translations` added |
| `admin-api` | `GET /api/admin/v1/tenant-branches/{id}` | response: `address.translations` added |
| `admin-api` | `GET /api/admin/v1/tenant-branches/tenant/{tenantId}` | response: `address.translations` added |
| `admin-api` | `GET /api/admin/v1/tenant-branches/list-dropdown` | unchanged (id + name only) |
| `admin-api` | `POST /api/admin/v1/tenant-branches` | **request: `address.address` → `address.{locale}.address`** |
| `admin-api` | `PUT /api/admin/v1/tenant-branches/{id}` | **request: same nesting** |
| `admin-api` | `POST /api/admin/v1/tenant-branches/export` | workbook columns `address_{locale}`, `label_{locale}` |
| `admin-api` | `POST /api/admin/v1/tenant-branches/import` + `/import/validate` | reads `address_{locale}` / `label_{locale}`, falling back to a single `address` / `label` column |
| `tenant-api` | `GET/POST/PUT /api/tenant/v1/tenant-branches[/{id}]` | identical change |
| `user-api` | `GET /api/user/v1/tenant-branches[/{id}]` | response only (storefront is read-only) |

No route paths, verbs, permission keys or status codes changed.

### Request shape — before → after

```jsonc
// BEFORE
"address": { "address": "12 Nile St", "latitude": 30.0444, "longitude": 31.2357 }

// AFTER
"address": {
  "en": { "address": "12 Nile St",        "label": "Main Store" },
  "ar": { "address": "١٢ شارع النيل",     "label": "المتجر الرئيسي" },
  "latitude": 30.0444,
  "longitude": 31.2357
}
```

Validation (`ValidatesBranchAddress` trait, applied to all four Store/Update requests):

- `address` — `required|array`
- `address.{locale}` — `required|array`, once per `core()->getSupportedLanguagesKeys()`
- `address.{locale}.address` — `required|string|max:5000`
- `address.{locale}.label` — `nullable|string|max:255`
- `address.latitude` — `required|numeric|between:-90,90`
- `address.longitude` — `required|numeric|between:-180,180`

422 error keys follow the same nesting: `address.en.address`, `address.ar.label`, …
Map them onto the matching locale field, exactly like the existing `en.name` / `ar.name`.

### Response shape

```jsonc
"address": {
  "id": 11,
  "tenant_id": 7,
  "branch_id": 4,
  "address": "12 Nile St",        // resolved for the request's Accept-Language
  "label": "Main Store",          // resolved for the request's Accept-Language
  "translations": {               // NEW — locale-keyed OBJECT, not a list
    "en": { "address": "12 Nile St",    "label": "Main Store" },
    "ar": { "address": "١٢ شارع النيل", "label": "المتجر الرئيسي" }
  },
  "latitude": 30.0444, "longitude": 31.2357,
  "type": 1, "phone": null, "postal_code": "11511",
  "city_id": null, "state_id": null, "country_id": null,
  "created_at": "…", "updated_at": "…"
}
```

Display the top-level `address`/`label`; edit from `translations`.

### ⚠️ Also fixed: branch `translations` was never a list

`TenantBranchResource` has always emitted `translations` via Astrotomic's
`getTranslationsArray()`, i.e. a **locale-keyed object**:

```jsonc
"translations": { "en": { "name": "Downtown", "slug": "downtown" }, "ar": { … } }
```

Any client doing `branch.translations.find(t => t.locale === 'en')` throws — `.find` is not a
function on an object. `BaseTenantBranchResource` previously emitted the raw relation (a
list) behind `whenLoaded`, so list and detail disagreed. **Both now emit the locale-keyed
object, unconditionally.** The tenant-guard branch resources gained the same key.

Note this differs from `TenantResource`, which still emits `translations` as the raw relation
(a list of rows with a `locale` field). Tenants are unchanged — only branches were aligned.

### Not changed (still true)

- `tenant_id` is create-only. `UpdateTenantBranchRequest` has no rule for it and ignores it.
- Branch `phone`, `email`, `created_at`, `updated_at` still serialise as `null` on both list
  and detail, because `indexSelected()`/`showSelected()` return `['id', 'tenant_id']`. They
  are real, writable columns — **do not send `null` for `phone`/`email` on update unless the
  operator actually edited them**, or you will erase stored values.
- `createdBetween`, `createdBy`, `updatedBy` are accepted by `indexFilters()` and silently
  discarded — `TenantBranchFilter` implements only `search()` and `tenantId()`.
- Branches have no `is_active` and no `toggle-is-active` route.
- The branch index has no sort parameter.

### Search

`search` now matches the translated address and label
(`whereTranslationLike`), plus `postal_code`, the branch name/slug/phone/email, and the
owning tenant. Unchanged from the caller's side.

### Migration + seeders

- `Modules/Tenant/Database/migrations/2026_08_21_090000_create_branch_address_translations_table.php`
  — creates the table, backfills every locale from the old columns, then drops them.
  `down()` restores the columns from the fallback locale.
- `TenantBranchSeeder` (registered in the root `DatabaseSeeder`, after the Area seeders)
  seeds 22 Egyptian branches with per-locale addresses, labels, real coordinates and geo
  foreign keys. `TenantSeeder` no longer seeds branches.

Run: `php artisan migrate` then `php artisan db:seed`.

### Docs and collections regenerated

- `documentation/api-reference.md` (admin + tenant branch sections)
- `documentation/database.md`, `documentation/modules/branch.md`, `documentation/modules/tenant.md`
- `documentation/postman/{Admin,Tenant,User} APIs.postman_collection.json` (rebuilt from the
  `_build_*.cjs` generators — regenerate with `node documentation/postman/_build_admin.cjs`)
