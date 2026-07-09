# Phase 0 Research: Faqs Module — Compliance Audit

No `NEEDS CLARIFICATION` markers remain. This document records the pattern research behind each fix.

## Decision: Tenant-scope `faq_category_id` validation, mirroring Category's fix

- **Rationale**: Category's own audit (specs/033-category-audit) found and fixed the identical bug class — a self/foreign-referential `exists` rule with no tenant constraint. Adding `->where('tenant_id', $tenantId)` to the existing rule is the exact same minimal, proven fix.
- **Alternatives considered**: None — direct precedent within the same tier.

## Decision: Add `updated_by_id`/`updated_by_type` columns via new migration

- **Rationale**: Per Clarifications, FAQs are admin/tenant-managed content where "who last edited this" is a reasonable, expected audit trail matching the platform-wide `TracksUserActionsTrait` convention (e.g. `User`). Fixing the schema to match the model's `$fillable` (rather than removing the fillable entries) keeps the module consistent with the rest of the codebase.
- **Alternatives considered**: Remove the dead `$fillable` entries (rejected per Clarifications — would make Faqs an undocumented exception to an otherwise-universal pattern).

## Decision: New `config/vendor_acl.php` with distinct read-only keys, `vendorPermission:` middleware added

- **Rationale**: Per Clarifications, the module needs actual permission-key enforcement on the Vendor surface (unlike Category, whose Vendor surface was confirmed correctly guard-only by design) — Faqs' Vendor controllers were built to look permission-gated (structured like other gated controllers) but never wired the middleware, which is a gap to close, not a design to preserve.
- **Alternatives considered**: Make the Vendor surface guard-only like Category's (rejected — would be a behavior change removing an apparently-intended permission layer, and Clarifications determined actual enforcement is the correct fix).

## Decision: Replace generic exception handling with explicit 404/500 distinction

- **Rationale**: Mechanical fix — `findOrFail`-style not-found detection plus standard Laravel exception logging for anything else, matching the observability pattern used elsewhere in the codebase.
- **Alternatives considered**: None.

## Confirmed non-issues (documented so they aren't re-flagged in a future audit)

- **Controller → Service → Repository → Model layering** — confirmed genuinely clean; the "layering mirror" reputation cited by `documentation/modules/category.md` is fair.
- **`reorder`'s CASE-WHEN SQL** — confirmed correct and tenant-checked on the Tenant surface.
- **Admin/Tenant ACL key completeness** — confirmed correct; only the Vendor surface has the gap.
- **Migration `down()` correctness (existing migrations)** — confirmed all reverse cleanly.
- **`ApiResponseTrait` envelope, `failedValidation()` overrides** — confirmed correct.
