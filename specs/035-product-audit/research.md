# Phase 0 Research: Product Module — Compliance Audit

No `NEEDS CLARIFICATION` markers remain (resolved in Clarifications). This document records the pattern research behind each fix.

## Decision: `ResolveVendorTenantMiddleware` for `Modules/Product`, mirroring `030`/`034`

- **Rationale**: Third confirmed occurrence of the identical bug class (`VendorAdmin` has no `tenant_id`). Reusing the design already validated in `030-vendor-audit` and `034-brand-audit` is the direct, lowest-risk fix; a shared extraction is deferred (see the separately flagged cross-cutting task for `app/Traits/ResolvesTenantContext.php`).
- **Alternatives considered**: None beyond what `034-brand-audit`'s research already ruled out.

## Decision: `ProductVariantService::updateVariant()`/`deleteVariant()` take an explicit `productId` and verify ownership before acting

- **Rationale**: The repository already has the data needed (`ProductVariant.product_id`); adding a `where('product_id', $productId)` check (or an explicit `$variant->product_id !== $productId` guard) before mutating is a minimal, mechanical fix consistent with how `Category`'s repository-centralization fix (033) closes an analogous gap.
- **Alternatives considered**: Move the check to the controller only (rejected — the constitution's centralization guidance and defense-in-depth both favor enforcing it at the Service/Repository layer, where any future caller, e.g. a console command or job, is still protected).

## Decision: Same ownership-check pattern applied to image deletion

- **Rationale**: Structurally identical bug and fix shape to the variant case — no new pattern needed.
- **Alternatives considered**: None.

## Decision: Storefront guest access resolves tenant via domain/subdomain context (per Clarifications)

- **Rationale**: The constitution already names domain/subdomain resolution as a valid tenant-context source alongside authenticated claims and `X-Tenant-ID`. Reusing this (rather than requiring authentication) directly closes the documented guest-browsing gap without inventing a new resolution mechanism.
- **Alternatives considered**: Keep requiring authentication but relax it for a "guest" pseudo-account (rejected — more complex, and contradicts the documented `public` guard requirement outright); introduce a new guest-session mechanism (rejected — premature, no other module in this rollout needs it yet).

## Decision: Enum helper set added mechanically per `TenantTypeEnum`'s reference shape

- **Rationale**: Direct mechanical parity fix — no design decision needed, just apply the existing project-wide helper template to Product's four enums.
- **Alternatives considered**: None.

## Confirmed non-issues (documented so they aren't re-flagged in a future audit)

- **`ProductAttribute`/`ProductAttributeGroup` tenant scoping** — confirmed already correct (`tenant_id` present, enforced in `Tenant/AttributeController`).
- **Variant-generation matrix logic** — confirmed functionally correct; only the ownership-check gap (REQ-035-002) is in scope, not the generation algorithm itself.
- **Admin/Tenant ACL configuration** — confirmed complete and correctly matched to routes (aside from the one dead `vendor.products.submit` key).
