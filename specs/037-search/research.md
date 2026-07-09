# Phase 0 Research: Search Module — Implementation Spec

No `NEEDS CLARIFICATION` markers remain (resolved in Clarifications). This document records the pattern research behind each design decision.

## Decision: Reuse `Product::ProductFilter::search()` via a DI-bound contract, not a direct model import

- **Rationale**: `ProductFilter::search()` already implements tenant-scoped, translatable-aware `LIKE` matching across name/description/sku/slug — exactly what REQ-037-001 needs. Rather than importing `Modules\Product\App\Models\Product` directly from Search's Service (which would repeat the exact Module-First Architecture violation `036-pricing-audit` just flagged and fixed for Pricing's Stages), Search's `SearchService` depends on `Modules\Product\App\Contracts\ProductServiceInterface`, calling its existing `getAll()`/filter-forwarding method with the search-specific filter payload.
- **Alternatives considered**: Duplicate the search-matching logic inside `Modules/Search` (rejected — violates Convention Over Invention and creates two divergent implementations of the same matching logic); import `Product`'s Eloquent model directly (rejected — the exact anti-pattern `036-pricing-audit` was written to close).

## Decision: No Scout/Meilisearch in Phase 1 (per Clarifications)

- **Rationale**: No search-engine package is installed; adopting one is a genuine infrastructure decision (new service dependency, deployment/ops burden) that shouldn't be made speculatively before any real usage data exists. `SearchQueryLog` (REQ-037-004) is designed specifically to produce the usage data a future adoption decision would need.
- **Alternatives considered**: Adopt Meilisearch now per the fuller documented design (rejected per Clarifications — premature infrastructure investment); adopt a lighter embedded option like SQLite FTS5 (rejected — the project's primary datastore is MySQL/MariaDB per `documentation/tech-stack.md`, and mixing storage engines for one module's search index adds operational complexity disproportionate to the MVP's needs).

## Decision: Name/slug matches ranked above description-only matches via a simple `CASE`-ordered query

- **Rationale**: A basic relevance signal (exact/prefix name match ranked highest, then description-only matches) is achievable in plain SQL via an `ORDER BY` expression scoring match location, without a scoring engine. This satisfies REQ-037-003 without new infrastructure.
- **Alternatives considered**: No ranking at all, relying purely on default sort order (rejected — a literal "search" feature with no relevance signal at all would be a weak MVP, and the fix is cheap).

## Decision: `SearchQueryLog` is a new lightweight entity owned by `Modules/Search`, logged via a queued job

- **Rationale**: Per constitution Principle VII, long-running/non-critical work goes through a queued job, not synchronously in the request. Logging every search query synchronously would add latency to every search request for no user-facing benefit.
- **Alternatives considered**: Depend on `Modules/AuditLog` (rejected — not yet implemented, same reasoning `032-settings` used for its own audit requirement — Search shouldn't block on a Tier 9 module that hasn't been speced).

## Confirmed current state (re-verified for this plan)

- `Modules/Search/` confirmed 100% scaffold: stub controller, empty/near-empty route files, `config/config.php` has only a `name` key, no Models/Services/Repositories/migrations/tests anywhere.
- No Scout/Meilisearch/Typesense/Elasticsearch package present in `composer.json`.
- `Product::scopePublished()` and `ProductFilter::search()` confirmed present and reusable as-is.
