# Seo Module — Implementation

> **Status**: Draft (revised 2026-08-07)
> **Spec Type**: IMPLEMENT
> **Phase**: Discovery, Growth, Storefront (Tier 10, per `specs/SPEC-KIT-BACKLOG.md`)
> **Feature ID**: 072
> **Module**: `Modules/Seo/`

## Overview

Seo provides the SEO infrastructure every tenant storefront needs: XML
sitemap generation, robots.txt customization, 301/302 redirect management,
canonical URLs, Open Graph tags, and JSON-LD structured data — a launch
requirement, needed from day one.

## Problem / Current State

`Modules/Seo/` has real `SeoRedirect`/`SeoMetaOverride` models with both
migrations matching the doc's schema shape, plus filters — but zero
Contracts/Services/Repositories/ACL. The doc's own main section is
explicit: "Guards": `admin-api`, `tenant-api`, public; "Route files":
`admin-api.php`, `tenant-api.php` only — no `vendor-api.php`, no
`user-api.php`. A stray User-guard `apiResource` stub exists despite this
(removed, matching the session's established pattern); `vendor-api.php` is
already correctly empty.

**Resolving a real tension between the doc's two sections.** The separate
"Business Feature Brief" section's Actors table lists Vendor Admin as a
capability ("product-level meta on own products, tenant may restrict") —
but its own "Open decisions" section explicitly asks "are vendor meta edits
moderated?" as unresolved, and the more structural, concrete main-section
"Guards"/"Route files" declaration doesn't include `vendor-api` at all.
This spec resolves toward **not** building a Vendor surface in this MVP —
Tenant Admin manages all meta (including for vendor-owned products) for
now; vendor self-service meta editing is deferred until that open decision
is explicitly answered.

**Confirmed real schema gaps.** (a) The doc lists 6 specific `tenant_settings`
columns (`seo_google_analytics_id`, `seo_google_tag_manager_id`,
`seo_facebook_pixel_id`, `seo_robots_custom`,
`seo_noindex_out_of_stock`, `seo_sitemap_change_frequency`) — none exist
anywhere in `Tenant`'s `tenant_settings` migration (confirmed via search).
This spec adds all 6 via a new migration. (b) The existing
`seo_meta_overrides` migration declares `entity_type` as a database-native
`enum('product','category','page','brand')` column, which **directly
violates Constitution Principle III** ("Persist every enum/closed-set
field as a `tinyInteger` … Do not use database-native `enum` columns.").
This spec rewrites that migration **in place** (the module is scaffolded,
not shipped — there is no data-migration concern) to `unsignedTinyInteger`
+ a new `SeoEntityType` int-backed enum.

**Cross-module data realities (confirmed 2026-08-07 by reading the
dependency modules directly):**

- **Tenant slug is a translated attribute, not a column.** `slug` lives in
  `tenant_translations`; the base `tenants` table has only `code` (stable,
  unique, non-translated). The sitemap directory path therefore keys on
  `tenant.code`, **not** on the doc's literal `{tenant_slug}` placeholder —
  `{tenant_slug}` is locale-dependent and unusable as a deterministic
  storage key.
- **Vendor suspension is per-(tenant,vendor) pivot state, not a flag on
  `vendors`.** `Vendor` itself has only a global `is_active`; the
  "vendor-suspended products" exclusion required by the doc keys off
  `tenant_vendors.status = SUSPENDED` (the `TenantVendorStatus` enum's
  value `3`) for the product's `vendor_id` + the sitemap's `tenant_id`.
- **Product price and active-state are not on `products`.** Price lives on
  `product_variants.price` (decimal:2); "published" is the Product model's
  `scopePublished()` (`status = ACTIVE`, `published_at` set). JSON-LD
  `offers.price` therefore sources from the min active variant price;
  sitemap collection uses `scopePublished()`.

**Fully real-buildable — no dependency-reality deferrals needed.**
`Product`, `Category`, `Brand`, and `Cms` (all already real, implemented in
earlier tiers) are this module's only real dependencies — unlike most
other Tier 9/10 modules, Seo has nothing to defer for lack of underlying
data.

## Outcome

`Modules/Seo` gains a full Contract/Service/Repository stack
(`SeoServiceInterface`, `SitemapGeneratorServiceInterface`,
`SeoStructuredDataServiceInterface`) across Admin/Tenant/public surfaces (no
User/Vendor surface); the 6 new `tenant_settings` SEO columns; the
Principle-III-corrected `entity_type` column + two new backed enums
(`SeoEntityType`, `SeoRedirectType`); redirect-chain-collapse and
loop-prevention validation; a nightly `GenerateSitemapJob` respecting
`noindex` and `tenant_vendors.status = SUSPENDED` and writing to
`storage/app/sitemaps/{tenant.code}/`; JSON-LD structured data for
products/categories/breadcrumbs (product price sourced from the min active
variant); and public, tenant-resolved `sitemap.xml`/`robots.txt` routes via
a Seo-local tenant resolver (mirroring CMS's host-resolution logic without
coupling to the Cms module).

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Tenant Admin | `tenant-api` | Metadata CRUD, redirects, sitemap/robots settings | Own tenant |
| Platform Admin | `admin-api` | Cross-tenant oversight | All tenants |
| Guest | public | Consumes rendered meta/sitemaps/robots.txt | One tenant, host- or header-resolved |

Vendor Admin has no capability in this MVP — deferred per Clarifications,
matching the main section's own authoritative Guards/Route-files
declaration.

## User Stories

- As a **Tenant Admin**, I want a slug change to automatically create a 301 redirect, so that link equity survives a rename.
- As a **Tenant Admin**, I want a redirect chain to collapse automatically, so that a visitor never bounces through three hops to reach the final page.
- As a **Guest**, I want a fresh sitemap every day, so that search engines discover my new products quickly.
- As a **Tenant Admin**, I want a vendor-suspended product to disappear from the sitemap on the next build, so that I'm never sending crawlers to dead pages.

## Functional Requirements

### Redirect Management with Chain Collapse and Loop Prevention

**REQ-072-001**: `SeoServiceInterface::createRedirect(string $from, string $to, int $type, int $tenantId): SeoRedirect` enforces `(tenant_id, from_path)` uniqueness; if `$to` itself matches an existing redirect's `from_path`, the new redirect's `to_path` is collapsed to the final destination (A→B→C becomes A→C) rather than chaining; a redirect whose resolved chain would point back to its own `from_path` (a loop) is rejected.
- Acceptance: Creating a redirect to an already-redirected path always results in a single-hop redirect to the ultimate destination; attempting to create a redirect that would loop back to itself is rejected with a specific reason.

### Sitemap Generation

**REQ-072-002**: `GenerateSitemapJob` (scheduled daily 02:30) collects, per tenant: published `Product`s (via `scopePublished()`), active `Category`s/`Brand`s, and published `CmsPage`s. It excludes (a) any entity with a `noindex` `SeoMetaOverride`, and (b) any product whose vendor is **suspended on this tenant** — i.e. where `tenant_vendors.status = SUSPENDED` for the product's `vendor_id` + the sitemap's `tenant_id`. It writes a gzipped sitemap index + sub-sitemaps to `storage/app/sitemaps/{tenant.code}/` (the directory keyed on `tenant.code`, the stable non-translated column — not the translated `slug`).
- Acceptance: A product whose vendor was suspended (on that tenant) after the previous sitemap build no longer appears in the next generated sitemap; a `noindex`-flagged entity never appears in any sitemap; two tenants sharing a vendor with different pivot statuses each render the product independently of the other.

### Public, Host-/Header-Resolved Routes

**REQ-072-003**: `GET /sitemap.xml`, `GET /sitemap-{type}.xml`, and `GET /robots.txt` resolve the tenant from the request host (subdomain matched against `tenants.code`) or a validated `X-Tenant-Id` header, via a Seo-local `SeoTenantResolver` (mirroring CMS's resolution logic, **not** importing from `Modules\Cms` — keeps the doc's declared dependency list intact). Routes serve from storage with a 1-hour cache header and require no authentication.
- Acceptance: Two different tenant hostnames each receive their own, independently-generated sitemap/robots content; `X-Tenant-Id` resolves the same way when the host is ambiguous; neither requires a login.

### Redirect Middleware

**REQ-072-004**: `HandleSeoRedirectsMiddleware` (registered as a route-group middleware on the public routes in Seo's own `web.php`, per the codebase's established convention — no module self-registers global middleware) checks every public request path against `seo_redirects` for the resolved tenant; on a match, increments `hit_count` and returns the HTTP redirect (301/302 per the row's `type`); on no match, passes through unaffected.
- Acceptance: A configured redirect's `hit_count` increments on each traversal; an unmatched path is unaffected by the middleware's presence.

### JSON-LD Structured Data

**REQ-072-005**: `SeoStructuredDataServiceInterface::forProductJsonLd()`/`forCategoryJsonLd()`/`forBreadcrumbJsonLd()` generate schema.org-compliant JSON-LD. A product's `offers.price` is sourced from its minimum active variant (`product_variants` where `is_active = 1` and `price > 0`), as a decimal:2 string (bcmath-safe). `SeoServiceInterface::getMeta()` returns title/description/canonical/og_image (falling back to sensible defaults derived from the entity itself when no `SeoMetaOverride` exists).
- Acceptance: A product with no meta override still returns a complete SEO block (default title/description derived from the product itself, not a missing/null block); a product's JSON-LD `offers.price` matches its cheapest active variant.

## Compliance Gaps

| Gap | Source | Severity |
|---|---|---|
| **`seo_meta_overrides.entity_type` is a database-native `enum` column — violates Constitution Principle III** | Existing migration `2026_06_20_180100` line 17 | **High** — resolved by rewriting the migration in place to `unsignedTinyInteger` + new `SeoEntityType` int-backed enum (module is scaffolded, not shipped) |
| **`seo_redirects.type` (301/302) has no enum, only a raw integer cast** | Existing migration + `SeoRedirect` casts | Medium — resolved by adding `SeoRedirectType` enum (HTTP-standard 301/302 values; recorded exception in research.md) |
| Doc's 6 claimed `tenant_settings.seo_*` columns don't exist anywhere | Missing schema | High — resolved via new additive migration |
| A `User`-guard `apiResource` route + stub controller exists despite the doc's own "Route files" declaration never listing `user-api.php` | Scope/doc mismatch | Low |
| Doc's two sections disagree on Vendor Admin's role (main section: no vendor-api at all; Brief: a hedged, explicitly-unresolved capability) | `documentation/modules/seo.md` internal inconsistency | Resolved — main section's structural declaration treated as authoritative; Vendor deferred |

## Success Criteria

- No redirect chain is ever more than one hop; no redirect loop can ever be created.
- A sitemap never includes a `noindex`-flagged entity or a product whose vendor is suspended on that tenant.
- Every entity's SEO meta block is always complete, with sensible defaults when no override exists.
- Public sitemap/robots endpoints work without authentication, correctly scoped per tenant host/header.
- No database-native `enum` column exists anywhere in `Modules/Seo`'s schema (Principle III satisfied).

## Tenant Isolation Rules

- `seo_redirects`/`seo_meta_overrides` are tenant-scoped via `tenant_id`,
  always resolved from context (or, for public routes, from the request host
  / validated `X-Tenant-Id` header), never the request body.
- Cross-tenant resource access returns **404**, never 403.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| `SeoRedirect` | A tenant-configured URL redirect with hit tracking | Yes |
| `SeoMetaOverride` | Custom SEO metadata for a specific entity | Yes |

## Reference Modules

- `Cms` (`043-cms`) — the host/header-resolved, guest-accessible public route pattern this spec's `sitemap.xml`/`robots.txt` routes mirror (the resolution *logic* is duplicated Seo-local; the `Modules\Cms` class is not imported, to respect the doc's declared dependency list).
- `Review` (`071-review`) — the "add the missing tenant_settings columns, don't invent a workaround" precedent this spec's 6-column migration follows, and the overall Contract/Service/Repository stack shape this module imitates.

## Documentation Sources

- `documentation/modules/seo.md`
- `.specify/memory/constitution.md` (Principle III governs the migration rewrite)
- `Modules/Tenant/Database/migrations/2026_06_20_010000_create_tenant_settings_table.php` (confirms the missing SEO columns)
- `Modules/Tenant/App/Models/Tenant.php` (confirms `slug` is translated, `code` is the stable column)
- `Modules/Vendor/App/Models/TenantVendor.php` + `Modules/Vendor/App/Enums/TenantVendorStatus.php` (confirms vendor-suspension is the pivot's `status`)
- `Modules/Product/App/Models/Product.php` + `ProductVariant.php` (confirms price is on variants; `scopePublished`)
- `Modules/Cms/App/Support/StorefrontTenantResolver.php` (the resolution logic mirrored Seo-local)
- `specs/043-cms/spec.md` (the domain-resolution pattern this spec reuses)

## Edge Cases

- A redirect chain that would form a loop across 3+ hops (A→B, B→C, C→A) —
  rejected at the point the loop would be introduced, not allowed to exist
  and fail at request time.
- An entity referenced by a `SeoMetaOverride` that's since been deleted —
  the override row becomes orphaned; excluded from sitemap generation
  (which only ever collects from live entity tables), not an error.
- A vendor active globally (`vendors.is_active = 1`) but suspended on one
  tenant (`tenant_vendors.status = SUSPENDED`) — the product is excluded
  from that tenant's sitemap but still appears in any other tenant's
  sitemap where the pivot is `APPROVED`.
- A product with zero active variants — `scopePublished()` excludes it, so
  it never reaches the collector; its JSON-LD `offers` is omitted.

## Assumptions

- Vendor self-service meta editing is deferred entirely in this MVP, per
  Clarifications — Tenant Admin manages all meta for now.
- hreflang support for `en`/`ar` (doc's own open decision #2) is not built
  in this MVP — a single canonical URL per entity, no alternate-language
  linking; the smallest-scope default given no explicit product decision
  exists yet.
- Duplicate-content canonical strategy across tenants sharing catalog text
  (doc's own listed risk) is addressed by each entity always having its own
  tenant-scoped canonical URL — no cross-tenant canonical consolidation is
  built, since that would require a cross-tenant content-similarity
  mechanism well beyond this spec's scope.
- The `og_image` URL surfaced in JSON-LD/meta is produced via
  `UploadFileTrait::getFileUrl`, which today returns an S3 temporary URL
  (default 6-day expiry). A long-lived/public URL policy is a separate
  platform-wide concern (media module) and is not changed here; the stored
  `og_image` path itself is the durable value.

## Dependencies

- **Requires**: `Product`, `Category`, `Brand`, `Cms` (all already real), plus read access to `Tenant` (`tenant.code`), `TenantSetting` (SEO columns), and the `tenant_vendors` pivot (read-only suspension check).
- **Enables**: `Storefront` (073) can consume this module's rendered meta/JSON-LD/sitemap infrastructure directly.

## Out of Scope

- Vendor self-service meta editing — deferred per Clarifications, pending an explicit product decision on moderation.
- hreflang support — doc's own open decision, not resolved here.
- Cross-tenant canonical/duplicate-content consolidation — beyond this spec's scope.
- A long-lived `og_image` URL policy — platform-wide media concern, not Seo's.

## Clarifications

### Session 2026-07-11

- Q: The doc's main section (Guards/Route-files) excludes Vendor Admin entirely, but the separate Business Feature Brief's Actors table includes a hedged Vendor Admin capability with its own explicitly-unresolved "are vendor meta edits moderated?" open decision — which should this spec build? → A: Defer Vendor entirely; the main section's Guards/Route-files declaration is the more structural, binding fact (it literally lists which route files matter), and the Brief's own open decision confirms the capability's shape (moderated vs. unmoderated) was never actually decided — building an unmoderated vendor-edit surface now would risk exactly the "material fields moderated like other fields" concern the Brief itself raises, without a resolved answer for how.

### Session 2026-08-07 (revision)

A deeper codebase read surfaced and resolved nine gaps that the original
draft did not account for. Three required an explicit product/eng decision
(all confirmed toward the smaller/cleaner option):

- **Decision 1 — Vendor surface**: kept deferred (rationale above).
- **Decision 2 — native-enum violation**: the existing
  `seo_meta_overrides.entity_type` column is a database-native `enum`,
  which violates Constitution Principle III. Resolved by **rewriting the
  migration in place** (not a corrective ALTER migration) to
  `unsignedTinyInteger` + a new `SeoEntityType` int-backed enum — safe
  because the module is scaffolded and has never shipped.
- **Decision 3 — public-route tenant resolution**: add a Seo-local
  `SeoTenantResolver` (mirroring CMS's host/header logic) rather than
  importing `Modules\Cms\App\Support\StorefrontTenantResolver` — keeps the
  doc's declared dependency list intact and avoids a Seo→Cms coupling.

The remaining gaps are technical facts folded into the Functional
Requirements / Outcome / data-model rather than decisions: `tenant.code`
(not translated `slug`) is the sitemap directory key; vendor-suspension is
`tenant_vendors.status = SUSPENDED`; product price is the min active
variant price; no module self-registers global middleware (the redirect
middleware is a route-group middleware on Seo's public web routes); and
`phpunit.xml` does not yet register `Modules/Seo/Tests` (added in setup).
