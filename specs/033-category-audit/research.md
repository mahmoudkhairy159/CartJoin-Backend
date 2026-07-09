# Phase 0 Research: Category Module — Compliance Audit

No `NEEDS CLARIFICATION` markers remain (resolved in Clarifications). This document records the pattern research behind each fix.

## Decision: `CategoryRepository::findOneByIdForTenant(int $id, int $tenantId)` centralizes tenant scoping

- **Rationale**: Tenant/Vendor/User controllers each currently re-implement the same manual tenant check after fetching by `id` alone. Centralizing the filter in the repository (as the constitution's Tenant Isolation Mandate directs — "prove the manual scoping is exhaustive, or centralize it") removes the risk that a future caller forgets the check.
- **Alternatives considered**: Document the existing per-controller pattern as "exhaustive" and leave it (rejected — the Mandate explicitly prefers centralization when a repository-layer fix is available, and this module qualifies).

## Decision: Admin `parent_id` validation adds a `tenant_id` constraint

- **Rationale**: `Rule::exists('categories','id')->whereNot('id', $categoryId)` today has no tenant awareness. Adding `->where('tenant_id', $tenantId)` to the existing rule is a minimal, mechanical fix that closes the cross-tenant-parent gap without changing the admin's cross-tenant *visibility* (admin can still see/manage all tenants — it just can't silently cross-link two tenants' trees).
- **Alternatives considered**: Reject cross-tenant admin category management entirely (rejected — out of scope; admin's cross-tenant capability is intentional and documented).

## Decision: Nesting-depth check uses deepest-descendant math (per Clarifications)

- **Rationale**: `childrenRecursive()` already materializes the full subtree; computing `new_parent_depth + subtree_max_depth` at write time reuses this existing traversal rather than introducing a new tree-walking mechanism.
- **Alternatives considered**: Check only the moved node's own depth (rejected per Clarifications — would let a subtree with existing children silently exceed the limit).

## Decision: `BaseCategoryResource` extracted for shared fields

- **Rationale**: All four `CategoryResource` classes already share the same field set (id, tenant_id, parent, image/icon URLs, translations, sort_order, is_active) — extraction is a pure refactor with no response-shape change, matching the project's documented `{Entity}Resource` + `Base{Entity}Resource` pattern used elsewhere.
- **Alternatives considered**: Leave the four resources independent (rejected — this is the exact duplication the constitution's Convention Over Invention principle flags).

## Decision: Fix and adopt `listForDropdown()` rather than delete it (per Clarifications)

- **Rationale**: The method already has the right shape and name for the `list-dropdown` endpoints; adding `->with('translations')` and wiring the Admin/Tenant dropdown actions to call it (instead of the heavier `getAll()` filter/pagination pipeline) is both a bug fix and a minor efficiency win.
- **Alternatives considered**: Delete the dead method (rejected per Clarifications — would require re-adding equivalent logic later).

## Confirmed non-issues (documented so they aren't re-flagged in a future audit)

- **Slug uniqueness scoping** — confirmed already correctly enforced per `(tenant_id, locale, slug)` at the FormRequest layer.
- **`tenant_id` never read from body for Tenant/Vendor/User guards** — confirmed correct; Service resolves it from the authenticated guard.
- **Cross-tenant access returns 404, not 403** — confirmed correct via `requireTenantOwnership()` and manual checks.
- **ACL configuration completeness** — confirmed `config/acl.php`/`config/tenant_acl.php` cover every permission key used; Vendor/User surfaces are correctly guard-only (no ACL keys needed since they're read-only).
- **Migration `down()` correctness** — confirmed all migrations reverse cleanly.
