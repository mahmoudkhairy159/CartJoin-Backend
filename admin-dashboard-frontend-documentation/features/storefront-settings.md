# Storefront Settings — Support (read-only, tenant-scoped)

The platform admin can **view** any tenant's storefront configuration — one GET, `?tenant_id=`
required. Editing is tenant-app work; there is no PUT on this guard. Verified against source
2026-09-04.

## Backend contract (verified against source)

`Modules/Storefront/routes/admin-api.php` — a single route; permission in the controller
constructor applied to all methods:

| Verb | Path | Permission |
|---|---|---|
| GET | `/api/admin/v1/storefront/settings?tenant_id={id}` | `storefront.settings.show` |

ACL: single key `storefront.settings.show`. The tenant-side surface (GET+PUT settings, home-config
GET+PUT) is out of scope for this dashboard.

## Behaviour — the quirks that shape the screen

- **`tenant_id` is a required query param** (`?tenant_id=`, snake_case): missing or `<= 0` →
  **422** (`StorefrontSettingsController.php:42-47`). The screen cannot render anything before a
  tenant is selected — make `<app-tenant-select>` the entry point, not a filter.
- **An unknown tenant never 404s**: `StorefrontSettingsService::get()` **upserts a default row**
  for any positive tenant id (`:27-36`). A typo'd id yields a freshly created row of defaults
  with 200. This is the sanctioned cross-tenant exception, but it means the screen cannot
  distinguish "tenant has custom settings" from "we just created defaults by asking". Mitigate:
  only offer tenants from `/tenants/list-dropdown`, and treat `updated_at ≈ request time` as the
  tell for a just-upserted row.
- Any service exception → **500** envelope. No pagination, no filters (the module's
  `StorefrontSettingsFilter` is dead here), no sort.

## Response shape

`StorefrontSettingsResource` — `tenant_id` is **deliberately omitted**:

```jsonc
{
  "announcement_bar_enabled": true,   // bools are real bools
  "announcement_bar_text": "…", "announcement_bar_url": "…",
  "maintenance_mode": false, "maintenance_message": null,
  "cookie_consent_enabled": true,
  "footer_copyright_text": "…",
  "social_links": [ … ],              // array cast — untyped, render generically
  "custom_css": "…",                  // NEVER render/execute — display as inert text only
  "favicon_url": "…", "logo_url": "…", "og_default_image_url": "…",
  "home_config": { … },               // array cast — tenant storefront layout JSON
  "updated_at": "2026-09-04T…"
}
```

No enums, no money, no labels.

## Constraints

1. **`custom_css` is tenant-authored CSS.** This screen is read-only, but even as display text it
   must never be injected into the page (no style binding, no preview-by-injection). Same
   discipline as the XSS rules in plan §4.3.
2. Read-only: no save button, no form state, no `unsavedChangesGuard` — a viewer, not an editor.
3. `home_config` shape is tenant-storefront territory — render as collapsible JSON, don't build a
   typed editor for it here.
4. `documentation/modules/storefront.md` documents no admin routes at all (and lists
   `StorefrontPage`/`StorefrontMenu` tables that don't exist); this file is the authoritative
   record of the implemented oversight surface.
