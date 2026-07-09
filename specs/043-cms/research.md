# Phase 0 Research: Cms Module — Implementation

No `NEEDS CLARIFICATION` markers remain. This document records the pattern research behind each decision.

## Decision: Single current-row draft/publish, no revision history

- **Rationale**: Matches `Product`'s existing pattern (no other content-bearing module in the platform has revision history yet); `documentation/modules/cms.md` lists revision history as a TODO, not a committed requirement — building it now would be scope creep beyond MVP.
- **Alternatives considered**: A `cms_page_revisions` table (rejected per Clarifications — substantial standalone feature, no precedent elsewhere in the codebase).

## Decision: Public read surface resolves tenant via domain/subdomain, guard-free

- **Rationale**: `specs/037-search/spec.md` already established this exact precedent for Product's guest-accessible storefront reads; Cms's public pages are conceptually identical (tenant-scoped, published-only, guest-readable). The current scaffold's `auth:user-api` gate on `user-api.php` is simply wrong for this use case and must be corrected, not preserved.
- **Alternatives considered**: Keep `auth:user-api` (rejected — directly contradicts the documented "Guest: public" actor row in `documentation/modules/cms.md`, and would make policy pages unreadable to the exact audience — pre-signup visitors — who most need to read them).

## Decision: No platform-template-inheritance system; Platform Admin role limited to moderation

- **Rationale**: The schema has no platform-global CMS table — `CmsPage`/`ContentBlock`/`NavigationMenu` are all tenant-owned only. `documentation/modules/cms.md`'s "Platform admins can moderate illegal content" is a moderation capability (view + force-unpublish), not a templating system. Building template inheritance would require a new platform-global schema layer this spec's data model doesn't have and wasn't asked to design.
- **Alternatives considered**: Build a platform-template system tenants can start from (rejected per Clarifications — substantially larger feature than what's documented as needed; no schema groundwork exists for it today).

## Decision: No cross-module checkout gate for mandatory legal pages

- **Rationale**: Per Clarifications, making legal pages checkout-blocking would require Order (not yet speced, Tier 7) to depend on Cms's existence — an unwanted coupling direction for an MVP-scoped IMPLEMENT spec.
- **Alternatives considered**: Add a "legal pages required" flag Order can check (rejected — Order doesn't exist yet in this rollout's pipeline; premature to design its dependency on Cms before Order itself is speced).

## Decision: Plain `longtext` content field, not a block-based editor

- **Rationale**: The existing scaffold's `content` column is already a flat `longtext`; `documentation/modules/cms.md`'s Open Decision #1 (block-editor vs. plain rich text) is resolved toward the pragmatic MVP answer already implied by the schema shape, consistent with Settings/Search's precedent of picking the simpler documented option.
- **Alternatives considered**: A block-based page-builder schema (rejected — would require a new schema design and significant new UI/API surface, well beyond MVP scope for a first implementation).

## Note on `documentation/planning/17-seo-storefront-cms.md` mismatch

- This planning doc describes an entirely different `Storefront` module (`storefront_pages`, `storefront_menus`, `storefront_settings` — maintenance mode, announcement bar, custom CSS/JS, social links) that does not match the actual `Modules/Cms` scaffold. This spec follows the real, implemented scaffold (matching `documentation/modules/cms.md`) and explicitly excludes the `Storefront`-only entities as Out of Scope, to avoid conflating two different module designs.
