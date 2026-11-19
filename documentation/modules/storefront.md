# Storefront Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Implemented — the public composition/BFF layer (home/PDP/PLP) + storefront-wide settings + maintenance mode + default-page provisioning are live (spec `073-storefront`, 2026-08-07). CMS (043) is canonical for pages/menus/content-blocks — Storefront's own page/menu tables were duplicate scaffold and have been dropped; this module consumes CMS instead. See the [Module Status Matrix](../README.md#module-status-matrix).

**Namespace**: `Modules\Storefront`
**Guards**: `auth:admin-api`, `auth:tenant-api`, public
**Route files**: `admin-api.php`, `tenant-api.php`
**Priority**: P1 — needed for custom pages (Terms, Privacy, About) from launch

## Responsibility

Provides CMS capabilities for tenant storefronts: custom static pages,
navigation menus (header/footer), storefront-wide settings (announcement bar,
maintenance mode, social links), and global display configuration.
This module is the backend for what headless frontends render as non-catalog pages.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `StorefrontPage` | `storefront_pages` | `tenant_id`, `slug`, `template` (blank\|about\|contact\|terms\|policy), `sort_order`, `is_published` |
| `StorefrontPageTranslation` | `storefront_page_translations` | `page_id`, `locale`, `title`, `content` (longtext), `meta_title`, `meta_description` |
| `StorefrontMenu` | `storefront_menus` | `tenant_id`, `handle` (main-menu\|footer-menu\|mobile-menu), `name` |
| `StorefrontMenuItem` | `storefront_menu_items` | `menu_id`, `parent_id`, `label`, `url`, `target` (_self\|_blank), `sort_order`, `is_active` |
| `StorefrontSetting` | `storefront_settings` | `tenant_id`, `announcement_bar_enabled`, `announcement_bar_text`, `announcement_bar_url`, `maintenance_mode`, `maintenance_message`, `cookie_consent_enabled`, `footer_copyright_text`, `social_links` (json), `custom_css`, `favicon`, `logo`, `og_default_image` |

## Services & Contracts

| Interface | Implementation |
|---|---|
| `StorefrontServiceInterface` | `StorefrontService` |

## Storefront design

Tenant staff with `storefront.settings.manage` can open **Storefront → Design** to set the display name, an HTTPS logo URL, English and Arabic hero text and CTA labels, and the Noir and Ivory background, text, accent and accent text colors. The hero links and product cards use their existing destinations and catalog data. Blank fields inherit the [captured defaults](../planning/29-storefront-design-baseline.md), including the existing storefront settings logo where configured.

Save creates a private draft. Preview opens the tenant storefront in a separate tab and displays that draft in memory for the current tab. The editor and storefront verify the browser origins and the resolved tenant before exchanging the draft. Publish requires at least 4.5:1 contrast for the text against the background and the accent text against the accent in each palette. Clear an individual field to inherit its value or use Reset to clear the whole draft. Preview the result and publish it to apply the reset to the storefront. Existing brand assets, settings and CMS records remain available to the inheritance path.

Configure `STOREFRONT_PREVIEW_ORIGINS` as a JSON object mapping each tenant ID to its trusted HTTPS storefront origin. Preview requires the matching tenant-dashboard origin and browser popup support. Local and testing environments can use HTTP loopback and localhost subdomains. Both frontends and the design migration must be deployed together to enable the workflow.

The editor also provides English and Arabic headings and introductions for catalog, product, vendor, editorial, cart, checkout, tracking, account, sign-in and recovery, maintenance and missing-page templates. These fields add tenant copy around the existing route contents. Product names, totals, legal invoice fields and fulfillment details come from their existing records. Homepage controls cover visibility and the fixed editorial copy for chapters, the ribbon, brand wall, quote and story. Choose **Inherit** to use the bundled section behavior. **Hide** removes the section, including its fallback content.

The revision endpoints accept optional `templates` (template key to `en`/`ar` maps of `heading` and `description`), `sections` (homepage section key to boolean), and `chrome` (`favicon_url` and `share_image_url` as HTTPS URLs). Clear a field to inherit it. Preview can open the homepage and approved public routes such as Shop. The storefront exposes published presentation at `GET /api/user/v1/storefront/design`. This read remains available on the maintenance screen so its copy can render, while maintenance still blocks normal browsing and shopping. Homepage share metadata can inherit the published image. Entity pages retain product- or CMS-specific metadata.

## Maintenance Mode

When `storefront_settings.maintenance_mode = true`:
- `MaintenanceModeMiddleware` on all unauthenticated storefront routes in `user-api.php` returns 503
- Tenant admin API remains accessible
- Platform admin always accessible

## ACL Permission Keys (`config/acl.php`)

```
storefront.pages.manage
storefront.menus.manage
storefront.settings.manage
```

## API Endpoints

`GET /api/user/v1/storefront/purchase-availability` returns
`data: {new_purchases_available: boolean}` to guests and signed-in buyers. It uses
the resolved store, returns 404 for an unresolved store and sends `Cache-Control:
private, no-store`. The flag describes whether the store can start a new sale
under its current service entitlement. Individual product, inventory and payment
rules still apply. When the flag is false, buyers can continue browsing and
servicing existing purchases.

```
// Tenant admin
GET|POST         /api/tenant/storefront/pages
GET|PUT|DELETE   /api/tenant/storefront/pages/{page}
GET|PUT          /api/tenant/storefront/settings
GET|POST         /api/tenant/storefront/menus
GET|PUT|DELETE   /api/tenant/storefront/menus/{menu}
POST             /api/tenant/storefront/menus/{menu}/items
PUT|DELETE       /api/tenant/storefront/menus/{menu}/items/{item}
PUT              /api/tenant/storefront/menus/{menu}/items/reorder

// Public (storefront, no auth)
GET              /api/user/pages/{slug}
GET              /api/user/menus/{handle}
GET              /api/user/storefront/settings
```

The home layout editor searches active categories at
`GET /api/tenant/v1/storefront/home-config/categories`. It uses the
`storefront.home.manage` permission and returns paginated ID and name options
from the acting tenant. The layout saves the selected category ID.

### Buyer prices

Public storefront composition, price filters, sorting, and structured data
use catalog prices. The browser requests a private display quote for the
selected option and quantity on product pages and uses a batch at quantity
one on listing pages. The buyer session and payable currency determine which
price applies. An alternate display currency is an estimate. The cart
continues to show the amount payable in its currency.

See the [display quote contract](../api-reference.md#pricing-price-quote-preview).

### Storefront banners

Guests and signed-in shoppers receive scheduled banners for the resolved tenant.
`GET /api/user/v1/storefront/home` includes `data.banners.homepage_hero` and
`data.banners.homepage_promo`. `GET /api/user/v1/storefront/products/{slug}`
includes `data.banners.product_page_side`. Home `banner_placement` sections and
the top-level banner slots use the same public fields and eligibility rules.
The homepage uses its editorial hero as a fallback when the hero slot is empty.
See [Banner scheduling and placement](banner.md#scheduling-and-media).

The Design editor includes saved banner drafts in the private preview and
publishes them with the saved appearance under the same revision. Merchants
can preview a product-side banner by selecting **Product** and entering a
published product's slug. Draft banner data travels through the authenticated
editor and the existing preview-tab handshake.

### Announcement targeting and expiry

In **Storefront Settings**, choose the pages for the announcement strip and
optionally set when it ends. The tenant settings API accepts
`announcement_bar_pages` with page keys `home`, `shop`, `product`, `flash`,
`content`, `cart`, and `checkout`. An empty selection shows the strip
wherever the storefront normally mounts it. Set `announcement_bar_expires_at`
to an ISO 8601 instant or null to leave it running.

The guest `announcement_bar` payload includes `pages` and `expires_at`.
The storefront updates visibility on navigation and hides the strip when it
expires on an open page. Public reads suppress expired copy and links even
when the rest of the homepage is cached. Existing announcements keep their
all-pages, open-ended behavior.

## Database Tables

### `storefront_pages`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `slug` | varchar | — |
| `template` | enum(blank, about, contact, terms, policy) | default `blank` |
| `is_published` | tinyint unsigned | default `0` |
| `sort_order` | integer unsigned | default `0` |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Unique: `(tenant_id, slug)`. Indexes: `INDEX(tenant_id, is_published)`

---

### `storefront_page_translations`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `storefront_page_id` | bigint unsigned | FK → storefront_pages, cascade |
| `locale` | varchar(10) | indexed |
| `title` | varchar | — |
| `content` | longtext | nullable |
| `meta_title` | varchar | nullable |
| `meta_description` | text | nullable |

Unique: `(storefront_page_id, locale)`

---

### `storefront_menus`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `handle` | varchar | — |
| `name` | varchar | — |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Unique: `(tenant_id, handle)`. Indexes: `INDEX(tenant_id)`

---

### `storefront_menu_items`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `storefront_menu_id` | bigint unsigned | FK → storefront_menus, cascade |
| `parent_id` | bigint unsigned | nullable; self-referencing |
| `label` | varchar | — |
| `url` | varchar | nullable |
| `target` | enum(_self, _blank) | default `_self` |
| `sort_order` | integer unsigned | default `0` |
| `is_active` | tinyint unsigned | default `1` |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(storefront_menu_id)`, `INDEX(parent_id)`

---

### `storefront_settings`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | unique; FK → tenants, cascade |
| `announcement_bar_enabled` | tinyint unsigned | default `0` |
| `announcement_bar_text` | varchar | nullable |
| `announcement_bar_url` | varchar | nullable |
| `announcement_bar_page_mask` | tinyint unsigned | page-group flags, `0` means all pages |
| `announcement_bar_expires_at` | datetime | nullable UTC expiry |
| `maintenance_mode` | tinyint unsigned | default `0` |
| `maintenance_message` | text | nullable |
| `cookie_consent_enabled` | tinyint unsigned | default `0` |
| `footer_copyright_text` | varchar | nullable |
| `social_links` | json | Nullable map of profile names to HTTP or HTTPS URLs, each at most 2048 characters |
| `custom_css` | longtext | Historical value for platform-admin inspection |
| `favicon` | varchar | Nullable HTTPS image URL, with legacy storage keys resolved on reads |
| `logo` | varchar | Nullable HTTPS image URL, with legacy storage keys resolved on reads |
| `og_default_image` | varchar | Historical value for platform-admin inspection |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Unique: `(tenant_id)`

The tenant editor controls the announcement bar and its link, the header
logo, the browser tab icon, the footer text and social links, the cookie notice,
and the maintenance page message. Announcement links accept storefront paths
such as `/shop` and full HTTP or HTTPS URLs. Saving settings invalidates the
affected tenant's cached storefront responses. Omitted branding fields keep
their saved assets. An explicit `null` clears the asset.

---

## Pre-seeded Page Templates for New Tenants

On tenant provisioning, seed default pages:
- `about` — About Us (empty content)
- `terms` — Terms & Conditions (empty content)
- `privacy` — Privacy Policy (empty content)
- `contact` — Contact page pointing to contact form

Tenant admin fills in the content.

## Dependencies

`Core`, `Tenant`

---

## Storefront — Business Feature Brief

### Problem & outcome

The public Storefront API resolves the tenant and assembles catalog, CMS,
banner, and SEO data. Catalog and layout fragments are cacheable per tenant,
locale, and currency. Scheduled banners are resolved separately on each read.

### Primary actors & permissions

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Guest / User | public / `auth:user-api` | Browse everything published | One resolved tenant |
| Tenant Admin | `auth:tenant-api` | Configure home layout, featured collections | Own tenant |
| Vendor Admin | — | None directly (vendor pages Phase 2) | — |

### User stories (MVP)

- As a **buyer**, I want product detail pages composing variants, prices, stock badges, reviews summary, and related items in one response, so that pages render in one round trip.
  - Acceptance: only published/active/approved-vendor content ever serialized; `tenant_id` never appears in payloads.
- As a **tenant admin**, I want a configurable home page (hero banners, featured categories/products), so that merchandising doesn't need deploys.

### Marketplace scenarios

Multi-vendor: product cards may show vendor display name; vendor suspension purges cached pages containing their products (event-driven invalidation). Vendor on multiple tenants: no cross-tenant bleed in any composed payload.

### KPIs / risks / open decisions

KPIs: p95 latency, cache hit rate, LCP-relevant payload size. Risks: cache stampede on flash-sale start (pre-warm), locale/currency cache-key explosion (bounded variants). Open: SSR/edge caching strategy; vendor microstore pages in Phase 2 or 3?

## Tenancy Ownership (Feature 077)

Storefront settings are `T` and share the canonical storefront tenant resolver.

### Catalog options, display currency and stock alerts

The public facets endpoint counts distinct matching products for each active attribute option and reports minimum rating counts and price bounds. The buyer can combine a rating, option, category, seller or stock filter. Stock uses on-hand less reserved at the active default checkout location. Display prices use decimal arithmetic and the stored units-per-USD rates relative to the cart base currency. The product response identifies its display currency. Checkout continues to price its own cart.

A signed-in buyer may subscribe to an unavailable variant. Every five minutes the scheduler dispatches a per-tenant job on the maintenance queue. It checks active public variants and current inventory, writes the localized notification to the requesting buyer's inbox and consumes the watch. Repeated subscription and delivery attempts are safe. An inactive buyer or unpublished variant receives no message.

## Platform storefront directory, reviewed offers and customer summaries (18 November 2026)

These endpoints belong to the separate CartJoin Platform frontend, not a tenant shop. No existing tenant storefront composition endpoint becomes a global catalog.

### Publication decisions

A store starts private. Authorized tenant staff (`discovery.manage`) opt in with an HTTPS storefront origin and separately select each product. Authorized platform reviewers (`discovery.review`) independently approve or reject both the store/domain request and each selected offer. Vendor products additionally require explicit consent from the vendor (`vendor.discovery.manage`) in the same approved workspace. Approval elsewhere never grants publication here. Withdrawing discovery consent changes no orders, vendor participation, wallets or checkout ownership.

Every decision requires a reason and the viewed request revision. Offer decisions additionally require the current source fingerprint supplied by the protected queue. A changed request or source returns409; the reviewer must refresh and inspect the current version. Append-only `discovery_reviews` retains the decision, reason, reviewer and source hash. Changed origin or renewed merchant opt-in returns the store to pending review. Changed product name, image, slug, vendor, product-review revision or variant price/active state invalidates the prior offer fingerprint. A fresh review is required before it can reappear.

### Public allowlist and immediate removal

`GET /api/platform/v1/discovery/stores?after=<cursor>` returns `{stores,next_cursor}`. Each entry has a stable string `reference` identifying the directory publication, available English and Arabic names under `name`, and the approved HTTPS storefront origin under `shop_url`. A store can appear before it features any products. Each request checks current store consent, platform approval, tenant activity, maintenance and sales eligibility. The directory reads up to 24 candidate stores per page and sends `Cache-Control: no-store`. Follow its own `next_cursor` until null, including when an eligibility change leaves a page empty. The offers feed has a separate cursor.

`GET /api/platform/v1/discovery?after=<cursor>` returns `{offers,next_cursor}`. A public offer contains only a public reference, English/Arabic product/store/seller display names, public image, approved shop origin and encoded product path. It deliberately omits all prices/currencies because tenant checkout pricing may include price lists and promotions. The shopper checks the actual price inside the chosen shop. No private stock quantity, cost, user data, vendor document, settlement or operational note is projected.

Each response rechecks opt-in, independent approval, active tenant, maintenance, billing sales entitlement, public catalog publication, approved active vendor/workspace, vendor consent, current source fingerprint and available stock at the checkout location. The stored public projection must exactly match the eligible fresh public data. Stale/revoked records are hidden immediately, even when workers are delayed. Responses use `Cache-Control: no-store`.

### Reconciliation operations

The scheduler enqueues `SweepDiscoveryIndex` every minute on `maintenance`. The explicitly central job clears inactive-store public projections and dispatches `ReconcileDiscovery` for each participating active tenant. Child jobs initialize tenant context, lock each offer, revalidate the current source and replace/remove its public payload idempotently. Retries are bounded to3 with30-second backoff; the next scheduled sweep also reconciles missed/failed work. Consent withdrawal clears affected payloads immediately. This is a nominal one-minute scheduling interval, not a guaranteed latency while a worker is stopped.

Operators inspect queue failures together with `synced_at`/`sync_error` in the review queue. `not_eligible` means recheck consent, source changes, approvals, publication, stock, tenant/maintenance and billing. `tenant_inactive` records a sweep removal. Start the scheduler and `maintenance` worker; inspect failures and refresh after fixing the underlying cause. Never bypass eligibility to make an old projection visible. Public live guards remain in force during any retry or outage.

### API surfaces

| Guard | Method/path | Contract |
|---|---|---|
| Public | GET `/api/platform/v1/discovery/stores` | Store directory with its own cursor `after`, checked on each read |
| Public | GET `/api/platform/v1/discovery` | Cursor `after`, up to24 public candidates, fresh filtering and `next_cursor` |
| Tenant | GET `/api/tenant/v1/discovery?page=1` | Own store choice and paginated selected offers |
| Tenant | GET `/api/tenant/v1/discovery/catalog?search=&page=1` | Own product picker only, localized names and server pagination |
| Tenant | PUT `/api/tenant/v1/discovery/store` | `opted_in`, optional `storefront_url`; HTTPS origin required before opting in |
| Tenant | PUT `/api/tenant/v1/discovery/offers/{product}` | `opted_in`; cross-tenant product404 |
| Vendor | GET `/api/vendor/v1/discovery?page=1` | Own approved workspace consent and own selected offers |
| Vendor | PUT `/api/vendor/v1/discovery/consent` | `opted_in`; authenticated vendor and validated `X-Tenant-ID`, no body scope |
| Admin | GET `/api/admin/v1/discovery?page=1` | Paginated store/offer review queues, source hashes and sync diagnostics |
| Admin | PUT `/api/admin/v1/discovery/stores/{tenant}` | `approved`, `revision`, `notes`10–2000 chars |
| Admin | PUT `/api/admin/v1/discovery/stores/{tenant}/offers/{product}` | Above plus current `source_hash`64hex |
| Customer | GET `/api/platform/v1/customer/purchases?page=1` | Authenticated owner-only order summaries across shops |

For an approved HTTPS store, the private purchase summary includes `invoice_id` when the invoice belongs to the same buyer and store. A null value marks a purchase without an accessible invoice. Platform links open the owned store invoice with the selected language. The storefront checks access again on arrival.

All routes use the standard response envelope. Public discovery and customer platform routes are explicitly registered central boundaries; ordinary tenant/shop routes retain tenancy resolution. Tenant/vendor request bodies prohibit `tenant_id`. Admin target tenant is an explicitly permissioned route parameter; changing it never changes a tenant actor's context.

### Customer-only purchase overview

A central customer session can view only orders with its own `user_id`; non-guest purchases are included regardless of signup-origin attribution, tenant directory consent or current tenant public/active status. The allowlist is reference, localized store name, order/payment/shipping state, original purchase payable total/currency and placement date. The API exposes no private internal IDs, address snapshot, notes, token, provider evidence, documents, financial balance or unrelated buyer. Local store restrictions are not account-global restrictions. Globally inactive/blocked/deleted customers are rejected. The response is `private, no-store`; pagination is bounded20 per page. Guest orders are not silently merged by matching contact text.

The overview is informational. Fulfillment, support, returns, invoices and balances continue through the owning store's authorized servicing flow. No cross-tenant checkout, pooled balance, silent browser SSO or automated legacy account merge is introduced.

Verification: `Modules/Storefront/Tests/Feature/DiscoveryTest.php` covers independent approvals, price/material-source invalidation, source-bound review conflicts, immediate stock/maintenance/suspension/opt-out removal, tenant404/body validation/permissions, per-workspace vendor consent, queue replay/removal and owner-only summaries across inactive shops. Platform and three operator dashboards provide English/Arabic discovery screens. Live deployment and provider/commercial acceptance stay separate.

### Local handoff acceptance policy

Production publication requires HTTPS public store origins. `DiscoveryOrigin` is used both for submitted choices and every persisted public-read candidate. Exact `localhost`, `127.0.0.1` and IPv6 loopback origins may use HTTP only when the application environment is `local` or `testing`; production rejects them even if an old approved projection exists. User information, non-root paths, queries and fragments are rejected. Localhost lookalikes and noncanonical numeric/private/reserved addresses do not gain the local exception.

The separate platform uses the actual tenant-shop route `/product/{slug}?lang=en|ar` and `/?lang=en|ar`, rather than inventing a locale path prefix. Language selection is a hint to the store, never an identity/token handoff. Local acceptance used the same preview SQLite data and approved loopback shop origin; the separately deployed site's data and live release gates remain separate.

The public JSON projection comparison recursively normalizes object-key order while retaining strict scalar values, so MySQL native JSON key ordering cannot hide a valid offer or excuse changed payload values.

## Optional retained shopping measurement — 19 November 2026

The tenant storefront has a separate optional measurement boundary. It is disabled by default. The existing global browser preference, recently-viewed session header and marketing consent do not grant it. `storefront.settings.manage` permits tenant staff to GET/PUT `/api/tenant/v1/storefront/measurement/policy`; PUT requires `enabled` and the current integer `expected_version`. A real change increments the server version and immediately invalidates older capabilities.

Public `/api/user/v1/storefront/measurement` routes are tenant-context resolved and return private/no-store responses:

- `GET policy`: opaque store `scope_key`, enabled state, integer `notice_version`, bilingual notice and `journey_seconds=86400`. It creates no browser/customer identity.
- `POST journeys` with `notice_version`: records an optional choice and returns a random expiring capability once; its digest alone is retained. A valid existing `X-Shopping-Journey` reuses its original expiry. Disabled policy/version mismatch returns 409 with `data.code` and the fresh policy.
- `GET journeys/current`: choice/status and original times, never the token. Wrong-store or unknown tokens are generic missing.
- `DELETE journeys/current`: immediately revokes a matching store capability; missing tokens remain generic off. Withdrawal remains available during maintenance.
- `POST product-views/{product}` with a UUID `event_id`: requires the admitted capability and rechecks current published product/store/seller eligibility. It records a browser-reported observation, not verified human attention. Duplicate events are immutable; a conflicting reused key is refused.
- `POST banner-events/{banner}` with a UUID `view_id`, a machine-key `placement`, and `event` set to `impression` or `click`: uses the same capability and rechecks current published banner eligibility in the resolved store. Banner collection requires a grant issued under the updated notice, which rotates enabled stores' policy versions. The storefront measures viewport intersections in a visible tab and destination activations outside Design previews. Each display has one impression and at most one click, with a separate limit of 100 impressions per journey. The server retains the hashed display ID, banner ID, placement and UTC times. [Banner reporting](banner.md#banner-performance)

A journey lasts 24 hours from server admission, with at most 200 retained events. Facts retain server sequence and microsecond observation times. Test markers are monotonic and timestamped so a later marker cannot rewrite a previous observation cutoff. An unmarked browser observation is not proof of genuine purchasing. No raw bearer, IP address, user agent, full URL, contact or browser fingerprint is retained in this feature.

Cart owns positive actual quantity-addition hooks; Quote/GET/recalculation/tender/removal and derived merge/reorder are not additions. Invoice owns validated submission attempts and one true transaction-bound invoice placement receipt. Gateway failure after placement does not erase that placement and does not prove payment. Reports derives the funded stage from retained Payment-owned evidence. There is no historical view backfill, reconstructed abandonment or attributed revenue.

Anonymous journeys bind to a principal only through a real owner operation. Guest-to-account continuity requires the validated guest capability and the actual merge/verified claim producer. Account switching cannot retarget an established journey. Current policy, expiry, revocation and owner context are rechecked under tenant-first locks for every write, including an earlier cached request context. Optional ordinary storage failures roll back only the measurement savepoint and disable collection for that request. Engine-aborted parent transactions are rethrown through the shared transaction guard for bounded whole-commerce retry, never silently continued.

`ShoppingFunnelReadInterface` exposes bounded admitted journeys and immutable observations to queued Reports work. Vendor projection filters frozen seller participation before pagination and returns only that seller's facts and child-order links. Historical reads preserve pre-withdrawal observations; `collection_ends_at` uses the original expiry, withdrawal, policy supersession or account invalidation known at the cutoff. Future changes are not applied retroactively. Event-budget clipping, rollout and source retention boundaries remain explicit coverage. No customer identifiers or raw capabilities are returned to the report consumer.

`CleanShoppingMeasurementFacts` runs on the maintenance queue every five minutes, deleting at most 200 expired admissions and their owned funnel events, banner impressions and bindings per run. The read boundary excludes sources older than 180 UTC calendar days even before cleanup catches up. Policy rollout/version metadata remains available for coverage. Reports snapshots/export use their own authorization, history and retention rules.
