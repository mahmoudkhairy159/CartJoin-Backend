# Platform Settings & Feature Flags — Platform

Two registry-backed configuration surfaces: platform defaults (`GET`/`PUT /settings/platform`)
and the feature-flag switches (`GET /settings/feature-flags`, `PUT /settings/feature-flags/{key}`).
Both are full-set reads — no pagination, no filters. Verified against source 2026-09-04.

## Backend contract (verified against source)

`Modules/Settings/routes/admin-api.php` — permissions in the controller constructors
(plain `Controller`, not `BaseController`):

| Verb | Path | Permission | Notes |
|---|---|---|---|
| GET | `/api/admin/v1/settings/platform`           | `settings.platform.show`   | Full registry with persisted values |
| PUT | `/api/admin/v1/settings/platform`           | `settings.platform.manage` | Flat `{key: value}` partial payload |
| GET | `/api/admin/v1/settings/feature-flags`      | `settings.feature-flags.show`   | All flags, platform + tenant rows |
| PUT | `/api/admin/v1/settings/feature-flags/{key}`| `settings.feature-flags.manage` | `{ is_enabled, tenant_id? }` |

ACL also carries `settings.tenant.show/manage/export/import` — those gate the
**tenant-settings** surface already documented in `tenant-settings.md` (the tenant screens of
this same module: `GET|PUT /settings/tenants/{id}` + sync JSON export/import). Don't confuse the
two: platform settings have no tenant scope; tenant settings 404 on unknown tenants.

## Platform settings payload

`PlatformSettingResource` rows: `{ key, type, section, display_name, is_encrypted, value }`.

- `type` is a **string** from Core's `ConfigValueType`: `string | boolean | number | file`.
- `section` is a **string** from `SettingSection`: `tenant_defaults | payments | limits`.
- **Encrypted values always read as the literal mask `'********'`** (`PlatformSettingService::MASKED`)
  — currently `payment_provider_shared_secret`. **PUT accepts the mask as a no-op**: only send a
  new value when the user actually typed one; never echo `********` back as an intended value.
- The validated key set is fixed (10 registry entries): `default_currency_id`,
  `default_allow_guest_checkout`, `default_vendor_marketplace_enabled`,
  `default_return_window_days`, `default_vendor_product_auto_publish`,
  `payment_providers_enabled`, `payment_provider_shared_secret`, `max_vendors_per_tenant`,
  `max_products_per_vendor`, `default_commission_percentage`.
- PUT payload is a **flat partial object** `{key: value, ...}`; each present key is validated
  against its registry rule; **unknown key or empty payload → 422**. Values follow `type`
  (booleans as real booleans in JSON, numbers as numbers).
- The GET/PUT collections wrap as `{ settings: [...] }` — a named key, not the paginated shape.

## Feature flags payload

`FeatureFlagResource` rows: `{ id, key, display_name, tenant_id, scope, is_enabled, updated_at }`
— `scope` is `'platform' | 'tenant'`; `tenant_id` is null for platform rows. Collection wraps as
`{ feature_flags: [...] }`.

Registered flags (exactly four — the registry is the source of truth, render from the GET, never
hardcode): `vendor_self_onboarding` (default false), `guest_wishlist` (false),
`product_reviews` (true), `loyalty_program` (false).

`PUT /settings/feature-flags/{key}` body: `{ is_enabled: boolean` (required),
`tenant_id?: number }` — **tenant targeting is a body field by design** (plan §5.1); it creates a
tenant-scoped override row. An unknown `key` → **422 on `key`** (validated against the registry),
not 404. Flags are boolean-only — there is no percentage/partial rollout to model.

## Constraints

1. The filters (`PlatformSettingFilter`, `FeatureFlagFilter`) are **dead on this surface** — the
   controllers return the full set and never read filter params. Client-side search only.
2. Settings screens are forms with **dirty-state + `unsavedChangesGuard`**, not tables: one
   grouped form (`section` groups) → single PUT with only changed keys.
3. Masked values (Constraint above) need the "leave blank to keep" edit pattern for
   `payment_provider_shared_secret`.
4. `display_name` is registry text (English) — translate via the frontend dictionary keyed on
   `key`, not by translating the server string.
5. `documentation/modules/settings.md` omits the feature-flag routes entirely; the code above is
   authoritative.
