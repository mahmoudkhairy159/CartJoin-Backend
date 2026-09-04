# Shipping Providers — Commerce oversight (full CRUD)

> **Status: NOT BUILDABLE AS-IS — two backend blockers.** Verified against source 2026-09-04.
> The five CRUD routes exist, but (a) index and show **500 on every call** because the base
> controller eager-loads a `tenant` relation the model does not define, and (b) update/destroy on
> an unknown id return 500 instead of 404. See Constraints 1–2 / **SHIPPROV-OPEN-1/2** before
> planning the screens.

## Scope

The **only writable resource** in the commerce-oversight group
(`frontend-implementation-plan.md` §10): a global registry of carrier integrations
(`manual`, plus future carrier adapters resolved via container binding `carrier.{code}`).
Full CRUD on `/shipping-providers` — no module prefix. Tenant-side activation, credentials and
per-tenant bindings are out of scope (tenant guard).

Source: `Modules/ShippingProvider/routes/admin-api.php`,
`App/Http/Controllers/Admin/ShippingProviderController.php`,
`App/resources/Admin/ShippingProvider/ShippingProviderResource.php`,
`App/Filters/ShippingProviderFilter.php`, `App/Http/Requests/Admin/ShippingProvider/*`,
`config/acl.php`, `documentation/modules/shipping-provider.md:170-172` (routes agree).

## Endpoints

Base: `/api/admin/v1` · group middleware `auth:admin-api` (`admin-api.php:6`) · permissions in the
controller constructor, per action (`ShippingProviderController.php:21-25`).

| Operation | Method | Path | Permission |
| --------- | ------ | ---- | ---------- |
| List      | `GET`    | `/shipping-providers`          | `shipping-providers.show`    |
| Create    | `POST`   | `/shipping-providers`          | `shipping-providers.create`  |
| Show      | `GET`    | `/shipping-providers/{id}`     | `shipping-providers.show`    |
| Update    | `PUT`    | `/shipping-providers/{id}`     | `shipping-providers.update`  |
| Delete    | `DELETE` | `/shipping-providers/{id}`     | `shipping-providers.destroy` |

ACL (`config/acl.php`): exactly those four keys. No toggle/activation endpoint exists on admin —
enable/credentials/activate/deactivate are tenant-surface actions.

## Response shape

`ShippingProviderResource`: `id`, `code` (unique string, e.g. `manual`), `name`, `status`
(plain 0/1 tinyint — **no enum class exists in this module**), `supports_labels` (0/1),
`supports_tracking` (0/1), `created_at`, `updated_at`. No money, no labels, no whenLoaded.

- List/show paginate with the standard `data` + `pagination` block; `per_page` default **10**
  (BaseController).
- **Write responses are message-only** (201/200 envelope with no model payload) — after
  store/update, refetch or optimistic-update the row; do not expect the created object back.
- Filters: whitelist `['search','supportsLabels','supportsTracking','dateRange']`
  (`:43-46`); `ShippingProviderFilter::status` exists but is **not whitelisted → silently
  ignored** — do not render a status filter. No `tenantId` concept: this is a global registry.

## Write payloads

`StoreShippingProviderRequest`: `code` (required, string, max 64, **globally unique**),
`name` (required, max 255), `status` (sometimes, int, `in:0,1`),
`supports_labels`/`supports_tracking` (sometimes, boolean).
`UpdateShippingProviderRequest`: same, all `sometimes`, `code` unique ignoring the route id.
**Everything is editable** — no immutable fields, no status machine.

## Constraints

1. **BLOCKER — index and show 500 on every call (SHIPPROV-OPEN-1).** The controller extends
   `BaseController` and does not override `indexWith`/`showWith`, so the base default
   `['tenant']` eager-load applies (`BaseController.php:55-58, 124-127`) — but
   `App\Models\ShippingProvider.php` deliberately defines **no `tenant()` relation** (it is a
   global registry; relations are `tenantBindings`, `rateQuotes`, `labels`). The
   `RelationNotFoundException` is caught by `handleIndex`/`handleShow`'s blanket
   `catch (Exception)` → 500 "Something went wrong". Backend fix: override both to `[]`.
2. **update/destroy on an unknown id → 500, not 404 (SHIPPROV-OPEN-2).** The repository's
   `updateOne`/`deleteOne` `findOrFail` inside try/catch returns `false`, so the service throws
   "Failed to update/delete" — a message `handleNotFoundException` does not recognise as
   not-found. The edit screen should treat a 500 from PUT/DELETE after a successful GET as
   "someone deleted it — refresh", never as a crash.
3. **Create duplicates surface as 500, not 422 (SHIPPROV-OPEN-3).** The `code` uniqueness rule
   lives on the FormRequest (`unique:`), so a *validated* duplicate is a 422 — but a race between
   validate and insert surfaces as the generic 500. Surface the 422 `errors.code` normally; do
   not pre-flight (it would race).
4. No enums are generated for this module (no `App/Enums` directory): `status` and the two
   `supports_*` flags are hand-written `0 | 1` unions in the feature model.
5. There is no `is_active` here — the column is `status` and the model deliberately does not use
   `HasActiveScope`, so deactivated providers still appear in lists (good for oversight; do not
   add an active-only toggle to the fetch).
6. `manual` is currently the only carrier implementation; `code` is free-form, so the UI must not
   enumerate carrier codes — render it as text.

## Feature shape

Standard four-route CRUD shape (`frontend-implementation-plan.md:661-667`) with
`unsavedChangesGuard` on the edit form, `ConfirmDialog` on delete, and 422 field mapping for
`code`/`name`. No tenant column, no tenant filter, no "All tenants" badge (global data).
