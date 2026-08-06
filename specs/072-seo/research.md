# Research: Seo Module Implementation

## R1 — Confirming the missing `tenant_settings` SEO columns

**Decision**: Add all 6 doc-listed columns via a new migration.

**Evidence**: `grep -n "seo_" Modules/Tenant/Database/migrations/2026_06_20_010000_create_tenant_settings_table.php`
returns no matches — none of `seo_google_analytics_id`,
`seo_google_tag_manager_id`, `seo_facebook_pixel_id`, `seo_robots_custom`,
`seo_noindex_out_of_stock`, `seo_sitemap_change_frequency` exist. The
follow-on audit migration
(`Modules/Settings/Database/migrations/2026_07_30_000300_add_audit_columns_to_tenant_settings_table.php`)
adds only `created_by`/`updated_by` morphs — still no `seo_*` columns.

**Rationale**: Same pattern as Review's (071) `review_auto_approve` and
the existing `vendor_product_auto_publish` setting — a
doc-referenced config column that's simply missing gets added directly,
matching the existing table's naming convention (`seo_` prefix per column,
consistent with the doc's own naming).

## R2 — Resolving the Vendor Admin scope tension

**Decision**: Defer Vendor Admin entirely.

**Rationale**: The main section's "Guards"/"Route files" declaration is
structural and concrete — it literally enumerates which route files this
module cares about, and `vendor-api.php` isn't among them. The Brief's own
Actors table mentions Vendor Admin, but immediately undercuts its own
mention with an explicitly unresolved open decision ("are vendor meta edits
moderated?"). Building an unmoderated vendor-edit capability now would
risk the exact concern the Brief itself raises (vendor edits to "material
fields" should be "moderated like other material fields") without a
resolved mechanism for how. The safer, smaller scope is to defer.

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
own `from_path` is rejected. Additionally, when a new redirect is created
whose `from_path` equals an existing redirect's `to_path`, any existing
redirects pointing at the new `from_path` are themselves re-collapsed so
no two-hop chain is left behind.

**Evidence**: Doc's own MVP acceptance criterion: "redirect chain collapse
(A→B→C becomes A→C)"; doc's own listed risk: "redirect loops (validation)."

**Rationale**: A multi-hop redirect chain at request time (following each
redirect until reaching a non-redirected path) would work functionally but
adds latency and risk (a chain that becomes circular after enough edits
would infinite-loop at request time if not prevented at write time).
Collapsing at creation time is both simpler and safer.

## R4 — Public routes mirror CMS's host/header resolution logic (Seo-local)

**Decision**: `sitemap.xml`/`sitemap-{type}.xml`/`robots.txt` resolve the
tenant from the request host (subdomain matched against `tenants.code`) or
a validated `X-Tenant-Id` header, via a Seo-local `SeoTenantResolver`
class. The logic mirrors CMS's (043) `StorefrontTenantResolver` but is
**not imported from `Modules\Cms`**.

**Rationale**: Reuses an already-audited, already-correct resolution
strategy rather than inventing a second tenant-resolution mechanism for
public, unauthenticated content. Duplicating the small resolver Seo-local
(rather than importing it) is deliberate: the doc's declared dependency
list is `Core, Tenant, Product, Category, Brand, Storefront` — Cms is not
listed, and importing a Cms class would create a hidden Seo→Cms coupling
(Seo would break if Cms were disabled). A ~40-line Seo-local resolver is
the lower-risk choice.

**Evidence**: `Modules/Cms/App/Support/StorefrontTenantResolver.php`
resolves via guard claim → host (`LOWER(code) = LOWER(subdomain)`,
rejecting `www`/empty, requiring 3+ host labels) → `X-Tenant-Id` header /
`tenant_id` query param, with `Tenant::withoutActiveScope()` and an
`is_active` re-check. `StorefrontTenantResolver` is guest-capable (host
branch works with no auth).

## R5 — Deferring hreflang support

**Decision**: No `hreflang` alternate-language linking in this MVP.

**Rationale**: Directly resolves the doc's own open decision #2 toward the
smaller option — a single canonical URL per entity is sufficient for
MVP; multi-language SEO linking is a real but separable enhancement, not
required to close the confirmed implementation gap.

## R6 — Native-enum violation in `seo_meta_overrides` (Constitution Principle III)

**Decision**: Rewrite the existing migration
`Modules/Seo/Database/migrations/2026_06_20_180100_create_seo_meta_overrides_table.php`
**in place** — change `entity_type` from database-native
`enum('product','category','page','brand')` to `unsignedTinyInteger`, and
add a new `SeoEntityType` int-backed enum (PRODUCT=1, CATEGORY=2, PAGE=3,
BRAND=4) cast on the model. No corrective ALTER migration.

**Evidence**: The existing migration line 17 reads
`$table->enum('entity_type', ['product', 'category', 'page', 'brand']);`.
The Constitution (`constitution.md`, Principle III + the "Enums" bullet in
AGENTS.md) is explicit: "Persist every enum/closed-set field as a
`tinyInteger`; the first valid enum value is `1` and `0` is never an enum
value. Do not use database-native `enum` columns."

**Rationale**: The original draft spec/plan missed this entirely. Because
the module is scaffolded and has never shipped (no production data, no
downstream consumers), rewriting the migration in place is strictly safer
than a corrective ALTER migration: it leaves a single clean schema
definition instead of a create-then-alter chain that carries a risky
native-enum column-type change. The data model is unchanged from the
application's perspective — `entity_type` still carries the four values,
now as an int-backed enum.

## R7 — `SeoRedirectType` 301/302 values (a recorded exception)

**Decision**: Add a `SeoRedirectType` int-backed enum with values
`MOVED_PERMANENTLY = 301` and `FOUND = 302`, persisted in the existing
`seo_redirects.type unsignedSmallInteger` column (default 301) and cast on
the model.

**Rationale**: The Constitution's enum guidance ("the first valid enum
value is `1`") is a general convention to avoid `0`-as-value and to keep
enum ints small and sequential. HTTP redirect status codes are a
domain-standard closed set whose values are fixed by RFC 9110 (301, 302 —
plus 307/308, out of scope for this MVP). Persisting them as their actual
HTTP code is the only value-preserving choice — mapping 301→1/302→2 would
require translating at every read/write boundary and would hide the real
semantics from anyone reading the raw column. This is recorded here as a
deliberate, documented exception to the "first value is 1" guidance; the
non-negotiable part of Principle III (no database-native `enum` column,
`0` never a value) is still satisfied — the column is an integer type and
neither 301 nor 302 is `0`.

## R8 — Sitemap directory key is `tenant.code`, not the translated `slug`

**Decision**: Sitemap files are written to and served from
`storage/app/sitemaps/{tenant.code}/`, keyed on the `tenants.code` column.

**Evidence**: `Modules/Tenant/App/Models/Tenant.php` declares
`$translatedAttributes = ['name', 'slug']` (Astrotomic); `slug` lives in
`tenant_translations`, not on `tenants`. The base `tenants` table
(migration `2024_04_24_120538_create_tenants_table.php`) has `code` (unique,
indexed, non-translated) but **no `slug` column**. A queued sitemap job
runs without a request locale, so `$tenant->slug` would resolve against an
arbitrary/default locale and is not a deterministic storage key.

**Rationale**: `code` is the stable, unique, non-localized identifier
already used by `StorefrontTenantResolver::resolveFromHost()` for
subdomain matching — reusing it as the sitemap directory key is both
correct and consistent. The doc's literal `{tenant_slug}` placeholder is
treated as shorthand for "the tenant's stable identifier", which is `code`.

## R9 — Vendor-suspension exclusion targets the `tenant_vendors` pivot

**Decision**: The sitemap collector excludes a product when its vendor is
suspended **on that tenant** — checked via the `tenant_vendors` pivot's
`status`, not via `vendors.is_active`.

**Evidence**: `Modules/Vendor/App/Models/Vendor.php` has only a global
`is_active` (vendor on/off across the whole platform). Per-tenant
suspension lives on the `tenant_vendors` pivot
(`Modules/Vendor/App/Models/TenantVendor.php`), whose `status` casts to
`TenantVendorStatus` (`Modules/Vendor/App/Enums/TenantVendorStatus.php`):
`PENDING = 1, APPROVED = 2, SUSPENDED = 3, REJECTED = 4`. The pivot's
unique key is `(tenant_id, vendor_id)`.

**Rationale**: "Vendor-suspended products" in the doc's acceptance
criterion is a per-marketplace concept (a tenant suspends a vendor from
*their* storefront), which is exactly what `tenant_vendors.status =
SUSPENDED` expresses. Using `vendors.is_active` instead would wrongly drop
a globally-disabled vendor's products from *every* tenant but fail to drop
a per-tenant-suspended vendor's products anywhere.

**Exact collector query shape** (Eloquent):

```php
Product::where('tenant_id', $tenantId)
    ->published()
    ->whereDoesntHave('vendor', function (Builder $v) use ($tenantId): void {
        $v->whereHas('tenantVendors', function (Builder $pv) use ($tenantId): void {
            $pv->where('tenant_id', $tenantId)
               ->where('status', TenantVendorStatus::SUSPENDED->value);
        });
    })
    ...
```
