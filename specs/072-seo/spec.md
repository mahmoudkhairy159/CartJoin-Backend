# Seo Module — Implementation

> **Status**: Draft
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
migrations matching the doc's schema exactly, plus filters — but zero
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

**Confirmed real schema gap.** The doc lists 6 specific `tenant_settings`
columns (`seo_google_analytics_id`, `seo_google_tag_manager_id`,
`seo_facebook_pixel_id`, `seo_robots_custom`,
`seo_noindex_out_of_stock`, `seo_sitemap_change_frequency`) — none exist
anywhere in `Tenant`'s `tenant_settings` migration (confirmed via search).
This spec adds all 6 via a new migration.

**Fully real-buildable — no dependency-reality deferrals needed.**
`Product`, `Category`, `Brand`, and `Cms` (all already real, implemented in
earlier tiers) are this module's only real dependencies — unlike most
other Tier 9/10 modules, Seo has nothing to defer for lack of underlying
data.

## Outcome

`Modules/Seo` gains a full Contract/Service/Repository stack
(`SeoServiceInterface`, `SitemapGeneratorServiceInterface`,
`SeoStructuredDataServiceInterface`) across Admin/Tenant/public surfaces (no
User/Vendor surface); the 6 new `tenant_settings` SEO columns; redirect-
chain-collapse and loop-prevention validation; a nightly
`GenerateSitemapJob` respecting `noindex` and vendor-suspension; JSON-LD
structured data for products/categories/breadcrumbs; and public,
tenant-resolved-by-domain `sitemap.xml`/`robots.txt` routes, mirroring
CMS's (043) own domain-resolution precedent.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Tenant Admin | `tenant-api` | Metadata CRUD, redirects, sitemap/robots settings | Own tenant |
| Platform Admin | `admin-api` | Cross-tenant oversight | All tenants |
| Guest | public | Consumes rendered meta/sitemaps/robots.txt | One tenant, domain-resolved |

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

**REQ-072-002**: `GenerateSitemapJob` (scheduled daily 02:30) collects active `Product`/`Category`/`Brand`/`Cms` page entities per tenant, excludes any with a `noindex` `SeoMetaOverride`, excludes vendor-suspended products, and writes a gzipped sitemap index + sub-sitemaps to `storage/app/sitemaps/{tenant_slug}/`.
- Acceptance: A product whose vendor was suspended after the previous sitemap build no longer appears in the next generated sitemap; a `noindex`-flagged entity never appears in any sitemap.

### Public, Domain-Resolved Routes

**REQ-072-003**: `GET /sitemap.xml`, `GET /sitemap-{type}.xml`, and `GET /robots.txt` resolve the tenant from the request domain (mirroring CMS's 043 own domain-resolution pattern), serve from storage with a 1-hour cache header, and require no authentication.
- Acceptance: Two different tenant domains each receive their own, independently-generated sitemap/robots content; neither requires a login or header to access.

### Redirect Middleware

**REQ-072-004**: `HandleSeoRedirectsMiddleware` checks every public request path against `seo_redirects` for the resolved tenant; on a match, increments `hit_count` and returns the redirect; on no match, passes through unaffected.
- Acceptance: A configured redirect's `hit_count` increments on each traversal; an unmatched path is unaffected by the middleware's presence.

### JSON-LD Structured Data

**REQ-072-005**: `SeoStructuredDataServiceInterface::forProductJsonLd()`/`forCategoryJsonLd()`/`forBreadcrumbJsonLd()` generate schema.org-compliant JSON-LD, and `SeoServiceInterface::getMeta()` returns title/description/canonical/og_image (falling back to sensible defaults when no `SeoMetaOverride` exists for an entity).
- Acceptance: A product with no meta override still returns a complete SEO block (default title/description derived from the product itself, not a missing/null block).

## Compliance Gaps

| Gap | Source | Severity |
|---|---|---|
| Doc's 6 claimed `tenant_settings.seo_*` columns don't exist anywhere | Missing schema | High — resolved via new migration |
| A `User`-guard `apiResource` route + stub controller exists despite the doc's own "Route files" declaration never listing `user-api.php` | Scope/doc mismatch | Low |
| Doc's two sections disagree on Vendor Admin's role (main section: no vendor-api at all; Brief: a hedged, explicitly-unresolved capability) | `documentation/modules/seo.md` internal inconsistency | Resolved — main section's structural declaration treated as authoritative; Vendor deferred |
| No `SeoRedirectType`/`SeoEntityType` backed enums exist despite the migrations defining exact value sets | Constitution Principle III | Medium |

## Success Criteria

- No redirect chain is ever more than one hop; no redirect loop can ever be created.
- A sitemap never includes a `noindex`-flagged or vendor-suspended entity.
- Every entity's SEO meta block is always complete, with sensible defaults when no override exists.
- Public sitemap/robots endpoints work without authentication, correctly scoped per domain.

## Tenant Isolation Rules

- `seo_redirects`/`seo_meta_overrides` are tenant-scoped via `tenant_id`,
  always resolved from context (or, for public routes, from the request
  domain), never the request body.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| `SeoRedirect` | A tenant-configured URL redirect with hit tracking | Yes |
| `SeoMetaOverride` | Custom SEO metadata for a specific entity | Yes |

## Reference Modules

- `Cms` (`043-cms`) — the domain-resolved, guest-accessible public route pattern this spec's `sitemap.xml`/`robots.txt` routes reuse.
- `MarketplaceOperations` (`068-marketplace-operations`) / `Review` (`071-review`) — the "add the missing tenant_settings columns, don't invent a workaround" precedent this spec's 6-column migration follows.

## Documentation Sources

- `documentation/modules/seo.md`
- `.specify/memory/constitution.md`
- `Modules/Tenant/Database/migrations/2026_06_20_010000_create_tenant_settings_table.php` (confirms the missing SEO columns)
- `specs/043-cms/spec.md` (the domain-resolution pattern this spec reuses)

## Edge Cases

- A redirect chain that would form a loop across 3+ hops (A→B, B→C, C→A) —
  rejected at the point the loop would be introduced, not allowed to exist
  and fail at request time.
- An entity referenced by a `SeoMetaOverride` that's since been deleted —
  the override row becomes orphaned; excluded from sitemap generation
  (which only ever collects from live entity tables), not an error.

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

## Dependencies

- **Requires**: `Product`, `Category`, `Brand`, `Cms` (all already real).
- **Enables**: `Storefront` (073, next in this tier) can consume this module's rendered meta/JSON-LD/sitemap infrastructure directly.

## Out of Scope

- Vendor self-service meta editing — deferred per Clarifications, pending an explicit product decision on moderation.
- hreflang support — doc's own open decision, not resolved here.
- Cross-tenant canonical/duplicate-content consolidation — beyond this spec's scope.

## Clarifications

### Session 2026-07-11

- Q: The doc's main section (Guards/Route-files) excludes Vendor Admin entirely, but the separate Business Feature Brief's Actors table includes a hedged Vendor Admin capability with its own explicitly-unresolved "are vendor meta edits moderated?" open decision — which should this spec build? → A: Defer Vendor entirely; the main section's Guards/Route-files declaration is the more structural, binding fact (it literally lists which route files matter), and the Brief's own open decision confirms the capability's shape (moderated vs. unmoderated) was never actually decided — building an unmoderated vendor-edit surface now would risk exactly the "material fields moderated like other fields" concern the Brief itself raises, without a resolved answer for how.
