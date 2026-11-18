# Core Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Active — code-verified 2026-08-06. Feature 062's vendor surface is hardened with the shared approved-workspace middleware; its reference data remains platform-wide.

**Namespace**: `Modules\Core`
**Guards**: `auth:admin-api`, `auth:tenant-api`, `auth:user-api`, `auth:vendor-api`
**Route files**: `admin-api.php`, `tenant-api.php`, `user-api.php`, `vendor-api.php` → prefix `/api/{surface}/v1/`
**Permissions**: `config/acl.php` + `config/tenant_acl.php` + `config/vendor_acl.php`

## Status and type storage

Upload sessions and Core import/export journals persist positive tiny integers. The model and HTTP status fields retain their original strings, including `rolled_back` and `previewing`. Product import claims, retry handling and job failure checks compare stored integer codes atomically. Pause writers during an upgrade or rollback that changes these column types.

## Responsibility

Provides shared platform services consumed by all other modules. Core does
not depend on any other module — it is the base infrastructure layer.

## 2026-08-30 Unified configuration-registry primitives (Core ↔ Settings)

Core and Settings had grown two parallel implementations of the same
"typed key/value registry" mechanism. The mechanism now lives in Core **once**
and Settings consumes it (Settings → Core is the allowed dependency direction;
Core still depends on no module).

| New shared artifact | Path | Replaces |
|---|---|---|
| `ConfigValueType` (enum) | `Modules/Core/App/Enums/ConfigValueType.php` | `CoreConfig::TYPE_*` constants + `CoreConfigRepository`'s inline cast match, **and** `Modules\Settings\App\Enums\SettingType` (deleted) |
| `ConfigRegistry` | `Modules/Core/App/Support/ConfigRegistry.php` | The three separate `config('core_config')` / `config('settings_registry.*')` lookup implementations |
| `ValidatesRegistryPayload` (trait) | `Modules/Core/App/Http/Requests/Concerns/` | The four hand-copied "rules from registry + reject unknown key" Form Request bodies |

What this does and does not change:

- **No API contract changed.** Core's `/configs` endpoints still emit booleans
  as `0`/`1` and numbers as floats; Settings still emits canonical JSON
  booleans and int-or-float. Both behaviours are now two named methods on one
  enum — `ConfigValueType::castNumeric()` (Core's wire form) and
  `ConfigValueType::cast()` (canonical, used by Settings and by export
  payloads) — so the difference is a documented choice rather than drift.
- `CoreConfig::TYPE_FILE|TYPE_STRING|TYPE_BOOLEAN|TYPE_NUMBER` still exist and
  still hold the same strings; they are now aliases of the enum. Existing
  references (`config/core_config.php`, seeders, tests) keep working. **New
  code should use `ConfigValueType` directly.**
- `CoreConfigRepository::updateConfigs()` now runs non-file values through
  `ConfigValueType::normalizeForStorage()`, closing the `(string) false === ''`
  footgun that Settings had already guarded against.
- Empty-payload handling is deliberately **not** unified: Core's `PUT /configs`
  still answers an empty body with a 200 no-op (its admin client is integrated
  against that), while the Settings surfaces still 422. The trait makes this an
  explicit per-request opt-in (`registryEmptyPayloadMessage()`).
- Sections were **not** merged. `CoreConfig::SECTION_TYPE_*` and
  `Modules\Settings\App\Enums\SettingSection` describe disjoint key spaces
  (general/contacts/mobile/terms vs tenant_defaults/payments/limits) and share
  no values, so there was nothing to deduplicate.

## 2026-08-30 CoreConfig registry cleanup

Removed 7 dead keys from `config/core_config.php` and the seeder (verified unused
by backend code, both frontends, and Postman): `map_iframe`,
`google_maps_api_key`, `google_recaptcha_api_key`, `google_analytics_clint_id`
(the whole retired `credentials` section), `mobile_app_client_test_mode`,
`mobile_app_client_{android,ios}_test_version`. The seeder now **prunes orphaned
rows** (`whereNotIn('key', registered)`) so future registry removals stay in
lockstep with the table. `CoreConfigRepository` value casting was extracted to a
single `castValue()` — booleans now cast to `int` on every surface (admin and
tenant/user previously disagreed: `(int)` vs `(bool)`), and the duplicated
if/elseif cast chains were removed. `key` column is now NOT NULL.

Also fixed the long-standing Color list 500 (documented as frontend Constraint 12):
`ColorRepository::applyDefaultSorting()` now sorts by primary key because the
`colors` table has no timestamps — `GET /colors` and `/colors/list-dropdown`
previously raised "Unknown column 'colors.created_at'" on every list read.

## Platform config ownership and runtime behavior

- **General** publishes platform title, slogan, and summary in both supported languages. Each storefront owns its branding and contact content. Social links come from that tenant's Storefront settings.
- **Mobile App** publishes HTTP(S) download links and optional numeric version strings through the customer config API. The native client is responsible for interpreting minimum versions. Storefront browsing uses public routes, while checkout and account routes require customer authentication.
- **Restrictions** control customer password login and OTP at runtime. The notification retention switch enables the scheduled daily pruning of platform notifications older than the configured age.
- **Terms & Privacy** exposes localized platform documents through Core's terms routes. The customer's storefront pages come from the tenant CMS. Policy content does not change order or refund eligibility.
- Platform contact details, map coordinates, social profiles, default theme, global maintenance, and mobile guest mode were removed from the registry and seeder. Storefront maintenance uses the tenant's Storefront setting. Deployment maintenance uses Laravel's maintenance mechanism.
- Core configuration is stored in a generic key/value table. The seeder prunes retired keys, so the registry change requires no schema change.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `CoreConfig` | `core_configs` | `key` (NOT NULL, unique), `value`, `type`, `display_name`, `section` |
| `Tag` | `tags` | `name`, `is_active`, `created_by`, `updated_by` |
| `Color` | `colors` | `code` |
| `ColorTranslation` | `color_translations` | `color_id`, `locale`, `title` |
| `WorkingHour` | `working_hours` | `workable_id`, `workable_type`, `day`, `is_open` |
| `WorkingHourSlot` | `working_hour_slots` | `working_hour_id`, `start_time`, `end_time` |

> `support_tickets` were extracted into the dedicated `SupportTicket` module (built on `BaseModule`). Their models, controllers, services, repositories, routes, config, and seeders no longer live in Core. `upload_sessions`, `import_jobs`, `import_row_errors`, and `export_jobs` live in Core migrations as forward scaffolding for the planned async import/export workflows (which will live in Core, not a separate module — the standalone `ImportExport` scaffold was removed 2026-07-25). They currently have no models or callers.

## Shared Traits & Services

| Artifact | Path | Purpose |
|---|---|---|
| `ApiResponseTrait` | `app/Traits/ApiResponseTrait` | Consistent JSON envelope for all responses |
| `UploadFileTrait` | `app/Traits/UploadFileTrait` | File upload, URL generation, deletion |
| `HasActiveScope` | `app/Traits/HasActiveScope` | `scopeActive()` on models with `is_active` |
| `TracksUserActionsTrait` | `Modules/Core/App/Traits/` | Auto-fills `created_by_id/type`, `updated_by_id/type` |
| `CoreConfigServiceInterface` | `Modules/Core/App/Contracts/` | Service layer over `CoreConfigRepository` (bound in `CoreServiceProvider`) |
| `ConfigValueType` | `Modules/Core/App/Enums/` | Type vocabulary (`string`/`boolean`/`number`/`file`) + casting/normalisation for **both** registries (Core's `core_config` and Settings' `settings_registry`) |
| `ConfigRegistry` | `Modules/Core/App/Support/` | Read-only accessor over any typed key/value registry: `all/get/has/keys/rules/type/attribute/keysWhere` |
| `ValidatesRegistryPayload` | `Modules/Core/App/Http/Requests/Concerns/` | Form Request concern: per-key rules from a registry + 422 on an unregistered key. Used by Core's config update and all three Settings update requests |
| `PresignedUploadServiceInterface` | `Modules/Core/App/Contracts/` | Presigned S3 URL generation (bound in `CoreServiceProvider`) |
| `WorkingHoursServiceInterface` | `Modules/Core/App/Contracts/` | Polymorphic working-hours/slots sync (bound in `CoreServiceProvider`) |
| `ImportPreviewService` | `app/Support/ImportPreviewService` | Validates CSV headers and previews first rows |
| `BelongsToTenant` *(package)* | `Stancl\Tenancy\Database\Concerns\BelongsToTenant` | Auto-scopes primary models to the active tenant; provided by `stancl/tenancy` |
| `BelongsToPrimaryModel` *(package)* | `Stancl\Tenancy\Database\Concerns\BelongsToPrimaryModel` | Auto-scopes secondary models through their parent; provided by `stancl/tenancy` |

## Database Tables

### `core_configs`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `type` | varchar | nullable |
| `display_name` | varchar | nullable |
| `key` | varchar | unique; NOT NULL (tightened 2026-08-30) |
| `value` | text | nullable |
| `section` | varchar | nullable |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

---

### `tags`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `name` | varchar | — |
| `is_active` | tinyint | default `1` |
| `updated_by` | bigint unsigned | nullable; FK → admins, set null |
| `created_by` | bigint unsigned | nullable; FK → admins, set null |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

---

### `colors`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `code` | varchar | nullable |

---

### `color_translations`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `color_id` | bigint unsigned | FK → colors, cascade |
| `locale` | varchar | index |
| `title` | varchar | — |

Unique: `(color_id, locale)`

---

### `working_hours`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `workable_id` | bigint unsigned | (morphs) |
| `workable_type` | varchar | (morphs) |
| `day` | tinyint | — |
| `is_open` | tinyint unsigned | default `0` |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Unique: `(workable_type, workable_id, day)`

---

### `working_hour_slots`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `working_hour_id` | bigint unsigned | FK → working_hours |
| `start_time` | time | — |
| `end_time` | time | — |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

---

## Active API Endpoints

Verified against the route files (2026-07-03).

### Admin (`admin-api` guard)

```
GET    /api/admin/v1/configs                        list configs
PUT    /api/admin/v1/configs                        bulk update configs
GET    /api/admin/v1/configs/tenant-terms           tenant terms document
GET    /api/admin/v1/configs/client-terms           client terms document
GET    /api/admin/v1/tags                           index
GET    /api/admin/v1/tags/list-dropdown             dropdown
GET    /api/admin/v1/tags/{id}                      show
POST   /api/admin/v1/tags                           store
PUT    /api/admin/v1/tags/{id}                      update
DELETE /api/admin/v1/tags/{id}                      destroy
GET    /api/admin/v1/colors                         index
GET    /api/admin/v1/colors/list-dropdown           dropdown
GET    /api/admin/v1/colors/{id}                    show
POST   /api/admin/v1/colors                         store
PUT    /api/admin/v1/colors/{id}                    update
DELETE /api/admin/v1/colors/{id}                    destroy
GET    /api/admin/v1/import-templates               list import templates
GET    /api/admin/v1/import-templates/{key}         download template
POST   /api/admin/v1/presigned-upload               generate presigned upload URL (requires `uploads.generate`)
```

### Permission catalog

| Surface | Permission key | Gates |
|---|---|---|
| admin | `configs.show` | `GET configs` |
| admin | `configs.update` | `PUT configs` |
| admin | `colors.show` | `GET colors`, `GET colors/{id}`, dropdown |
| admin | `colors.create` / `colors.update` / `colors.destroy` | `POST` / `PUT` / `DELETE colors` |
| admin | `tags.*` | full Tag CRUD |
| admin, tenant | `uploads.generate` | `POST presigned-upload` (admin uses `permission:`, tenant uses `tenantPermission:`) |

The `uploads.generate` key is a dedicated resource permission (registered in
both `config/acl.php` and `config/tenant_acl.php`) — presigned uploads are not
tied to a single entity, so a generic `uploads` resource models the grant
honestly rather than borrowing an unrelated entity's permission.
```

### Tenant (`tenant-api` guard, tenant-scoped)

```
GET    /api/tenant/v1/configs                       list configs
GET    /api/tenant/v1/configs/web                   web storefront configs
GET    /api/tenant/v1/configs/mobile                mobile configs
GET    /api/tenant/v1/configs/terms                 terms
GET    /api/tenant/v1/configs/client-terms          client terms
GET    /api/tenant/v1/colors                        index (read-only)
GET    /api/tenant/v1/tags                          index (read-only)
GET    /api/tenant/v1/import-templates              list import templates
GET    /api/tenant/v1/import-templates/{key}        download template
POST   /api/tenant/v1/presigned-upload              generate presigned upload URL
```

### User (`user-api` guard; config/tag/color reads are public storefront routes)

```
GET    /api/user/v1/configs                         list configs
GET    /api/user/v1/configs/web                     web configs
GET    /api/user/v1/configs/mobile                  mobile configs
GET    /api/user/v1/configs/terms                   terms
GET    /api/user/v1/tags                            index (read-only)
GET    /api/user/v1/colors                          index (read-only)
POST   /api/user/v1/presigned-upload                generate presigned upload URL (auth:user-api required)
```

> Presigned-upload generation on the user surface **requires an authenticated
> customer** (`auth:user-api`). Guest access was removed because presigned
> URLs grant real S3 write access and incur storage cost — tying every
> generated URL to an account limits abuse and matches how uploads work in
> every other module.

### Vendor (`vendor-api` guard; read-only reference data + uploads)

```
GET    /api/vendor/v1/colors                        index (read-only, general platform set)
GET    /api/vendor/v1/colors/{id}                   show (read-only)
GET    /api/vendor/v1/tags                          index (read-only)
GET    /api/vendor/v1/configs                       storefront configs (general only — vendor.configs.show)
POST   /api/vendor/v1/presigned-upload              generate presigned upload URL (vendor.uploads.generate)
```

> The vendor surface (added in `062-core-vendor-surface`) lets vendor admins
> read platform-wide reference data and mint presigned upload URLs for their
> own media. Colors/Tags/CoreConfig are platform-wide (not tenant-scoped), so
> no row-level tenant filtering applies. Every request still requires
> `X-Tenant-ID` and an approved `(vendor_id, tenant_id)` relationship through
> the application `vendorWorkspace` middleware alias; missing, invalid, or non-approved workspaces
> return 404. The config endpoint returns **only** the
> `general` section — `credentials`/`mobile`/`terms` never leak
> (enforced by `getWebClientConfigs()`).
>
> **Deferred follow-up:** vendor-scoped S3 key namespacing
> (`vendors/{vendorId}/...`) remains outside Core's scope; the vendor upload
> endpoint currently reuses the generic model-directory key shape.

## Presigned uploads — implementation notes

`PresignedUploadService` (bound via `PresignedUploadServiceInterface`) signs S3
`PutObject` URLs; it performs **no database writes**. As of the 2026-07-25
refactor the service does **not** wrap generation in `DB::transaction()` — the
earlier wrapper guarded zero persisted state and only held a connection open
across the S3 signing call, so it was removed. If URL minting later persists an
`upload_sessions` row, reintroduce a transaction around that write only.

`generateSingle()` and `generateBatch()` compute a single expiry per request and
thread it through both the response payload and the signed URL, so the
`expires_at` returned to the client is exactly the URL's real deadline. Supported
target models are declared in `ModelRegistry`; each must expose the
`FILES_DIRECTORY` constant or it is rejected with a 400.

## Commerce Usage

- **Uploads**: `UploadFileTrait` used by Product, Brand, Category, Banner, Vendor, User, Tenant models for image management
- **Configs**: `CoreConfig` stores storefront settings like maintenance mode, platform name, default locale
- **Tags**: polymorphic — attach to Products, Blogs, or any future model
- **Colors**: used by product attribute values (color swatches) and UI configuration
- **Working hours**: polymorphic — used by tenant branches and inventory locations

## Dependencies

None — Core is the base infrastructure module.

## Tenancy Ownership (Feature 077)

Import/export job records are `T`; `upload_sessions`, colors, tags, core config, and polymorphic working-hour records remain deliberately hybrid `T?` and do not use the tenancy trait.
