# Research: Seo Module Implementation

## R1 — Confirming the missing `tenant_settings` SEO columns

**Decision**: Add all 6 doc-listed columns via a new migration.

**Evidence**: `grep -n "seo_" Modules/Tenant/Database/migrations/2026_06_20_010000_create_tenant_settings_table.php`
returns no matches — none of `seo_google_analytics_id`,
`seo_google_tag_manager_id`, `seo_facebook_pixel_id`, `seo_robots_custom`,
`seo_noindex_out_of_stock`, `seo_sitemap_change_frequency` exist.

**Rationale**: Same pattern as Review's (071) `review_auto_approve` and
MarketplaceOperations' (068) `vendor_product_auto_publish` — a
doc-referenced config column that's simply missing gets added directly,
matching the existing table's naming convention (`seo_` prefix per column,
consistent with the doc's own naming).

## R2 — Resolving the Vendor Admin scope tension

**Decision**: Defer Vendor Admin entirely.

**Rationale**: The main section's "Guards"/"Route files" declaration is
structural and concrete — it literally enumerates which route files this
module cares about, and `vendor-api.php` isn't among them. The Brief's own
Actors table mentions Vendor Admin, but immediately undercuts its own
mention with an explicitly unresolved open decision ("are vendor meta
edits moderated?"). Building an unmoderated vendor-edit capability now
would risk the exact concern the Brief itself raises (vendor edits to
"material fields" should be "moderated like other material fields") without
a resolved mechanism for how. The safer, smaller scope is to defer.

**Alternatives considered**: Build vendor meta editing gated behind a
Tenant-configurable moderation flag (mirroring `review_auto_approve`) —
rejected as scope creep; the doc never actually specifies what such a flag
would look like, and inventing one here would be building a feature the
doc doesn't describe, not implementing what it says.

## R3 — Redirect chain collapse and loop prevention

**Decision**: `createRedirect()` resolves the ultimate destination before
storing — if `$to` matches an existing `from_path`, the new redirect
stores that existing redirect's own `to_path` instead, collapsing the
chain to one hop. A redirect whose resolved chain would point back to its
own `from_path` is rejected.

**Evidence**: Doc's own MVP acceptance criterion: "redirect chain collapse
(A→B→C becomes A→C)"; doc's own listed risk: "redirect loops (validation)."

**Rationale**: A multi-hop redirect chain at request time (following each
redirect until reaching a non-redirected path) would work functionally but
adds latency and risk (a chain that becomes circular after enough edits
would infinite-loop at request time if not prevented at write time).
Collapsing at creation time is both simpler and safer.

## R4 — Public routes mirror CMS's domain-resolution pattern

**Decision**: `sitemap.xml`/`sitemap-{type}.xml`/`robots.txt` resolve
tenant from the request domain, on `web.php` (not `user-api.php`),
matching CMS's (043) own already-established pattern for guest-accessible,
domain-resolved public content.

**Rationale**: Reuses an already-audited, already-correct pattern rather
than inventing a second tenant-resolution mechanism for public,
unauthenticated content.

## R5 — Deferring hreflang support

**Decision**: No `hreflang` alternate-language linking in this MVP.

**Rationale**: Directly resolves the doc's own open decision #2 toward the
smaller option — a single canonical URL per entity is sufficient for
MVP; multi-language SEO linking is a real but separable enhancement, not
required to close the confirmed implementation gap.
