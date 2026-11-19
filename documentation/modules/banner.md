# Banner Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Tenant drafts with Storefront Design preview and publication, tenant-scoped destination pickers, schedule states, and scheduled guest delivery for homepage and product-side banners.

**Namespace**: `Modules\Banner`
**Guards**: `auth:admin-api`, `auth:tenant-api`, `auth:user-api`
**Route files**: `admin-api.php`, `tenant-api.php`, `user-api.php`, `vendor-api.php` (empty stub — see Vendor Surface note)
**Priority**: P2 — built in the promotions phase

## Responsibility

Manages tenant-scoped merchandising content. A banner carries translated copy,
optional desktop and mobile artwork, a link, a placement, and a publication
window. Pricing and Checkout determine whether the advertised offer applies.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `Banner` | `banners` | `tenant_id`, `image`, `mobile_image`, `link_url`, `link_target`, `placement` (int-backed enum), `sort_order`, `is_active`, `starts_at`, `ends_at` |
| `BannerTranslation` | `banner_translations` | `banner_id`, `locale`, `title`, `slug`, `subtitle`, `description` |

## Enums

| Enum | Backing Type | Cases |
|---|---|---|
| `BannerPlacement` | `int` | `HOMEPAGE_HERO = 1`, `HOMEPAGE_PROMO = 2`, `CATEGORY_TOP = 3`, `PRODUCT_PAGE_SIDE = 4`, `POPUP = 5`, `SIDEBAR_STICKY = 6` |

Standard helpers: `getValues()`, `getNames()`, `toArray()`, `isValidValue()`, `isValidName()`, `label()`.
Custom helpers retained: `values()`, `labels()`, `keys()`, `fromKey()`, `key()`.

## Services & Contracts

| Interface | Implementation |
|---|---|
| `BannerServiceInterface` | `BannerService` |

### Key Service Methods
- `createOne(array $data): Model` — Admin supplies body-sourced `tenant_id` (Principle I carve-out); scoped guards stamp from authenticated user.
- `updateOne(array $data, int $id): bool`
- `deleteOne(int $id): bool`
- `toggleIsActive(int $id): bool`
- `getActiveBanners(string $placement, int $tenantId): Collection` — evaluates eligibility for the resolved tenant at read time.

## ACL Permission Keys (`config/acl.php`)

```
banners.show
banners.create
banners.update
banners.destroy
```

### Tenant ACL (`config/tenant_acl.php`)

Same keys scoped under `tenant-acl`.

## API Endpoints

```
// Admin surface (auth:admin-api)
GET|POST         /api/admin/v1/banners
GET|PUT|DELETE   /api/admin/v1/banners/{banner}
PATCH            /api/admin/v1/banners/{banner}/toggle-is-active

// Tenant admin surface (auth:tenant-api)
GET|POST         /api/tenant/v1/banners
GET              /api/tenant/v1/banners/destinations
GET|PUT|DELETE   /api/tenant/v1/banners/{banner}
PATCH            /api/tenant/v1/banners/{banner}/toggle-is-active

// User surface — storefront (auth:user-api)
GET              /api/user/v1/banners/{placement}

// Guest and authenticated storefront composition
GET              /api/user/v1/storefront/home
GET              /api/user/v1/storefront/products/{slug}
```

The public Storefront routes resolve the tenant from storefront context and serve
`data.banners.homepage_hero`, `data.banners.homepage_promo`, and
`data.banners.product_page_side` on their respective pages. The authenticated
placement endpoint and the public routes share a banner representation with a
machine-key `placement`, translated copy, `alt_text`, `image_url`,
`mobile_image_url`, `link_url`, and `link_target`. The composed payload also
provides `url` as a compatibility alias for the destination. Alt text uses the
localized title. Desktop and mobile artwork can share one image, and a banner
with just a title can render as text.

Both composition responses include `banner_schedule.server_time` and
`banner_schedule.next_start_at`. The next start is the earliest upcoming
published start for the page's banner placements, or null. The response does
not include the future banner's copy, artwork, or destination. An open
storefront page refreshes published banners at the next reported start and
removes expired banners locally. Publishing a new schedule after a shopper
opened the page takes effect on that shopper's next storefront request.

For writes with files, use multipart fields such as `en[title]`, `ar[title]`,
`image`, and `mobile_image`. Send multipart updates as `POST` with `_method=PUT`,
or use JSON `PUT` with nested locale objects when changing fields only. The
tenant create form derives the workspace from authentication. A platform admin
selects the tenant on create. The banner's tenant stays fixed after creation.

### Draft, preview, and publish

The tenant dashboard saves banner changes with `draft: 1`. A new draft is
private. An edit to a published banner preserves the published copy, artwork,
destination, and schedule until publication. Each saved draft advances the
store's Design revision. In **Storefront Design**, a publisher can preview the
saved banner draft in a private storefront tab and publish the saved design and
banner changes together. Resetting appearance leaves banner drafts available.
A stale Design revision returns 409 and requires reloading the workspace.

Banner CRUD permissions allow staff to prepare drafts. The
`storefront.settings.manage` permission grants access to Design preview and
publish, immediate enable and pause, and deletion of published banners.
Legacy direct writes can still apply immediately when the tenant caller has
this permission and the record has no pending draft. The Admin surface retains
its moderation permissions. A draft-only record can be removed by a tenant
with `banners.destroy`.

Management responses return `schedule_state` and `has_unpublished_changes`.
`draft` means there is no published version. `scheduled`, `live`, and `ended`
reflect the published UTC window. `paused` means the published version is
disabled. A banner can have unpublished edits while it remains live.

### Destination picker

`GET /api/tenant/v1/banners/destinations` requires `banners.show`. Set
`type` to `product`, `category`, `page`, or `flash_sale`. Use `search` to
filter up to 25 selectable options, or `id` to resolve a saved option from the
tenant. Results contain `id`, `label`, and the storefront `url`. A foreign
or unavailable ID returns 404.

Send `destination_type` and `destination_id` to select a store record. Use
null for both fields and send `link_url` for a manual destination. Draft saves
validate changed destinations. An unavailable destination blocks publication of
an enabled pending banner with a current or future schedule. The storefront
resolves typed links at read time, so a destination that later becomes
unavailable leaves the banner without a clickable link.

### Active Banner Query

The storefront endpoint returns banners matching:
```sql
WHERE tenant_id = ? AND placement = ? AND is_active = 1
  AND (starts_at IS NULL OR starts_at <= NOW())
  AND (ends_at IS NULL OR ends_at >= NOW())
ORDER BY sort_order ASC, id ASC
```

## Placement Identifiers

| Key | Value | Buyer storefront |
|---|---|---|
| `homepage_hero` | 1 | Homepage hero |
| `homepage_promo` | 2 | Homepage promotional section |
| `category_top` | 3 | Reserved for category pages |
| `product_page_side` | 4 | Product details across the tenant storefront |
| `popup` | 5 | Reserved for popups |
| `sidebar_sticky` | 6 | Reserved for sticky sidebars |

The valid placements are defined by the `BannerPlacement` int-backed enum (6 cases).

## Scheduling and media

Storefront composition can reuse cached catalog and layout data. Banner
eligibility is resolved separately for each read, including configured
banner sections, so changes and schedule boundaries take effect on the next
storefront fetch. The HTTP responses carrying banners use `Cache-Control: private, no-store`.
A blank start allows immediate display when active. A blank end
leaves the banner eligible until it is disabled or removed. The dashboards
convert their local date/time input to UTC for storage.

When artwork is replaced, the banner keeps its previous file reference until
the new upload and database write succeed. A staged replacement retains any
artwork still used by the published version. Displaced files are cleaned up
after the transaction that removes their last reference commits.

## Tenant Isolation

- Every `Banner` record belongs to exactly one tenant (`tenant_id` FK → `tenants`, cascade on delete).
- Tenant writes use authenticated workspace context. Public reads use the Storefront tenant resolver.
- **Admin carve-out (Principle I exception):** Platform Admin is the one legitimate cross-tenant writer. On create, Admin supplies a validated `tenant_id` from the request body (`StoreBannerRequest` requires it). This is explicitly documented as a sanctioned exception to the "never from the request body" rule — not a tenant-isolation leak. On update, `tenant_id` is immutable (omitted from `UpdateBannerRequest`).
- Cross-tenant access on the Tenant/User surface returns **404, not 403** (anti-enumeration).

## Vendor Surface

`routes/vendor-api.php` is an empty stub. Vendor-sponsored banner slots are
deferred. See the `038-banner-audit` entry below for the tenant-resolution fix.

## Database Tables

### `banners`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `image` | varchar | nullable |
| `mobile_image` | varchar | nullable |
| `link_url` | varchar | nullable |
| `link_target` | varchar | default `_self` |
| `destination_type` | tinyint unsigned | nullable, typed storefront destination |
| `destination_id` | bigint unsigned | nullable, ID within the selected type and tenant |
| `placement` | tinyint unsigned | int-backed `BannerPlacement` enum (1–6), default `1` |
| `sort_order` | integer | default `1` |
| `is_active` | tinyint unsigned | default `1` |
| `is_published` | tinyint unsigned | default `1` for existing rows and immediate writes |
| `published_snapshot` | json | saved published values while an edit is pending |
| `starts_at` | timestamp | nullable |
| `ends_at` | timestamp | nullable |
| `created_by_id` | bigint unsigned | nullable (nullableMorphs) |
| `created_by_type` | varchar | nullable (nullableMorphs) |
| `updated_by_id` | bigint unsigned | nullable (nullableMorphs) |
| `updated_by_type` | varchar | nullable (nullableMorphs) |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id, placement, is_active)`, `INDEX(tenant_id)`

---

### `banner_translations`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `banner_id` | bigint unsigned | FK → banners, cascade |
| `locale` | varchar(10) | index |
| `title` | varchar | — |
| `slug` | varchar | — |
| `subtitle` | varchar | nullable |
| `description` | varchar | nullable |

Unique: `(banner_id, locale)`

## Dependencies

`Core`, `Tenant`, `BaseModule`

---

## Banner — Business Feature Brief

### Problem & outcome

Store teams can manage scheduled homepage and product-page promotions without a deploy.

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Platform Admin | `auth:admin-api` | Full Banner CRUD across all tenants (body-sourced `tenant_id`) | Cross-tenant (platform-wide) |
| Tenant Admin | `auth:tenant-api` | Banner CRUD, placement assignment, scheduling, toggle | Own tenant |
| Shopper | Public Storefront or `auth:user-api` | Read active, schedule-eligible banners | Resolved storefront tenant |
| Vendor Admin | `vendor-api` | Vendor-sponsored banners are deferred | N/A |

Homepage and product-side banners show localized copy and responsive artwork
while eligible. The shopper can open the configured destination when available.

### Banner performance

The tenant dashboard links **Banner performance** from **Banners** and
**Insights** for staff with `reports.show`. Enable optional shopping
measurement in **Storefront Settings** to offer the choice to shoppers. The
updated notice covers banner impressions and clicks. Existing enabled stores
require a fresh shopper choice when the notice version changes.

The storefront measures published banners in the homepage hero, homepage
promotions, and product sidebar. A rendered banner contributes one impression
when it intersects the viewport in a visible tab with an active grant. An
activation of its destination contributes at most one click per measured
display. A visible activation arriving before the impression request creates
both counts for the same display. Private Design previews contribute no data.

The report shows totals by placement and groups each banner by its placement
at the time of impression. CTR divides clicked impressions by impressions.
An impression and its later click belong to the impression's UTC day. Rows
with zero impressions have no CTR. Deleted banners retain their measured
counts until source expiry and display by ID. Reports exclude test journeys
and use retained data from shoppers who opted in. Collection starts with new
observations after rollout.

Vendor-sponsored banner slots and buyer rendering for category-top, popup, and
sticky placements remain deferred.

## Release browser verification

The following checks ran in Chrome on local builds with isolated test stores
and real API requests on 19 November 2026.

| Phase | Observed in the browser |
|---|---|
| 1 · Scheduled delivery | Tenant staff created a banner with a start, an end, and a `/shop` destination. A signed-out storefront excluded it before the start, showed it during the schedule, opened `/shop` on click, and excluded it after expiry. |
| 1 · Open-page schedule | With a schedule already published, signed-out Home and Product tabs both loaded before the start, displayed their banners when the window opened, and removed them at expiry. Both tabs kept the same browser document throughout. |
| 2 · Drafts and destinations | Tenant staff selected a storefront product, saved a private draft, previewed it in Storefront Design, and published it. The guest response and page excluded the draft. After publish, the guest link opened the selected product. |
| 2 · Announcements | A Home-only announcement appeared on Home, stayed hidden on Shop, and disappeared at expiry while the original Home page stayed open. |
| 3 · Consent and CTR | Clicking a visible hero before consent sent zero events. After consent, the hero recorded one impression. A promo recorded its impression after being scrolled into view. Two hero clicks opened the destination twice and counted once. The report displayed 100% for the hero and its placement, 0% for the promo and its placement, and 50% overall from two impressions and one click. |

For rollout, apply the Banner and Storefront migrations with the backend.
Use matching dashboard and storefront builds for the private Design preview.
Configure the trusted preview origins for each storefront. The measurement
notice migration requires a fresh shopper opt-in in stores where measurement
is enabled. Banner reporting starts with newly recorded activity.

Broken images, unavailable destinations, and disclosure for sponsored placements remain operational concerns.

---

## Audit History

### `038-banner-audit` (merged)

Compliance audit — 5 requirements (REQ-038-001..005).

| REQ | Priority | Finding | Resolution |
|---|---|---|---|
| REQ-038-001 | Critical (latent) | `resolvedTenantId()` in Service and User Controller fell back to `vendor-api` guard reading nonexistent `VendorAdmin.tenant_id` | Removed `vendor-api` from both loops; empty `vendor-api.php` stub retained (FlashSale pattern) |
| REQ-038-002 | High | Admin body-sourced `tenant_id` had no documented Principle I exception | Added code comments in Service, StoreBannerRequest, UpdateBannerRequest; documented in module doc |
| REQ-038-003 | High | Documentation claimed "Scaffolded — stubs"; module fully implemented | Rewrote `banner.md` to match reality |
| REQ-038-004 | Medium | `BannerPlacement` missing standard enum helpers | Added `getValues`, `getNames`, `toArray`, `isValidValue`, `isValidName` alongside existing custom methods |
| REQ-038-005 | Medium | Zero test coverage; no `phpunit.xml` suite | 5 test files written; `Banner` testsuite registered |

Tests written but not executed (human direction). No repository interfaces added. No schema changes. No new packages.

### Post-audit review pass

A follow-up review of the merged audit closed five correctness gaps found by reading the code against the response envelope and the platform's 404 convention:

| Area | Gap | Resolution |
|---|---|---|
| Storefront 404 | `showByPlacement()` decided 404-vs-500 by substring-matching the exception message (`'not found'` / `'placement'`), so an unknown placement returned **500** under the `ar` locale | Placement key is now resolved via `BannerPlacement::fromKey()` before the call; unknown keys return 404 structurally. `abort(401)` from tenant resolution is no longer swallowed by the catch |
| Tenant 404 | `requireTenantOwnership()` threw `__('basemodule::app.not-found')` and relied on the same substring match — cross-tenant access returned **500** under `ar`, weakening the anti-enumeration guarantee | Replaced with `guardTenantOwnership()`, which returns a 404 `JsonResponse` directly. Missing and foreign records are indistinguishable, in every locale |
| Missing-record writes | `updateOne()` / `deleteOne()` / `toggleIsActive()` on a nonexistent id surfaced the repository's generic failure (or `ModelNotFoundException`) as **500** instead of 404 | All three resolve the record through `findOneById()` first, which raises the standard not-found exception. This also removes the extra post-write lookup in `toggleIsActive()` |
| Filter | `BannerFilter::placement()` matched an unknown key by comparing an unsigned column against `-1` | Uses a literal false predicate (`whereRaw('1 = 0')`) |
| Tests | Assertions read `json('data')` where the envelope nests the collection under `data.data`; the Admin store test asserted a `data.id` that `messageResponse()` never returns; two Tenant update payloads omitted the required `placement` and would have failed validation (422) before reaching the assertion under test | Assertions corrected against the real envelope and FormRequest rules; added coverage for storefront cache invalidation on create/delete/toggle, Admin 404 on update/toggle of a missing id, and a module-wide check that no `Modules/Banner/App` file references the `vendor-api` guard |

Behavior is unchanged for every request that already succeeded; only error-path status codes and locale robustness improved. Still not executed — tests remain written-only per standing direction.

## Tenancy Ownership (Feature 077)

Banners are `T`; banner translations are `P→T`.
