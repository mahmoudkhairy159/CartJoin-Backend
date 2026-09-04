# Core — Configs, Tags, Colors — Platform

## Scope

Three unrelated platform-level resources that happen to share the `Modules/Core` module and are
grouped together by the plan as "Core (Config, Tags, Colors) — 16 endpoints"
(`frontend-implementation-plan.md:961`):

1. **Platform configs** (`/configs`) — a **singleton settings document**, not a CRUD collection:
   one `GET` that returns the whole registry and one `PUT` that patches a subset of keys, plus two
   read-only terms documents (`/tenant-terms`, `/client-terms`).
2. **Tags** (`/tags`) — a flat, non-translatable `{ name, is_active }` label list with full CRUD
   and a dropdown feed.
3. **Colors** (`/colors`) — a translatable `{ code, title }` swatch list with full CRUD and a
   dropdown feed.

All three are **platform-level reference data**: no `tenant_id` column, no `X-Tenant-ID`, no
`tenantId` filter (`frontend-implementation-plan.md:412,443`). Tenant/vendor/user surfaces read
subsets of the same data through their own controllers
(`Modules/Core/App/Http/Controllers/{Tenant,Vendor,User}/`); this document covers the `admin-api`
surface only.

**Out of scope here** (separate features in the same route file): `/import-templates`
(`Modules/Core/routes/admin-api.php:65-68`) and `/presigned-upload` (`:71-77`), which the plan
lists as their own rows in the same table (`frontend-implementation-plan.md:964-965`).

Users: platform operators holding `configs.*`, `tags.*`, `colors.*` permissions. Nav group
**Platform** (`frontend-implementation-plan.md:274`).

Source: `Modules/Core/routes/admin-api.php`,
`Modules/Core/App/Http/Controllers/Admin/{CoreConfigController,TagController,ColorController}.php`,
`Modules/Core/App/Http/Requests/Admin/{CoreConfig,Tags,Color}/`,
`Modules/Core/App/Services/{CoreConfigService,TagService,ColorService}.php`,
`Modules/Core/App/Repositories/{CoreConfigRepository,TagRepository,ColorRepository}.php`,
`Modules/Core/App/Models/{CoreConfig,Tag,Color,ColorTranslation}.php`,
`Modules/Core/App/resources/Admin/`, `Modules/Core/App/Filters/{TagFilter,ColorFilter}.php`,
`Modules/Core/config/{acl.php,core_config.php}`, `Modules/Core/lang/{en,ar}/app.php`,
`Modules/Core/Database/migrations/`, `Modules/BaseModule/App/Http/Controllers/BaseController.php`.

---

## Endpoints

Base: `/api/admin/v1` · Guard: `admin-api` (JWT bearer) · Route source of truth:
`Modules/Core/routes/admin-api.php:21-78`

### Configs — 4 (singleton, not CRUD)

| Operation             | Method | Path                    | Permission middleware      | Frontend method      |
| --------------------- | ------ | ----------------------- | -------------------------- | -------------------- |
| Read all configs      | `GET`  | `/configs`              | `configs.show`             | `getConfigs()`       |
| Patch configs (bulk)  | `PUT`  | `/configs`              | `configs.update`           | `saveConfigs(patch)` |
| Tenant terms document | `GET`  | `/configs/tenant-terms` | **none — unauthenticated** | `getTenantTerms()`   |
| Client terms document | `GET`  | `/configs/client-terms` | **none — unauthenticated** | `getClientTerms()`   |

Routes `admin-api.php:24-29`; middleware `CoreConfigController.php:29-31`.
There is **no `POST`, no `DELETE`, and no `{id}`** — configs are addressed by key inside the body,
never by URL. See Constraint 1.

### Tags — 6

| Operation     | Method   | Path                  | Permission middleware | Frontend method       |
| ------------- | -------- | --------------------- | --------------------- | --------------------- |
| List          | `GET`    | `/tags`               | `tags.show`           | `list(query)`         |
| Dropdown feed | `GET`    | `/tags/list-dropdown` | `tags.show`           | `listDropdown(query)` |
| Show          | `GET`    | `/tags/{id}`          | `tags.show`           | `show(id)`            |
| Create        | `POST`   | `/tags`               | `tags.create`         | `create(payload)`     |
| Update        | `PUT`    | `/tags/{id}`          | `tags.update`         | `update(id, payload)` |
| Delete        | `DELETE` | `/tags/{id}`          | `tags.destroy`        | `destroy(id)`         |

Routes `admin-api.php:36-43`; middleware `TagController.php:32-36`.

### Colors — 6

| Operation     | Method   | Path                    | Permission middleware | Frontend method       |
| ------------- | -------- | ----------------------- | --------------------- | --------------------- |
| List          | `GET`    | `/colors`               | `colors.show`         | `list(query)`         |
| Dropdown feed | `GET`    | `/colors/list-dropdown` | `colors.show`         | `listDropdown(query)` |
| Show          | `GET`    | `/colors/{id}`          | `colors.show`         | `show(id)`            |
| Create        | `POST`   | `/colors`               | `colors.create`       | `create(payload)`     |
| Update        | `PUT`    | `/colors/{id}`          | `colors.update`       | `update(id, payload)` |
| Delete        | `DELETE` | `/colors/{id}`          | `colors.destroy`      | `destroy(id)`         |

Routes `admin-api.php:51-58`; middleware `ColorController.php:32-36`.

Cross-cutting: `/list-dropdown` is registered before `/{id}` on both collections
(`admin-api.php:38-39`, `:53-54`), so it never resolves to `show`. **No export, no import, no
toggle, no status actions** on any of the three resources — unlike Geo (`area.md`) and
Currencies (`currencies.md`).

---

## Screens

Sidebar group **Platform**, three separate entries. Each is hidden without its own `*.show`
permission.

| Route              | Screen                                                       | Route permission | Other guards          |
| ------------------ | ------------------------------------------------------------ | ---------------- | --------------------- |
| `/configs`         | **Settings form** (single page, sectioned)                   | `configs.show`   | `unsavedChangesGuard` |
| `/tags`            | List                                                         | `tags.show`      | —                     |
| `/tags/new`        | Create form                                                  | `tags.create`    | `unsavedChangesGuard` |
| `/tags/:id`        | Detail (optional — the list row already carries every field) | `tags.show`      | —                     |
| `/tags/:id/edit`   | Edit form                                                    | `tags.update`    | `unsavedChangesGuard` |
| `/colors`          | List (swatch grid)                                           | `colors.show`    | —                     |
| `/colors/new`      | Create form                                                  | `colors.create`  | `unsavedChangesGuard` |
| `/colors/:id`      | Detail (optional)                                            | `colors.show`    | —                     |
| `/colors/:id/edit` | Edit form                                                    | `colors.update`  | `unsavedChangesGuard` |

**Configs deliberately breaks the standard child-route shape**
(`frontend-implementation-plan.md:663-668`): there is no list, no `:id`, no create. It is one
route rendering one form, with the save button gated on `configs.update` and the whole route gated
on `configs.show`. Section tabs/accordions come from the response's own `section` field
(Constraint 3), not from a hardcoded layout.

---

## Models

### Configs

```ts
type CoreConfigType = 'string' | 'boolean' | 'number' | 'file'; // CoreConfig.php:13-19
type CoreConfigSection =
  'general' | 'contacts' | 'mobile' | 'client_mobile' | 'credentials' | 'terms' | 'client_terms'; // CoreConfig.php:29-41

interface CoreConfigEntry {
  key: string;
  type: CoreConfigType;
  value: string | number | null; // heterogeneous — see Constraint 4
  validation: string[]; // raw Laravel rules, e.g. ['nullable','in:1,0']
  section: CoreConfigSection;
  display_name: string;
}
type CoreConfigMap = Record<string, CoreConfigEntry>; // keyed by config key

interface TermsDocument {
  // /tenant-terms and /client-terms
  privacy_policy: string;
  terms_of_services: string;
  cancellation_policy: string;
}
```

`type` and `section` are **string-backed sets defined as PHP class constants, not backed enums**
(`CoreConfig.php:13-43`) — they will not appear in the generated enum output
(`frontend-implementation-plan.md:554`), so declare them as local union types and do not expect a
`status-chip` enum mapping.

### Tags

`Tag` = `{ id, name, is_active, created_at, updated_at }` (`TagResource.php:12-21`);
`TagDropdownOption` = `{ id, name }` (`TagDropdownResource.php:14-17`).
`is_active` is a `0 | 1` tinyint (`2024_08_13_095642_create_tags_table.php:17`), per
`frontend-implementation-plan.md:555`. Not translatable.

### Colors

`Color` = `{ id, code, title, translations }` (`ColorResource.php:14-22`);
`ColorDropdownOption` = `{ id, name }` where `name` is the **translated `title`**
(`ColorDropdownResource.php:14-17`).
**There is no `is_active`, no `created_at` and no `updated_at` on colors** — the table holds only
`id` and `code` (`2025_06_03_121920_create_colors_table.php:14-17`) and the model sets
`$timestamps = false` (`Color.php:37`). The current backend source compensates for this in
`ColorRepository::applyDefaultSorting()`, so the frontend still must not display or request
timestamp fields for colors.

---

## Payload and Response Shapes

### Configs — `GET /configs`

Returns the **entire registry map**, merged with persisted values
(`CoreConfigRepository.php:26-47` over `Modules/Core/config/core_config.php`). Not paginated, not
wrapped in a Resource — the raw array goes straight into `successResponse()`
(`CoreConfigController.php:37-50`); `CoreConfigResource` exists but is **unused** on this surface
(`Modules/Core/App/resources/Admin/CoreConfig/CoreConfigResource.php:12-15`).

```jsonc
{
  "data": {
    "title_en": {
      "key": "title_en",
      "type": "string",
      "value": "Acme Marketplace",
      "validation": ["nullable", "string"],
      "section": "general",
      "display_name": "Title (English)",
    },
    "maintenance_mode": {
      "key": "maintenance_mode",
      "type": "boolean",
      "value": 0, // int after a save, "0" before — Constraint 4
      "validation": ["nullable", "in:1,0"],
      "section": "general",
      "display_name": "Maintenance Mode",
    },
    "auth_user_otp_ttl_minutes": {
      "key": "auth_user_otp_ttl_minutes",
      "type": "number",
      "value": 5,
      "validation": ["required", "numeric", "min:1"],
      "section": "general",
      "display_name": "Auth (User) — OTP TTL (minutes)",
    },
    // … 43 keys total
  },
  "success": true,
  "statusCode": 200,
}
```

### Configs — `PUT /configs`

A **sparse patch**: send only the keys being changed. Keys absent from the body are untouched
(`CoreConfigRepository.php:49-100` iterates `$requestConfigs`, not the registry).

```jsonc
// PUT /configs   (application/json)
{
  "title_en": "Acme Marketplace",
  "maintenance_mode": 0,
  "auth_user_otp_ttl_minutes": 5,
  "contact_email": "support@acme.test",
}
// → 200 { "message": "Config updated successfully", "statusCode": 200, "success": true }
```

### Configs — terms documents

`GET /configs/tenant-terms` and `GET /configs/client-terms` both return the same three-field
document, resolved for the **current request locale**
(`CoreConfigRepository.php:214-254`):

```jsonc
{
  "data": {
    "privacy_policy": "<p>…</p>",
    "terms_of_services": "<p>…</p>",
    "cancellation_policy": "",
  },
  "success": true,
  "statusCode": 200,
}
```

Values are raw HTML strings (authored via the config form's rich-text fields) and default to `""`
when unset. `tenant-terms` reads the `terms` section keys (`privacy_policy_{locale}` etc.);
`client-terms` reads the `client_terms` section keys (`privacy_policy_client_{locale}` etc.).

### Tags

```jsonc
// POST /tags   ·   PUT /tags/{id}   (identical bodies)
{ "name": "featured", "is_active": 1 }

// GET /tags → paginated items[]
{ "id": 4, "name": "featured", "is_active": 1,
  "created_at": "2026-08-01T10:00:00.000000Z", "updated_at": "2026-08-01T10:00:00.000000Z" }

// GET /tags/list-dropdown → paginated { id, name }
```

### Colors

```jsonc
// POST /colors   ·   PUT /colors/{id}   (identical bodies)
{
  "code": "#FF5733",                 // required string, no hex/format rule — Constraint 10
  "en": { "title": "Sunset Orange" },
  "ar": { "title": "برتقالي الغروب" }
}

// GET /colors/{id}
{ "id": 9, "code": "#FF5733", "title": "Sunset Orange",
  "translations": [ { "id": 1, "color_id": 9, "locale": "en", "title": "Sunset Orange" },
                    { "id": 2, "color_id": 9, "locale": "ar", "title": "برتقالي الغروب" } ] }
```

Note the translatable attribute is **`title`, not `name`** (`Color.php:14`) — the only place in
this feature set that deviates from the `{locale}.name` convention at
`frontend-implementation-plan.md:556`. The dropdown resource re-labels it to `name`
(`ColorDropdownResource.php:16`), so the picker option shape stays uniform.

### Mutation responses

Message-only for tags, colors and the config `PUT` (`BaseController.php:211-248`;
`CoreConfigController.php:62-74`). Create is `201`, everything else `200`. No `data`, no echoed id.

---

## Validation Rules

### Configs (`UpdateCoreConfigRequest.php:12-54`)

Rules are **built dynamically from the registry**: for each key present in the request body that
exists in `config('core_config')`, the rule array is that entry's own `validation` field
(`UpdateCoreConfigRequest.php:12-27`). The `validation` array is also returned by `GET /configs`,
so **the form can be generated and pre-validated entirely from the read response** (Constraint 3).

Representative rules from `Modules/Core/config/core_config.php`:

| Key group                                                                                                                                                                                                         | Type                  | Rule                            | Line                             |
| ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------- | ------------------------------- | -------------------------------- |
| `title_{en,ar}`, `slogan_{en,ar}`, `summary_{en,ar}`                                                                                                                                                              | string                | `nullable,string`               | `core_config.php:6-53`           |
| `maintenance_mode`, `auth_user_phone_login_enabled`, `auth_user_dual_login_enabled`, `auth_user_sms_otp_enabled`, `auto_delete_notifications`, `mobile_app_client_guest_mode`, `mobile_app_client_test_mode`      | boolean               | `nullable,in:1,0`               | `:55-86`, `:316-331`, `:454-461` |
| `auth_user_otp_ttl_minutes`, `auth_user_otp_max_attempts`                                                                                                                                                         | number                | `required,numeric,min:1`        | `:87-102`                        |
| `auth_user_otp_resend_cooldown_seconds`                                                                                                                                                                           | number                | `required,numeric,min:0`        | `:103-110`                       |
| `auto_delete_notifications_days`                                                                                                                                                                                  | number                | `nullable,numeric,min:1`        | `:463-470`                       |
| `default_theme`                                                                                                                                                                                                   | string                | `required,string,in:light,dark` | `:111-118`                       |
| `map_iframe`, `map_latitude`, `map_longitude`, `contact_phone_number`, `support_phone_number`, `contact_whatsapp_phone_number`, `facebook_link`, `instagram_link`, `twitter_link`, `linkedin_link`, `tiktok_link` | string                | `nullable,string`               | `:136-231`                       |
| `contact_email`                                                                                                                                                                                                   | string                | `nullable,email`                | `:160-167`                       |
| `google_maps_api_key`, `google_recaptcha_api_key`, `google_analytics_clint_id`                                                                                                                                    | string (credentials)  | `nullable,string`               | `:232-255`                       |
| `mobile_app_client_google_store_link`, `mobile_app_client_apple_store_link`                                                                                                                                       | string                | `nullable,url`                  | `:260-275`                       |
| `mobile_app_client_{android,ios}_version`, `…_minimum_version`, `…_test_version`                                                                                                                                  | string                | `nullable,string`               | `:276-347`                       |
| `privacy_policy_{en,ar}`, `cancellation_policy_{en,ar}`, `terms_of_services_{en,ar}`                                                                                                                              | string (terms)        | `nullable,string`               | `:349-397`                       |
| `privacy_policy_client_{en,ar}`, `cancellation_policy_client_{en,ar}`, `terms_of_services_client_{en,ar}`                                                                                                         | string (client_terms) | `nullable,string`               | `:402-449`                       |

**Unregistered keys are rejected with 422**, one error per offending key, message
`The config key ":key" is not registered.`
(`UpdateCoreConfigRequest.php:40-54` → `Modules/Core/lang/en/app.php:17`). Never send an extra
field — not a CSRF token, not a `_method`, not a UI-only key — in this body.

**`required` rules only apply when the key is present.** Because rules are built from the request
body, `auth_user_otp_ttl_minutes`'s `required` never forces the key into a patch; it only forbids
sending it as empty. A partial save is therefore safe.

### Tags (`StoreTagRequest.php:14-20`, `UpdateTagRequest.php:15-21`)

| Field       | Create                                          | Update                                                                            | Notes                                                                                                           |
| ----------- | ----------------------------------------------- | --------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------- |
| `name`      | required, string, `max:255`, `unique:tags,name` | required, string, `max:255`, `Rule::unique('tags','name')->ignore(request('id'))` | Global uniqueness, DB-enforced (`…create_tags_table.php:16`). See Constraint 9 for the `request('id')` subtlety |
| `is_active` | **required**, `in:1,0`                          | **required**, `in:1,0`                                                            | Not nullable — always submit an explicit `0`/`1`                                                                |

### Colors (`StoreColorRequest.php:17-33`, `UpdateColorRequest.php:18-33`)

| Field            | Create / Update (identical)                                    | Notes                                                    |
| ---------------- | -------------------------------------------------------------- | -------------------------------------------------------- |
| `code`           | required, string, `max:255`                                    | **No hex/format rule and no uniqueness** — Constraint 10 |
| `{locale}.title` | required, string, `max:255`, per supported locale (`en`, `ar`) | Note `title`, not `name`                                 |

All 422 bodies use `BaseFormRequest::failedValidation()`
(`Modules/BaseModule/App/Http/Requests/BaseFormRequest.php:18-25`). Color errors arrive as dotted
locale keys (`en.title`, `ar.title`); config errors arrive keyed by **config key**
(`{"errors": {"contact_email": ["…"], "unknown_key": ["The config key \"unknown_key\" is not registered."]}}`).

---

## Verified Contract Constraints

1. **Configs is a singleton settings document, not a CRUD collection.** One `GET` returns every
   key; one `PUT` patches an arbitrary subset; there is no create, no delete, no per-key route
   (`admin-api.php:24-29`). Model it as `SettingsApiService { getConfigs(): Observable<CoreConfigMap>;
saveConfigs(patch: Record<string, unknown>): Observable<void> }` — **do not** extend
   `CrudApiService` (`frontend-implementation-plan.md:531-541`), which assumes `{id}` routes.
2. **`PUT /configs` is a sparse patch and unknown keys hard-fail with 422.** Only keys present in
   the body are written (`CoreConfigRepository.php:57-84`), and any key not in the registry adds a
   422 error (`UpdateCoreConfigRequest.php:40-54`) — a deliberate fix for what used to be a silent
   no-op 200. Consequence: **send only dirty controls**, and never send UI-only or stale keys.
   Sending a section's whole set is fine as long as every key is registered.
3. **The read response is the form schema.** Each entry carries `type`, `section`, `display_name`
   and the literal Laravel `validation` array (`CoreConfigRepository.php:26-47` — unlike the
   tenant/vendor read paths, which strip `validation`, `section` and `key` at
   `CoreConfigRepository.php:203-209`). Build the settings screen **generically**: group by
   `section`, order sections by a local list, pick the control by `type`
   (`string` → text/textarea/rich-text, `boolean` → switch, `number` → numeric),
   and derive client-side validators from `validation` (`nullable`/`required`, `email`, `url`,
   `in:1,0`, `in:light,dark`, `numeric`, `min:N`). Do not hardcode the 43 keys; a backend
   registry addition should appear in the UI automatically. Reserve a hardcoded override table only
   for presentation hints (which `string` keys are rich-text: the six `*_policy_*` /
   `terms_of_services_*` keys in the `terms` and `client_terms` sections; which are textarea:
   `map_iframe`, `summary_*`).
4. **Config `value` types are heterogeneous and change after the first save.** For a key that has a
   row in `core_configs`, the read casts by type: `boolean` → **`(int)`**,
   `number` → **`(float)`**, everything else → the raw string
   (`CoreConfigRepository.php:32-44`). For a key that has **never been saved**, the registry default
   is returned verbatim — a **string**, e.g. `"0"` for `maintenance_mode`, `"5"` for
   `auth_user_otp_ttl_minutes`, `""` for text keys (`core_config.php:55-62`, `:87-94`). So the same
   key can be `"0"` (string) on a fresh install and `0` (number) after one save. **Normalize at the
   DTO boundary**: coerce by the entry's `type`, never by `typeof value`. (Aside, not visible on
   this surface: the tenant/vendor read path casts booleans to `(bool)` instead of `(int)` —
   `CoreConfigRepository.php:189-197` — so the admin and tenant surfaces disagree on the JSON type
   of the same key. Do not share a DTO with a future tenant app.)
5. **`/configs/tenant-terms` and `/configs/client-terms` are unauthenticated.** The auth middleware
   is registered with `['except' => ['tenantTerms', 'clientTerms']]`
   (`CoreConfigController.php:29`) and no `permission:` middleware covers them
   (`:30-31`). They will succeed **without a bearer token** and are readable by anyone who can
   reach the admin API. Two consequences: (a) the frontend may call them before login (e.g. a
   terms link on the login screen) — they are exempt from the auth interceptor's concerns; (b)
   **flag to backend** — publishing platform terms on the admin origin without auth is probably
   intended (they are public documents) but it is not stated anywhere, and the same content is
   already exposed on the tenant/user surfaces.
6. **The config `PUT` success path is unconditional; its 400 branch is dead code.**
   `CoreConfigRepository::updateConfigs()` returns `true` or throws
   (`CoreConfigRepository.php:49-100`), so the controller's `updated-failed` 400
   (`CoreConfigController.php:70-74`) is unreachable and a real failure surfaces as **500**
   (`:76-84`). Do not build UI for a 400 on this endpoint; do handle 500 with a retry that does not
   lose form state.
8. **Config writes are transactional over the DB but file cleanup is not.** Values are written in a
   single `DB::transaction` with `updateOrCreate` per key
   (`CoreConfigRepository.php:86-90`); newly uploaded files are deleted if anything throws, and old
   files are deleted only after a successful commit (`:92-97`). Nothing here is client-visible
   except that a failed save writes **none** of the keys — surface it as an all-or-nothing failure,
   not a partial save.
9. **Tag update's unique-ignore reads `request('id')`, which resolves the route parameter — unless
   the body shadows it.** `UpdateTagRequest.php:18` uses `Rule::unique('tags','name')->ignore(request('id'))`;
   Laravel's `request()` helper falls back to the route parameter when no input of that name
   exists, so `PUT /tags/7` correctly ignores row 7. **But if the request body contains an `id`
   field, that value wins** and the ignore target silently changes — producing either a false 422
   ("name taken", against itself) or, worse, a successful rename that collides. **Never include
   `id` in the tag update payload.** (`is_active` and `name` are the only fields the request
   validates, but Laravel's `request()` reads the raw input, not `validated()`.)
10. **Color `code` has no format rule and no uniqueness.** `['required','string','max:255']`
    (`StoreColorRequest.php:21`, `UpdateColorRequest.php:21`) over a nullable
    `string` column with no unique index (`2025_06_03_121920_create_colors_table.php:16`). The
    server will happily store `"not a color"` or two colors with the same `#FF0000`. Enforce a hex
    pattern (and warn on duplicates, checked against the loaded list) **client-side**; the server
    will not.
11. **Colors have no `is_active` and no timestamps.** The table is `id` + `code`
    (`…create_colors_table.php:14-17`), `Color::$timestamps = false` (`Color.php:37`), and
    `ColorResource` returns only `{ id, code, title, translations }`
    (`ColorResource.php:14-22`). There is no way to retire a color except deleting it, and no
    "created" column to sort or display. Do not design a color list around status chips or dates.
12. **Color default sorting is backend-overridden to avoid the missing timestamp columns.** Color
    still has no `created_at`/`updated_at`, but the current source tree overrides
    `ColorRepository::applyDefaultSorting()` to sort by the primary key instead of the inherited
    `created_at` fallback. The frontend therefore renders a swatch grid without timestamp columns
    and does not send color `sortBy` params; live smoke should still confirm `GET /colors` and
    `GET /colors/list-dropdown` once a reachable backend is available.
13. **Filter whitelists.**
    - Tags: `search`, `isActive` (`TagController.php:54-57`), both implemented
      (`TagFilter.php:9-19`); `search` is a `LIKE` on `name`. `isActive` is passed through
      unmodified (`TagFilter.php:16-18`), so send the numeric `1`/`0`
      (`frontend-implementation-plan.md:559`).
    - Colors: **`title` and `code` only — there is no `search`** (`ColorController.php:54-57`;
      `ColorFilter.php:16-32`). `title` matches the translated title via a `whereHas('translations')`
      `LIKE`; `code` is a `LIKE` on the raw code. A generic "search" box on the colors screen must
      be wired to `title` (and optionally fan out to `code`), not to `search` — a `search` param is
      silently dropped.
    - Configs: no filters at all.
14. **Everything paginates, including both dropdowns, at a default of 10.**
    `handleIndex()` uses `per_page` default 10 (`BaseController.php:176`); the tag and color
    dropdowns use `(int) request()->get('per_page', 10)` (`TagController.php:88`,
    `ColorController.php:93`). Both dropdown actions also contain an unreachable non-paginated
    branch (`TagController.php:90-94`, `ColorController.php:95-99`) — `getAll()` always returns a
    `LengthAwarePaginator` (`BaseService.php:26-38`), so the response is **always** the paginated
    collection shape. Always pass an explicit `per_page` for pickers.
15. **Tag sorting is whitelisted to `id`, `created_at`, `updated_at`; colors should not expose
    client-side sorting.** Neither controller overrides `indexSortableColumns()`
    (`BaseController.php:77-80`). For colors, two of those inherited sort columns do not exist
    (Constraint 11), so the frontend lets the backend default to primary-key ordering and never
    sends color `sortBy`.
16. **Every write is message-only.** Tags, colors and the config `PUT` return
    `{ message, statusCode, success }` with no `data` (`BaseController.php:211-248`,
    `CoreConfigController.php:62-68`). Treat `undefined` as success; refetch afterwards.
17. **Caching, precisely.** `frontend-implementation-plan.md:626-628` marks configs, tags and
    colors as `shareReplay(1)` reference data. Concretely:
    - **Cache**: the `GET /configs` map (session-scoped, one entry — it is the app's settings
      source for things like `default_theme` and `maintenance_mode`), `GET /tags/list-dropdown`,
      `GET /colors/list-dropdown`, and both terms documents **keyed by locale** (Constraint 18).
    - **Invalidate**: the config map after **every** `PUT /configs` (and the terms caches too, since
      the terms keys live in the same registry); the tag dropdown after any tag create/update/delete;
      the color dropdown after any color create/update/delete.
    - **Never cache**: the paginated `GET /tags` and `GET /colors` list screens
      (`frontend-implementation-plan.md:628`).
    - The backend does **no** cache invalidation of its own for any of these three resources (no
      `deleteCache` calls anywhere in `CoreConfigRepository`, `TagService`, `ColorService`) — unlike
      Geo (see `area.md`). The client cache is the only cache in play.
18. **Terms documents are locale-resolved server-side and must be cached per locale.**
    `getTenantTermsConfigs()` / `getClientTermsConfigs()` pick
    `privacy_policy_{app()->getLocale()}` etc. (`CoreConfigRepository.php:214-254`), driven by the
    `Accept-Language` header the locale interceptor sets
    (`frontend-implementation-plan.md:408`). A locale switch must refetch them.
19. **No `X-Tenant-ID` and no tenant dimension** on any of the three resources
    (`frontend-implementation-plan.md:412,443`); `core_configs`, `tags` and `colors` have no
    `tenant_id` column (`2024_04_24_120538_create_core_configs_table.php:14-24`,
    `2024_08_13_095642_create_tags_table.php:13-25`,
    `2025_06_03_121920_create_colors_table.php:14-17`).
20. **Gating is UX only.** Keys: `configs.show`, `configs.update`, `tags.show|create|update|destroy`,
    `colors.show|create|update|destroy` (`Modules/Core/config/acl.php:5-64`). The server re-checks
    per action and returns 403 with a matching body `statusCode`
    (`Modules/Admin/App/Http/Middleware/CheckPermission.php:17-35`). Note there is **no
    `configs.create`/`configs.destroy` key** — the settings screen has exactly two states, read-only
    and editable.

---

## Error Handling

| Status | Where it occurs                                                                                                                          | Rendering                                                                                                                                                                                                                                                                            |
| ------ | ---------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `422`  | `PUT /configs` (per-key rule failure **or** unregistered key, Constraint 2); tag/color create/update                                     | Configs: map errors by config key onto the generated control, and surface an unregistered-key error as a **developer-level** form-summary error (it means the client sent a stale key). Colors: dotted `en.title`/`ar.title` into the translatable group                             |
| `404`  | tag/color `show`/`update`/`destroy` with an unknown id                                                                                   | `handleNotFoundException` (`BaseController.php:321-336`) → not-found state, never a logout (`frontend-implementation-plan.md:420`). **Note** tags/colors do not override `notFoundMessage()`, so the copy is the generic `basemodule::app.not-found`, not a resource-specific string |
| `403`  | permission denied (`configs.update` missing while `configs.show` granted is a real, expected state)                                      | Render the settings form **read-only** rather than hiding it; `/forbidden` on route entry for `*.show`                                                                                                                                                                               |
| `500`  | **`GET /colors` and `GET /colors/list-dropdown` (Constraint 12)**; config save failure (Constraint 6); a delete blocked by a foreign key | Colors list: this is the expected failure mode until the backend bug is fixed — show an error state and do not silently retry-loop. Config save: error state that preserves form state                                                                                               |
| `401`  | expired/invalid token                                                                                                                    | One refresh + replay, else session clear (`frontend-implementation-plan.md:418`). **Does not apply** to the two terms endpoints (Constraint 5)                                                                                                                                       |

Never happens here: 400 on a config save (dead branch, Constraint 6); a 429 (no throttles on these
routes); a cross-tenant 404.

---

## Screen States

| Screen             | States                                                                                                                                                                                                                                                                                                                                                                                                                                                                                  |
| ------------------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Configs (settings) | loading · error + retry · **read-only** (has `configs.show`, lacks `configs.update` — all controls disabled, save hidden) · ready: sections rendered from `section`, controls from `type`, validators from `validation` (Constraint 3) · dirty-tracking per key so the patch contains only changed keys (Constraint 2) · submitting · 422 per-key mapping · 500 preserving form state · unsaved-changes confirm |
| Terms preview      | loading · ready: three HTML documents rendered sanitized (server content — never `innerHTML` raw, per the CSP posture at `frontend-implementation-plan.md:386-387`) · empty (`""`) documents render an explicit "not set" state, not a blank panel                                                                                                                                                                                                                                      |
| Tags list          | loading · error + retry · ready: table (`name`, active chip, `created_at`, actions) · filter bar (`search`, `isActive`) · empty (→ create when permitted) · out-of-range page recovery                                                                                                                                                                                                                                                                                                  |
| Tag form           | loading (edit) · not-found · ready: `name`, required active switch · submitting · 422 (`name` uniqueness is the common case) · unsaved-changes confirm                                                                                                                                                                                                                                                                                                                                  |
| Colors list        | loading · error + retry · ready: swatch grid (color chip from `code`, translated `title`, `code` text) · filter bar (`title`, `code` — **no generic search**, Constraint 13) · empty                                                                                                                                                                                                                                                                                                  |
| Color form         | loading (edit) · not-found · ready: color picker bound to `code` (client-side hex enforcement, Constraint 10) + translatable `title` tabs · submitting · 422 dotted-locale mapping · unsaved-changes confirm                                                                                                                                                                                                                                                                            |
| Delete (tag/color) | `ConfirmDialog` (`frontend-implementation-plan.md:1380`) → submitting → success (refetch + dropdown-cache invalidation, Constraint 17) → 500 "may still be in use"                                                                                                                                                                                                                                                                                                                      |

---

## i18n and RTL

- UI strings from `public/i18n/{en,ar}.json`. Server copy exists under `core::app.{configs,tags,colors}.*`
  (`Modules/Core/lang/en/app.php:11-60`, `Modules/Core/lang/ar/app.php`): `configs`, `show`,
  `update`, `updated-successfully`, `updated-failed`, **`unknown-key`** (with a `:key` placeholder);
  `tags` and `colors` each with `show`/`create`/`update`/`destroy` and their
  created/updated/deleted success/failure messages. Reuse those en/ar pairs for toasts.
- **`display_name` on config entries is English-only** (`Modules/Core/config/core_config.php` —
  every `display_name` is a literal English string, e.g. `:12`, `:61`, `:69`). Same caveat as the
  enum labels in `vendor-documents.md`/`roles.md`: **do not render `display_name` directly in the
  Arabic UI.** Key the frontend i18n dictionary by the config `key` and fall back to
  `display_name` only when a translation is missing.
- Config **section headings** likewise have no server-side labels (sections are bare identifiers
  like `client_mobile`) — supply both locales in the frontend dictionary.
- Terms documents are locale-resolved server-side (Constraint 18); a locale switch refetches them.
  Tag `name` and color `code` are **not** translated; color `title` is.
- RTL: color `code` (`#FF5733`), version strings, phone numbers, URLs and API keys must be
  bidi-isolated (`dir="ltr"` / `unicode-bidi: isolate`) inside Arabic rows. Rich-text terms editors
  must set the editor direction from the **content locale being edited**, not from the UI locale —
  the form edits `privacy_policy_en` and `privacy_policy_ar` side by side, so an LTR field and an
  RTL field coexist on one page.
- The `default_theme` config (`light|dark`) is platform default state, **not** the operator's own
  theme toggle — keep the two clearly distinct in copy.
- Verify light/dark, LTR/RTL, and narrow-width layouts.

---

## Shared Building Blocks

Consumes `data-table`, `filter-bar`, `status-chip` (tags only), `confirm-dialog`,
`not-found-state`, `translatable-input` (colors — bound to `title`, not `name`). Introduces three
blocks worth generalizing:

- **`<app-settings-form>`** — a registry-driven form renderer (section → control from `type` →
  validators from `validation`, dirty-key patching). The plan lists two more singleton settings
  resources — Platform Settings `GET/PUT /settings/platform` and Feature Flags
  (`frontend-implementation-plan.md:962-963`) — which share this exact shape; build it
  generically here.
- **`<app-color-swatch>`** — code-to-chip rendering plus a hex-validating picker, reused by
  Products/Variants later.
- **`tag-select` / `color-select`** — `entity-select` bound to the two `/list-dropdown` feeds with
  `shareReplay(1)` caching and explicit `per_page` (Constraint 14), consumed later by Catalog.

No export button, no import dialog, no file uploader on this feature.

## Frontend Implementation Status

- Routes are registered at `/configs`, `/tags`, and `/colors` under the authenticated dashboard
  shell. Each route and Platform sidebar item is permission-gated with the generated keys from
  `Modules/Core/config/acl.php`.
- `CoreConfigApiService` is intentionally **not** a `CrudApiService`; it caches `GET /configs`,
  normalizes values by registry `type`, and invalidates config and terms caches after every save.
- `TagsApiService` and `ColorsApiService` extend the shared CRUD base but expose contract-specific
  list/dropdown/write methods. Tag update bodies contain only `{ name, is_active }`; color list
  and dropdown calls serialize `title`/`code` and never send `search` or `sortBy`.
- Tags use the same Tagus-derived `entity-card`, `filter-bar`, `data-table`, `status-chip`,
  confirm-dialog, form-submit, and detail primitives as the existing reference-data pages.
- Colors use a swatch grid with `app-color-swatch`, not a plain table. The form binds
  `translatable-input` to `title` and rejects non-hex codes client-side.
- Configs render through reusable `app-settings-form`, which groups by backend `section`, derives
  controls/validators from each registry entry, and emits sparse dirty-key patches.
- Live smoke limitation on 2026-08-30: `localhost:8000` refused connections, `localhost:80`
  timed out, and the configured development host did not resolve from this environment. The
  requested authenticated `GET /colors`/`GET /configs` smoke test therefore remains unverified
  here; source review confirms the current backend defaults color list sorting to primary-key
  ordering.

---

## Verification

- `core-config-api.service.spec.ts`: `getConfigs()` returns the raw **map** (not an array, not
  paginated) and normalizes `value` by `type` (Constraint 4); `saveConfigs()` issues a `PUT` with
  **only dirty keys** and never includes an unregistered key or `_method`
  (Constraints 2, 6); a 422 whose error key is a config key maps onto the right generated control;
  the terms calls are issued without an `Authorization` header dependency and are cached per locale
  (Constraints 5, 18); every mutation resolves `undefined` (Constraint 16).
- `tags-api.service.spec.ts`: paths/verbs against `admin-api.php:36-43`; the update payload never
  contains `id` (Constraint 9); only `search`/`isActive` are serialized (Constraint 13); the
  dropdown response is unwrapped from the paginated envelope with an explicit `per_page`
  (Constraint 14).
- `colors-api.service.spec.ts`: paths/verbs against `admin-api.php:51-58`; the filter keys are
  `title`/`code` and **never** `search` (Constraint 13); `sortBy` is never sent (Constraint 15);
  payload uses `{locale}.title` (not `.name`); source review confirms the current backend's
  `ColorRepository` sorts lists by primary key, while live `GET /colors` smoke still needs a
  reachable backend.
- Component specs: settings form renders read-only under `configs.show` without `configs.update`;
  a boolean key whose value arrives as the string `"0"` renders as off (Constraint 4); the
  unsaved-changes guard fires on a single dirty key; the color form rejects a non-hex `code` before
  submit (Constraint 10).

---

## Known Limitations and Open Questions

- **Live color list smoke is still pending** (Constraint 12). Source review confirms the current
  backend has the `ColorRepository::applyDefaultSorting()` primary-key override, but a reachable
  backend should still verify `GET /colors` and `GET /colors/list-dropdown` before release.
- **The two terms endpoints are unauthenticated** (Constraint 5) — very likely intentional, but
  undocumented; confirm with backend so it is not "fixed" later and silently breaks a pre-login
  terms link.
- **Admin and tenant surfaces disagree on the JSON type of boolean configs** (`(int)` vs `(bool)`,
  Constraint 4) — harmless here, but any shared settings DTO across future apps must not assume one.
- **No `search` filter on colors** (Constraint 13) and **no filters at all on configs** — a
  45-key settings page needs client-side key/label filtering, which must operate on the already
  loaded map, not on a query param.
- **Colors cannot be deactivated, only deleted** (Constraint 11) — no soft-retire path for a color
  already referenced by products. Deleting a referenced color will fail as a 500 rather than a 409
  (same shape as `currencies.md` Constraint 10). Raise if colors are ever product-linked.
- **Tag/color 404 copy is generic** (`basemodule::app.not-found`) because neither controller
  overrides `notFoundMessage()` — cosmetic, but the frontend should substitute its own
  resource-specific copy rather than echoing the server message.
- **`CoreConfigResource` is dead code on this surface** (`CoreConfigResource.php:12-15` returns
  `parent::toArray()` and is never referenced by `CoreConfigController`) — noted so nobody types the
  frontend model against it; the contract is the registry map, not a model resource.
