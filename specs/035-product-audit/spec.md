# Product Module — Compliance Audit

> **Status**: Draft
> **Spec Type**: AUDIT
> **Phase**: Catalog (Tier 3, per `specs/SPEC-KIT-BACKLOG.md`)
> **Feature ID**: 035
> **Module**: `Modules/Product/`

## Overview

`Product` is the catalog's central entity: variants, attributes/attribute values, images, translations, category/brand assignment, and publishability, across Admin/Tenant/Vendor/User surfaces. Confirmed via full code read: Admin/Tenant CRUD and the variant-generation matrix are functionally substantial and mostly well-layered, but this audit found the tier's most severe cluster of findings — a repeat of the same Critical Vendor tenant-resolution bug found in `Brand` (034), a genuine cross-tenant IDOR on variant and image mutation endpoints, and a storefront surface that wrongly requires authentication, contradicting the documented guest-browsing requirement (the code's own comment admits the gap).

## Problem / Current State

- **Entities**: `Product` (tenant-scoped, translatable, category/brand-linked), `ProductVariant` (SKU-bearing, per-attribute-combination), `ProductAttribute`/`ProductAttributeValue`/`ProductAttributeGroup`, `ProductImage`.
- **Critical — Vendor surface resolves tenant via nonexistent `VendorAdmin.tenant_id`**: `Modules/Product/App/Http/Controllers/Vendor/ProductController.php:97` does `Auth::guard($this->guard)->user()?->tenant_id` — identical root-cause bug to `Brand` (034) and `Vendor` (030). `VendorAdmin` has no `tenant_id` attribute, so every vendor-portal Product request resolves a null/0 tenant, rendering the surface non-functional rather than merely insecure.
- **Critical — cross-tenant IDOR on variant mutation**: `Tenant/ProductVariantController::update()`/`destroy()` (lines 97-119) call `loadOwnedProduct($productId)` to confirm the *parent product* belongs to the tenant, but then call `ProductVariantService::updateVariant($variantId, ...)`/`deleteVariant($variantId)` using only `$variantId` — confirmed in `ProductVariantService.php:78-104`, neither method checks that the variant actually belongs to `$productId` or the tenant at all. A tenant admin who owns *any* product can update or delete *any* variant in the system by supplying their own `productId` (to pass the ownership gate) alongside an arbitrary `variantId`.
- **High — same IDOR pattern on image mutation**: `ProductImageController::delete()` has the equivalent gap — parent product ownership is checked, but the target image is never verified to belong to that product.
- **High — storefront wrongly requires authentication**: `User/ProductController` (lines 23-36) forces `auth:user-api` on every request, with a comment candidly admitting "Guest (unauthenticated) browsing is not yet supported" — contradicting the documented `public` guard and the guest-browsing business requirement (`documentation/business-requirements/guest-user.md`). No unauthenticated customer can browse the storefront catalog today.
- **Medium — no `ResolveVendorTenantMiddleware`/`tenant_vendors.status=approved` check anywhere for vendor routes** — same missing mechanism as Brand/Vendor.
- **Medium — all four Product enums missing the mandated helper set** (`getValues`, `getNames`, `toArray`, `isValidValue`, `isValidName`) compared against the project's standard (e.g. `Modules\Tenant\App\Enums\TenantTypeEnum`).
- **Low — `vendor.products.submit` ACL key defined but unused**: submit-for-review is actually gated by `vendor.products.update` instead, leaving the dedicated permission key dead.
- **Low — `AttributeValueResource` missing its own `Collection` class**, breaking the standard `{Entity}Resource` + `{Entity}Collection` pattern.
- **Low — price fields cast to float in API resource output**: storage is correctly `DECIMAL(10,2)`, but resource serialization casts to PHP float, risking precision display issues (not a storage-correctness bug, but inconsistent with the constitution's money-handling intent).
- **Low — documentation/constitution conflict**: `documentation/multitenancy.md` claims `BelongsToTenant` trait usage that doesn't exist anywhere in the actual `Product` model (matches the platform-wide known gap — manual filtering is still the interim rule per the constitution — but the doc should not claim otherwise for this specific module).
- **Zero test coverage**; `Modules/Product/tests` is empty scaffolding, absent from `phpunit.xml`.
- **Confirmed compliant**: Admin/Tenant layering (Controller → Service → Repository → Model), `ApiResponseTrait` envelope, `failedValidation()` overrides, ACL key/config parity on Admin/Tenant surfaces, `tenant_id` never trusted from body on Admin/Tenant, cross-tenant access on Tenant surface returns 404.

## Outcome

The Vendor Product surface resolves tenant scope via a validated `X-Tenant-ID` + approved `tenant_vendors` check (reusing the `030-vendor-audit`/`034-brand-audit` middleware pattern); variant and image mutation endpoints verify the child record actually belongs to the parent product before acting; the storefront surface allows unauthenticated (guest) browsing, tenant-scoped by request context rather than an authenticated user's `tenant_id`; all Product enums carry the standard helper set; the unused ACL key is either wired up or removed; `AttributeValueResource` gets its `Collection`; baseline test coverage exists — with zero regression to already-correct Admin/Tenant CRUD, variant generation, and translation behavior.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Platform Admin | `admin-api` | Full Product CRUD, variant/attribute management, media, publishing | Cross-tenant (platform-wide) |
| Tenant Admin | `tenant-api` | Full Product CRUD, variants, images, for own tenant | Own tenant only |
| Vendor Admin | `vendor-api` | Manage own vendor's products — currently non-functional | Should be: own vendor's approved tenant workspace |
| Guest / Customer | `user-api` (should be public) | Browse published products | Tenant-scoped by request context, not auth |

## User Stories

- As a **Vendor Admin**, I want **the product management endpoints to actually work for my approved tenant workspace**, so that I can list and manage my own catalog.
- As a **Tenant Admin**, I want **variant/image update and delete to reject a mismatched parent-child pair**, so that I can't accidentally (or be tricked into) mutating another tenant's variant or image data.
- As a **guest shopper**, I want **to browse the product catalog without creating an account**, so that I can evaluate the store before committing to sign up.
- As a **maintainer**, I want **every Product enum to carry the standard helper set**, so that frontend/API consumers get consistent enum introspection across the codebase.

## Functional Requirements

### Vendor Tenant Resolution (Critical)

**REQ-035-001**: `Vendor\ProductController` must resolve its active tenant workspace from a validated `X-Tenant-ID` header, checked against an `approved` row in `tenant_vendors`, instead of a nonexistent `VendorAdmin.tenant_id` attribute.
- Acceptance: A vendor admin approved for Tenant A, calling Vendor Product endpoints with `X-Tenant-ID: A`, sees and can manage Tenant A's products; a missing/invalid/non-approved header returns 404.

### Variant and Image Ownership Verification (Critical/High)

**REQ-035-002**: `ProductVariantService::updateVariant()`/`deleteVariant()` must verify the target variant belongs to the specified `productId` (and, transitively, the authenticated tenant) before mutating or deleting it.
- Acceptance: A tenant admin request supplying a `productId` they own alongside a `variantId` belonging to a *different* product returns 404, not a successful mutation.

**REQ-035-003**: `ProductImageController::delete()` (and any equivalent image mutation action) must verify the target image belongs to the specified parent product before deleting it.
- Acceptance: A tenant admin request supplying an owned `productId` alongside an `imageId` belonging to a different product returns 404, not a successful deletion.

### Storefront Guest Access (High)

**REQ-035-004**: The storefront Product surface (`User/ProductController`) must allow unauthenticated (guest) browsing, resolving tenant scope from request context (e.g. domain/subdomain or a public tenant-resolution mechanism already used elsewhere in the platform) rather than requiring `auth:user-api`.
- Acceptance: An unauthenticated request to the storefront product list/show endpoints succeeds and returns published products scoped to the resolved tenant context; an authenticated customer continues to see the same tenant-scoped results.

### Enum Consistency (Medium)

**REQ-035-005**: Every Product enum must implement the standard helper set (`getValues`, `getNames`, `toArray`, `isValidValue`, `isValidName`, `label()`), matching the project convention used elsewhere.
- Acceptance: All four Product enums expose the same helper methods as `Modules\Tenant\App\Enums\TenantTypeEnum`.

### Cleanup

**REQ-035-006**: The unused `vendor.products.submit` ACL key must either be wired to the actual submit-for-review action, or removed if genuinely redundant with `vendor.products.update`.
- Acceptance: No permission key exists in `config/vendor_acl.php` that is never referenced by a `vendorPermission:` middleware call.

**REQ-035-007**: `AttributeValueResource` must have a matching `AttributeValueCollection` class, consistent with the project's `{Entity}Resource` + `{Entity}Collection` pattern.
- Acceptance: Attribute-value list endpoints return via `AttributeValueCollection`, not a raw `Resource::collection()` call.

### Test Coverage

**REQ-035-008**: The Product module must have a `Modules/Product/tests/Feature` suite registered in `phpunit.xml`, covering: Admin/Tenant CRUD, variant generation, the ownership-verification fixes (REQ-035-002/003), Vendor dual-scoping (REQ-035-001), and storefront guest access (REQ-035-004).
- Acceptance: `php artisan test Modules/Product` runs and passes.

## Compliance Gaps

| Gap | Source | Severity |
|---|---|---|
| Vendor surface resolves tenant via nonexistent `VendorAdmin.tenant_id` — non-functional | Constitution Principle IV (NON-NEGOTIABLE) | Critical |
| Variant update/delete never verify variant belongs to the claimed parent product (cross-tenant IDOR) | Constitution Principle I | Critical |
| Image delete never verifies image belongs to the claimed parent product (cross-tenant IDOR) | Constitution Principle I | High |
| Storefront requires authentication, blocking guest browsing | `documentation/business-requirements/guest-user.md`; documented `public` guard | High |
| All Product enums missing the standard helper set | Constitution Principle III (project convention) | Medium |
| `vendor.products.submit` ACL key unused/dead | Constitution Principle IV | Low |
| `AttributeValueResource` has no matching `Collection` class | Constitution Principle III | Low |
| Price fields cast to float in resource output despite `DECIMAL(10,2)` storage | Money-handling convention | Low |
| `documentation/multitenancy.md` claims `BelongsToTenant` usage not present in `Product` | Documentation drift | Low |
| Zero test coverage; module absent from `phpunit.xml` | Constitution Principle VII | High |

## Success Criteria

- Vendor Product endpoints function correctly for an approved tenant workspace and 404 otherwise.
- No variant or image can be mutated/deleted via a mismatched parent-product/child-record pair.
- Guests can browse the storefront catalog without authenticating.
- All Product enums expose the standard helper set.
- No dead ACL key remains; `AttributeValueResource` has a `Collection` class.
- `php artisan test Modules/Product` exists and passes.
- No behavior change to already-working Admin/Tenant CRUD, variant generation, or translation functionality.

## Tenant Isolation Rules

- Every `Product` and its variants/images/attribute-value assignments belong to exactly one tenant, invisible to other tenants except via Admin's cross-tenant view.
- The Vendor surface must be dual-scoped: `vendor_id` from the JWT AND `tenant_id` from a validated `X-Tenant-ID` header, with the `tenant_vendors` relationship `approved`.
- Child records (variants, images) must be verified to belong to their claimed parent product — ownership checks on the parent alone are insufficient (REQ-035-002/003 close this).
- Cross-tenant/unapproved-tenant/mismatched-parent access returns 404, never 403 and never a silent success.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| Product | Core catalog item | Yes |
| ProductVariant | SKU-bearing attribute combination | Yes (via parent Product) |
| ProductAttribute / ProductAttributeValue / ProductAttributeGroup | Attribute taxonomy | Yes (confirmed correctly scoped) |
| ProductImage | Product media | Yes (via parent Product) |

## Reference Modules

- `Modules/Vendor` (specs/030-vendor-audit) and `Modules/Brand` (specs/034-brand-audit) — direct precedent for the Vendor dual-scoping middleware fix (REQ-035-001); reuse the same design rather than re-deriving it.
- `Modules/Category` (specs/033-category-audit) — precedent for centralizing tenant/ownership scoping at the repository/service layer rather than duplicating manual checks (relevant to REQ-035-002/003's fix approach).
- `Modules/Tenant` — `TenantTypeEnum` as the canonical enum helper-set reference for REQ-035-005.

## Documentation Sources

- `documentation/modules/product.md`
- `documentation/business-requirements/guest-user.md` (guest browsing requirement)
- `documentation/business-rules.md`, `documentation/api-reference.md`
- `documentation/multitenancy.md`, `documentation/dependency-map.md`
- `.specify/memory/constitution.md` Principles I, III, IV (NON-NEGOTIABLE), VII
- `specs/030-vendor-audit/spec.md`, `specs/034-brand-audit/spec.md` (dual-scoping precedent)

## Edge Cases

- What tenant-resolution mechanism should replace `auth:user-api` for guest storefront browsing — subdomain/domain-based resolution, a public `X-Tenant-ID`-equivalent, or another existing pattern? → Resolved in Clarifications.

## Assumptions

- REQ-035-001 reuses the same module-local middleware pattern established in `034-brand-audit` rather than waiting for a shared extraction.
- REQ-035-002/003's fix is additive (an extra ownership query), not a redesign of `ProductVariantService`/image deletion flow.

## Dependencies

- **Requires**: `specs/030-vendor-audit`, `specs/034-brand-audit` (dual-scoping middleware precedent); `specs/033-category-audit` (centralized-ownership precedent).
- **Enables**: `Pricing` (036, next in this tier) — Pricing's Stages read `Product` models directly; Product's fixes here (especially REQ-035-001) should be confirmed stable before Pricing's own vendor-facing surfaces are audited for the same bug class.

## Out of Scope

- No redesign of the variant-generation matrix logic itself — confirmed functionally correct, only the ownership-check gap is in scope.
- No change to Admin's cross-tenant management capability.
- No full guest-checkout or guest-cart redesign — REQ-035-004 is scoped to storefront *browsing* (list/show), not checkout flows (owned by `Cart`/`Order` modules).

## Clarifications

### Session 2026-07-08

- Q: What tenant-resolution mechanism should the storefront Product surface use for guest (unauthenticated) browsing? → A: Reuse the platform's existing domain/subdomain tenant-resolution mechanism (already the documented primary resolution method per `documentation/multitenancy.md` — "authenticated admin/user claim, domain, subdomain, or validated `X-Tenant-ID` header") rather than inventing a new one; when authenticated, continue to prefer the authenticated user's `tenant_id` for consistency with today's behavior. Rationale: Convention Over Invention — the constitution already names domain/subdomain resolution as a valid tenant-context source; no other storefront-facing module in this codebase needs to invent a different mechanism.
## Notes

- `ProductAttribute`/`ProductAttributeGroup` were confirmed already tenant-scoped (`tenant_id` column present in migrations, enforced in `Tenant/AttributeController`) and correctly isolated — not a gap, listed in Key Entities for completeness only.

- REQ-035-001 is the third occurrence of the identical Vendor-tenant-resolution bug class in this rollout (Vendor 030, Brand 034, Product 035) — reinforces the case for eventually promoting the fix into a shared middleware/trait once the currently-flagged cross-cutting task (fixing `app/Traits/ResolvesTenantContext.php`) is picked up.
