# Search Module — Implementation Spec

> **Status**: Draft
> **Spec Type**: IMPLEMENT
> **Phase**: Catalog (Tier 3, per `specs/SPEC-KIT-BACKLOG.md`)
> **Feature ID**: 037
> **Module**: `Modules/Search/`

## Overview

`Search` gives customers a fast, tenant-scoped way to find products (and eventually categories/brands/content) via free-text search with filtering, replacing today's situation where storefront discovery relies only on catalog browsing. Confirmed via code read: `Modules/Search/` is 100% unmodified `nwidart/laravel-modules` scaffold — every controller/route/config file is the generator stub, with no Models, Services, Repositories, migrations, or ACL config anywhere. This spec is written from `documentation/modules/search.md` and `documentation/planning/19-customer-retention-search.md` (which describe a target Scout+Meilisearch design) plus the nearest implemented pattern: `Modules/Product`'s existing `ProductFilter::search()`, which already implements tenant-scoped, translatable-aware DB search and is the direct Phase-1 blueprint since no search engine package is installed today.

## Problem / Current State

The module is scaffolded/missing: `SearchController` returns the default stub view, `user-api.php` registers a bare `apiResource('searches', ...)` with no real query parameters, `tenant-api.php`/`admin-api.php` are empty (`<?php` only), and `config/config.php` has only a `name` key. No Models, Contracts, Services, Repositories, Filters, Enums, migrations, or ACL config exist. No search-engine package (Laravel Scout, Meilisearch, Typesense, Elasticsearch) is installed via Composer — this is a hard prerequisite gap for the docs' full target design, not just missing application code. Without this module, customers have no way to find products except by browsing category/brand trees; `documentation/planning/19-customer-retention-search.md`'s zero-result analytics and synonym/autocomplete features have no home at all.

## Outcome

A tenant-scoped Product search endpoint (with Category/Brand facets) backed by the existing `ProductFilter::search()` DB-level implementation, extended with basic ranking, a synonym-free "did you mean" is explicitly deferred, and query logging for future zero-result analytics — built on the same Controller→Service→Repository→Model pattern as every other module in this rollout. Scout/Meilisearch adoption is deliberately deferred to a follow-up spec once the Phase-1 MVP validates real usage, per this spec's Clarifications.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Guest / Customer | `user-api` (public, mirroring `035-product-audit`'s storefront guest-access fix) | Search published products by keyword, filter by category/brand/price/in-stock | Tenant-scoped by request context |
| Tenant Admin | `tenant-api` | View search query logs and zero-result queries for own tenant | Own tenant only |
| Platform Admin | `admin-api` | View search query logs/analytics across all tenants | Cross-tenant |

## User Stories

- As a **guest shopper**, I want **to search for products by keyword and filter results**, so that I can find what I want without browsing the full category tree.
- As a **Tenant Admin**, I want **to see which searches return zero results**, so that I know what customers want but can't find in my catalog.
- As a **maintainer**, I want **the search implementation to reuse `Product`'s existing filter logic**, so that Search doesn't duplicate tenant-scoping/translation logic that's already correct elsewhere.

## Functional Requirements

### Product Search (Guest/Customer)

**REQ-037-001**: Customers and guests can search for published products by free-text keyword (matching translated name, description, SKU, and slug), scoped to the resolved tenant context, returning only published/active products.
- Acceptance: `GET /api/user/v1/search/products?q=...` returns tenant-scoped published products matching the keyword across supported locales; an unauthenticated guest gets the same capability as an authenticated customer (mirrors `035-product-audit`'s storefront guest-access fix).

**REQ-037-002**: Search results can be filtered by category, brand, price range, and in-stock status, combinable with the free-text keyword.
- Acceptance: `GET /api/user/v1/search/products?q=...&categoryId=...&brandId=...&minPrice=...&maxPrice=...&inStock=1` returns only results matching all supplied filters.

**REQ-037-003**: Search results are paginated and support a basic relevance ordering (exact/prefix name matches ranked above description-only matches), without requiring a dedicated search engine.
- Acceptance: A query matching a product's name is ranked above a product only matching in its description, for the same keyword.

### Query Logging (Foundation for Analytics)

**REQ-037-004**: Every search query is logged (tenant_id, query text, result count, timestamp), scoped per tenant, without blocking the search response (logged asynchronously via a queued job).
- Acceptance: A search request returns its results immediately; a corresponding log record appears shortly after (queue-processed), including whether the query returned zero results.

### Admin/Tenant Visibility

**REQ-037-005**: Tenant Admins can view their own tenant's search query log (including zero-result queries); Platform Admins can view any tenant's.
- Acceptance: `GET /api/tenant/v1/search/query-log` returns only the authenticated tenant's logged queries; `GET /api/admin/v1/search/query-log?tenant_id=...` works for any tenant as Admin.

## Compliance Gaps

N/A — this is an IMPLEMENT spec (module has no real code today); there is nothing to audit against. The "gap" is the entire feature's absence, including the missing search-engine infrastructure dependency the fuller documented design assumes.

## Success Criteria

- A guest can search the storefront catalog by keyword without authenticating and get tenant-scoped, published-only results.
- Search results can be narrowed by category, brand, price range, and stock status.
- Name/slug matches rank above description-only matches for the same keyword.
- Every search query is logged for future zero-result/analytics use, without adding latency to the search response.
- Tenant Admins can see their own tenant's search activity; Platform Admins can see any tenant's.
- No regression to `Product`'s existing `ProductFilter::search()` behavior — Search extends it, does not fork or duplicate it.

## Tenant Isolation Rules

- Search results are always scoped to the resolved tenant context (domain/subdomain, or authenticated guard's `tenant_id` when present) — never a client-supplied tenant id.
- Query logs are tenant-scoped; a Tenant Admin can only see their own tenant's logged queries, never another tenant's (404 on a mismatched request, not a filtered-empty result, to avoid revealing whether logs exist for another tenant).
- Cross-tenant search or log access returns 404, never 403, consistent with the rest of the platform.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| SearchQueryLog | Logged search query (tenant_id, query text, result count, timestamp) | Yes |
| (No new product-facing entity) | Search reads `Product`/`Category`/`Brand` directly; it does not own or duplicate catalog data | N/A |

## Reference Modules

- `Modules/Product` (`specs/035-product-audit`) — `ProductFilter::search()` is the direct Phase-1 blueprint for keyword matching; `ProductObserver`'s existing `ProductPublished`/`ProductUnpublished` events are the natural hook point if/when a dedicated index is introduced later (not needed for this DB-level Phase-1). Product's storefront guest-access fix (its own REQ-035-004) is the pattern Search's guest-browsing requirement (REQ-037-001) directly follows.
- `Modules/Settings` (`specs/032-settings`) — the closest prior from-scratch IMPLEMENT spec in this rollout; this spec follows its structure (Reference Modules citing concrete siblings, Clarifications resolving the doc's "Open decisions," explicit Out of Scope list).
- `Modules/Category`, `Modules/Brand` (`specs/033`, `specs/034`) — filter-by-category/brand reuses their existing tenant-scoped, translatable models; no new coupling pattern needed.

## Documentation Sources

- `documentation/modules/search.md` (primary source — describes the fuller Scout+Meilisearch target design and lists three explicit "Open decisions," resolved in Clarifications below)
- `documentation/planning/19-customer-retention-search.md` (architecture plan: index-per-tenant naming, faceted filtering, synonym/analytics scope)
- `documentation/business-rules.md`, `documentation/api-reference.md`
- `documentation/dependency-map.md` (Search → Product, Category, Brand, CMS)
- `.specify/memory/constitution.md`

## Edge Cases

- What should a search with zero results return — an empty array, or a "no results" message with suggested categories? → Out of scope for this MVP; return an empty, correctly-paginated result set. Suggested-categories fallback is a documented future enhancement (`documentation/planning/19-customer-retention-search.md`), not part of this spec.
- Should CMS/FAQ content be searchable in this spec? → Resolved in Clarifications — deferred to a future spec.
- Should search results include unapproved-vendor products for a tenant where a vendor's `tenant_vendors` relationship isn't approved? → No — REQ-037-001 only returns published products, and product publishability itself is owned/enforced by `Modules/Product`; Search doesn't re-implement vendor-approval logic, it inherits Product's existing `scopePublished()` filtering.

## Assumptions

- REQ-037-001's search extends `ProductFilter::search()` rather than introducing Scout/Meilisearch — a new infrastructure dependency is deliberately deferred (Clarifications, Open Decision #1).
- REQ-037-004's query logging uses a new lightweight `SearchQueryLog` model/migration within `Modules/Search`, not a dependency on `Modules/AuditLog` (not yet implemented, same reasoning `032-settings` used for its own audit requirement).

## Dependencies

- **Requires**: `Product` (035, audited — provides `ProductFilter::search()` and the storefront guest-access pattern), `Category` (033, audited), `Brand` (034, audited) — all three provide the tenant-scoped, translatable data Search reads.
- **Enables**: A future Scout/Meilisearch adoption spec, once Phase-1 usage data (via `SearchQueryLog`) justifies the infrastructure investment; `RecommendationEngine` (Tier 10, not yet audited) may eventually consume search-query logs for "customers also searched" features.

## Out of Scope

- No Scout/Meilisearch/Typesense/Elasticsearch adoption in this spec — deferred per Clarifications (Open Decision #1); this is DB-level search only.
- No CMS/FAQ content indexing — deferred per Clarifications (Open Decision #2).
- No autocomplete/typeahead suggestions, synonym management, or "did you mean" spelling correction — all documented as future enhancements in `documentation/planning/19-customer-retention-search.md`, not part of this MVP.
- No index-per-tenant infrastructure decision needed — moot until a real search engine is adopted (Open Decision #3 deferred alongside #1).

## Clarifications

### Session 2026-07-08

- Q (Open Decision from `documentation/modules/search.md`): Should Phase-1 use Laravel Scout + Meilisearch (or Typesense/OpenSearch), or plain MySQL/DB-level search? → A: Plain DB-level search, extending `Product`'s existing `ProductFilter::search()`. Rationale: no search-engine package is installed today (a hard infrastructure prerequisite, not just code), and `ProductFilter::search()` already implements tenant-scoped, translatable-aware keyword matching that satisfies this spec's MVP user stories. Introducing a new external service (Meilisearch) before there's any usage data to justify it would be premature infrastructure investment; `SearchQueryLog` (REQ-037-004) is deliberately included so a future adoption decision is data-driven, not speculative.
- Q (Open Decision): Is CMS/FAQ indexing in scope for Phase 1? → A: No, deferred. Rationale: `Cms`/`Faqs` are lower-priority Tier 4 catalog-adjacent modules; product search is the primary, most-requested storefront capability per the business requirements, and scoping this spec to Product/Category/Brand keeps it focused and shippable without waiting on a broader content-search design.
- Q (Open Decision): Index-per-tenant vs. single-index-with-filter, for whenever a real search engine is eventually adopted? → A: Deferred entirely — moot for this DB-level Phase-1 (tenant scoping is just a `WHERE tenant_id = ?` clause, same as every other module). This decision is explicitly left for the future Scout/Meilisearch adoption spec this one enables, once real usage data exists to inform it.

## Notes

- All three "Open decisions" flagged in `documentation/modules/search.md` were resolved above by deliberately scoping this spec to a DB-level MVP rather than adopting new search infrastructure speculatively — consistent with how `032-settings` resolved its own three open decisions using Convention Over Invention and MVP-scope discipline.
