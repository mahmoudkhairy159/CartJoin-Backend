# Cms Module — Implementation

> **Status**: Draft
> **Spec Type**: IMPLEMENT
> **Phase**: Promotions & Content (Tier 4, per `specs/SPEC-KIT-BACKLOG.md`)
> **Feature ID**: 043
> **Module**: `Modules/Cms/`

## Overview

`Cms` lets Tenant Admins publish storefront content — static pages (about, terms, shipping policy), reusable content blocks (footer text, banners), and a locale-aware navigation menu — with draft/published/archived lifecycle and multilingual translations. Without it, tenants have no way to add their own storefront pages or manage site navigation, and every tenant storefront is stuck with whatever the base templates hardcode.

## Problem / Current State

`Modules/Cms` is more built-out than a typical empty scaffold, but has zero business logic layer:

- **Present**: real `CmsPage`, `CmsPageMedia`, `CmsPageTranslation`, `ContentBlock`, `ContentBlockTranslation`, `NavigationMenu`, `NavigationMenuItem`, `NavigationMenuTranslation` models with correct `Translatable`/`Filterable`/`HasActiveScope` traits and relations; migrations for all 8 tables matching the documented schema; matching Filter classes.
- **Missing entirely**: Contracts, Services, Repositories, Observers — zero business logic layer at all. `Admin`/`Tenant`/`Vendor` controller directories are empty `.gitkeep` stubs; the only controller is `User/CmsController.php`, a raw `module:make-controller` scaffold returning Blade views (`view('cms::index')`) with empty `store`/`update`/`destroy` bodies — not a real API controller. `admin-api.php`/`tenant-api.php` route files are bare `<?php`; `user-api.php` registers a stub resource route under `auth:user-api`, which is the wrong guard for what should be public storefront reads. No `config/acl.php`/`tenant_acl.php` exist; `CmsServiceProvider` has no `registerConfig()` or interface bindings.
- **Tenant-scoping model is schema-clear but has an unresolved platform-template question**: `CmsPage`/`NavigationMenu`/`ContentBlock` all carry `tenant_id` directly — CMS content is tenant-owned, no platform-global-with-tenant-override pattern like Settings has. But `documentation/modules/cms.md` separately notes "Platform admins can moderate illegal content" and a TODO for "legal policy templates per tenant," implying an unresolved platform-template-with-tenant-override model that doesn't exist in the current schema.
- **Doc/planning-doc mismatch**: `documentation/planning/17-seo-storefront-cms.md` describes a *different* design under a `Storefront` module (`storefront_pages`, `storefront_menus`, `storefront_settings` — maintenance mode, announcement bar, custom CSS/JS, social links) that doesn't match the actual `Modules/Cms` scaffold at all. The real, implemented scaffold matches `documentation/modules/cms.md`'s schema, not the planning doc's `storefront_*` design.
- **Search deferral**: `specs/037-search/spec.md` explicitly deferred CMS-page indexing to "a future spec... once Cms is implemented" (Clarifications, Open Decision #2) — this spec lays the groundwork Search will eventually index against, but does not itself build any indexing hooks.

## Outcome

`Modules/Cms` gains a full Controller→Service→Repository→Model stack across Admin (moderation/global view)/Tenant (own-tenant CRUD)/User (public read of published content) surfaces; a resolved draft/published/archived lifecycle without a full revision-history table (plain-text `content` field, not a block-based editor, per Clarifications); correct guest-accessible public reads; ACL configs; baseline test coverage. The platform-template-vs-tenant-override question for legal pages and the block-editor-vs-plain-text question (both flagged as open in `documentation/modules/cms.md`) are resolved for MVP scope.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Platform Admin | `admin-api` | View/moderate (unpublish) CMS content across all tenants | Cross-tenant (platform-wide) |
| Tenant Admin | `tenant-api` | Full CRUD on own tenant's pages/content blocks/navigation menus, draft/publish/archive | Own tenant only |
| Guest / Customer | Public (no guard) for reads | Read published pages/content blocks/menus | Own tenant (resolved via domain/subdomain, not auth) |

## User Stories

- As a **Tenant Admin**, I want **to create and publish a static page (e.g. "Shipping Policy") in multiple languages**, so that my storefront has the legal/informational content my business needs.
- As a **Tenant Admin**, I want **to build a navigation menu with links to pages, categories, and external URLs**, so that my storefront's header/footer navigation reflects my business structure.
- As a **Guest**, I want **to read a tenant's published CMS pages without logging in**, so that I can view policy/informational content before creating an account.
- As a **Platform Admin**, I want **to unpublish a tenant's CMS content if it violates platform policy**, so that I can moderate illegal or non-compliant content across the marketplace.

## Functional Requirements

### Page CRUD and Lifecycle

**REQ-043-001**: Tenant Admins must be able to create, read, update, delete, and transition CMS pages through `draft → published → archived` states, with per-locale translated title/slug/content/meta fields.
- Acceptance: A draft page is not visible on the public read surface; a published page is; an archived page is not.

### Content Blocks

**REQ-043-002**: Tenant Admins must be able to create reusable, keyed content blocks (e.g. `footer_text`, `homepage_banner_text`) with translated HTML/text content, referenced by key from storefront templates.
- Acceptance: A content block's translated value is retrievable by its key and the requesting locale.

### Navigation Menus

**REQ-043-003**: Tenant Admins must be able to build a navigation menu composed of ordered items, each linking to a CMS page, a category, or an external URL, with per-locale translated labels.
- Acceptance: A menu's items render in the configured order with correct translated labels and resolved link targets.

### Public Read Access

**REQ-043-004**: Published CMS pages, content blocks, and navigation menus must be readable by guests (no authentication required), scoped to the resolved tenant (domain/subdomain), correcting the current scaffold's incorrect `auth:user-api` gate.
- Acceptance: An unauthenticated request for a published page succeeds; a request for a draft/archived page (or another tenant's content) returns 404.

### Platform Moderation

**REQ-043-005**: Platform Admins must be able to view CMS content across all tenants and unpublish (transition to a moderation-hold state or force to `archived`) content that violates platform policy.
- Acceptance: A Platform Admin can force any tenant's page out of `published` state; the tenant sees the change reflected (e.g. an audit note or status change) on their next view.

### RBAC and Response Conventions

**REQ-043-006**: The module must ship `config/acl.php` and `config/tenant_acl.php` registering every permission key its Admin/Tenant controllers gate on, follow the `Store{Entity}Request`/`Update{Entity}Request` + `failedValidation()` convention, and use `{Entity}Resource`/`Base{Entity}Resource`/`{Entity}Collection` for API responses.
- Acceptance: Every `permission:`/`tenantPermission:` key used in the module's routes appears in the corresponding ACL config.

### Test Coverage

**REQ-043-007**: The Cms module must have a `Modules/Cms/tests/Feature` suite registered in `phpunit.xml`, covering: CRUD and lifecycle transitions across Admin/Tenant, public read scoping (published-only, tenant-scoped, guest-accessible), content-block key resolution, and navigation-menu ordering/link resolution.
- Acceptance: `php artisan test Modules/Cms` runs and passes.

## Compliance Gaps

_Not applicable — this is an IMPLEMENT spec (module has no existing business logic to audit against). See Problem / Current State for what's missing._

## Success Criteria

- A Tenant Admin can publish a multilingual static page visible to guests without authentication.
- Draft/archived content is never visible on the public read surface.
- Navigation menus render correctly ordered, translated, with resolved link targets.
- A Platform Admin can unpublish any tenant's content.
- `php artisan test Modules/Cms` exists and passes.

## Tenant Isolation Rules

- Every `CmsPage`/`ContentBlock`/`NavigationMenu` record belongs to exactly one tenant, invisible to other tenants except via Admin's cross-tenant moderation view.
- Public reads resolve tenant context from domain/subdomain (per the platform's existing tenant-resolution mechanism), not from any request body or header a guest could spoof.
- Page/content-block slugs are unique per `(tenant_id, locale, slug)`, not globally.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| CmsPage (`cms_pages`) | Static storefront page with draft/published/archived lifecycle | Yes |
| CmsPageTranslation | Per-locale title/slug/content/meta | Indirectly |
| CmsPageMedia | Page attachments | Indirectly (via `cms_page_id`) |
| ContentBlock | Keyed reusable content block | Yes |
| ContentBlockTranslation | Per-locale content block value | Indirectly |
| NavigationMenu | Named menu (e.g. "Footer", "Header") | Yes |
| NavigationMenuItem | Ordered menu entry, polymorphic link target | Indirectly (via `navigation_menu_id`) |
| NavigationMenuTranslation | Per-locale item label | Indirectly |

## Reference Modules

- `Modules/Settings` (specs/032-settings) — closest sibling IMPLEMENT spec for a from-scratch module with a similar "who owns this config, tenant or platform" question; its resolution pattern (typed registry, no platform-template layer for MVP) informs REQ-043-005's scoped-down moderation-only platform capability rather than a full template system.
- `Modules/Product` (specs/035-product-audit) — cited by `specs/037-search/spec.md` as the precedent for correct guest-accessible public reads (guard-free, tenant-resolved-by-domain), which REQ-043-004 follows.
- `Modules/Banner` (specs/038-banner-audit, this tier) — closest sibling for scheduled/status-gated tenant content with a public read surface; useful pattern reference for the Admin/Tenant/public-read split.

## Documentation Sources

- `documentation/modules/cms.md` (primary source; Open Decisions #1 and #2 resolved in Clarifications below)
- `documentation/planning/17-seo-storefront-cms.md` (describes a mismatched `Storefront` design — explicitly out of scope, noted so it isn't mistaken for this module's spec)
- `documentation/business-rules.md`, `documentation/api-reference.md`, `documentation/multitenancy.md`
- `specs/037-search/spec.md` (Search's CMS-indexing deferral note, and its guest-access precedent)
- `.specify/memory/constitution.md` Principles I, III, IV

## Edge Cases

- Should CMS pages support a full revision-history table, or a single current draft/published row per page (like Product)? → Resolved in Clarifications.
- Should legal-policy pages be mandatory per tenant, blocking checkout if absent? → Resolved in Clarifications.
- Should platform-level legal-policy templates exist that tenants can start from/override? → Resolved in Clarifications.

## Assumptions

- `content` remains a single `longtext` field (plain rich text / sanitized HTML or Markdown), not a block-based page-builder schema, consistent with the scaffold's existing column shape and matching Settings/Search's precedent of choosing the pragmatic MVP option over a more complex system.
- The `Storefront` planning-doc entities (maintenance mode, announcement bar, custom CSS/JS, social links) are explicitly out of scope — they belong to a separate, not-yet-scaffolded `Storefront` module if ever built, not this Cms spec.

## Dependencies

- **Requires**: None strictly, though public-read tenant-resolution (REQ-043-004) should mirror whatever domain/subdomain resolution mechanism `Modules/Tenant` (027, already audited) exposes.
- **Enables**: Search (037, already speced this rollout) — once this spec lands, a future Search follow-up can index published CMS pages, per Search's own already-documented deferral.

## Out of Scope

- No block-based page-builder editor — plain rich-text `content` field is the MVP answer (per Assumptions).
- No revision-history/version-control table for pages — single current-row draft/publish, matching Product's pattern (per Clarifications).
- No mandatory-legal-page checkout gate — no cross-module checkout enforcement added.
- No platform-level legal-policy template system — Platform Admin's role is limited to moderation (unpublish), not authoring templates tenants inherit from.
- No `Storefront`-module entities (maintenance mode, announcement bar, custom CSS/JS, social links) — separate future module if ever built.
- No CMS/FAQ search indexing — that's Search's own future follow-up spec, per its already-documented deferral.

## Clarifications

### Session 2026-07-08

- Q: Should CMS pages support full revision history, or single current-row draft/publish? → A: Single current-row draft/publish, matching `Product`'s existing pattern in this codebase — no `cms_page_revisions` table. Rationale: Convention Over Invention; a revision-history system is a substantial feature on its own (the module's own doc lists it as a TODO, not a committed MVP requirement) and no other content-bearing module in the platform has one yet.
- Q: Should legal-policy pages be mandatory per tenant, blocking checkout if absent? → A: No cross-module checkout gate. Rationale: this is a Cart/Order-module concern if ever built (out of scope for Cms itself), and making it mandatory now would require Order (not yet speced, Tier 7) to depend on Cms's existence, an unwanted coupling for an MVP.
- Q: Should platform-level legal-policy templates exist that tenants inherit from/override? → A: No — Platform Admin's role for CMS is limited to moderation (viewing and force-unpublishing tenant content that violates policy), not authoring shared templates. Rationale: matches the schema's actual tenant-owned-only design (no platform-global CMS table exists), and building a template-inheritance system is a substantially larger feature than "moderate content," which is what `documentation/modules/cms.md`'s "Platform admins can moderate illegal content" line actually describes.

## Notes

- All three clarifications resolve `documentation/modules/cms.md`'s own listed open decisions toward the smallest coherent MVP, consistent with how Settings (032) and Search (037) resolved their own open decisions earlier in this rollout.
