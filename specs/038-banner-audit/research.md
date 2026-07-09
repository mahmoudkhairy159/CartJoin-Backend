# Phase 0 Research: Banner Module — Compliance Audit

No `NEEDS CLARIFICATION` markers remain. This document records the pattern research behind each fix.

## Decision: Remove the broken vendor-guard fallback rather than fix it into a real dual-scope

- **Rationale**: Unlike Vendor/Brand/Product/Pricing (which have real, currently-broken vendor surfaces that need fixing forward into correct dual-scoping), Banner has no live vendor route at all — `vendor-api.php` is an empty stub. There's nothing to fix into correctness because there's no vendor-facing banner capability designed yet. Removing the dead code is the correct move; building a real vendor-scoped banner feature is out of scope for an AUDIT spec.
- **Alternatives considered**: Fix the fallback into a correct `ResolveVendorTenantMiddleware`-based dual-scope (rejected — no vendor banner business requirement exists yet; this would be scope creep into IMPLEMENT territory for a feature the docs mark Phase 2).

## Decision: Document, not change, the Admin body-sourced `tenant_id`

- **Rationale**: This is confirmed intentional (Admin needs to create banners for any tenant), and every other audited module treats "Admin writes cross-tenant" as a legitimate exception. The gap here is purely that Banner never wrote this down anywhere, unlike some sibling modules' code comments.
- **Alternatives considered**: Force Admin banner creation through a tenant-context-resolution flow like Tenant/User guards (rejected — Admin's whole point is cross-tenant management; this would remove a legitimate capability).

## Decision: Correct `documentation/modules/banner.md` rather than leave the drift

- **Rationale**: `CLAUDE.md` mandates consulting `documentation/` before any module work; a stale "scaffold-only" status actively misleads future audits/specs into re-describing an already-built module from scratch.
- **Alternatives considered**: None — this is a straightforward documentation-accuracy fix with no design tradeoff.

## Decision: `BannerPlacement` gains the standard enum helper set alongside its existing custom methods

- **Rationale**: Mechanical, low-risk addition; existing call sites using `values()`/`labels()`/`keys()`/`fromKey()` are unaffected, new call sites can use the standard-contract methods going forward.
- **Alternatives considered**: Replace the custom methods entirely (rejected — unnecessary churn across call sites for a Medium-severity convention gap; additive is lower-risk).

## Confirmed non-issues (documented so they aren't re-flagged in a future audit)

- **Layering (Controller → Service → Repository → Model)** — confirmed clean.
- **`ApiResponseTrait` envelope, `failedValidation()` overrides** — confirmed correct.
- **Migration `down()` correctness** — confirmed all migrations reverse cleanly.
- **Admin/Tenant ACL key completeness** — confirmed `config/acl.php`/`config/tenant_acl.php` cover every permission key used on those two surfaces.
