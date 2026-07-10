# Implementation Plan: Wishlist Module — Compliance Audit

**Branch**: `044-wishlist-audit` | **Date**: 2026-07-09 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/044-wishlist-audit/spec.md`

## Summary

Wishlist is a mature, fully-implemented module with correct idempotency, item-cap
enforcement, transactional add, and a well-layered cross-module Cart contract. Two
real defects surfaced against sibling module `Cart` and against `Product`'s tenant
ownership model: (1) three of four controller actions let a missing tenant header
raise an uncaught `TypeError` (raw 500) instead of the standard error envelope, and
(2) nothing verifies a saved/moved variant's product belongs to the wishlist's own
tenant, allowing a foreign-tenant product into a buyer's wishlist and cart. This
plan closes both, plus a minor `declare(strict_types=1);` gap on 3 Provider files.
No schema change is required.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change)

**Primary Dependencies**: `nwidart/laravel-modules`, `prettus/laravel-repository`, `tucker-eric/eloquentfilter` — no new dependency.

**Storage**: MySQL/MariaDB. No new migration — both fixes are service/controller-layer logic changes against existing columns (`wishlists.tenant_id`, `wishlist_items.tenant_id`, `products.tenant_id` via the `variant.product` relation).

**Testing**: PHPUnit feature tests under `Modules/Wishlist/tests/Feature`, registered in `phpunit.xml` (module currently has zero test coverage — this plan establishes a baseline).

**Target Platform**: Existing Laravel API, User guard only (`auth:user-api`) — no Admin/Tenant/Vendor surface exists or is in scope (Phase 2 per docs).

**Performance Goals**: None targeted by this plan; existing eager-loading (`items.variant.product`, `items.variant.image`) is already correct and untouched.

**Constraints**: Zero behavior regression to the already-correct idempotent-add, item-cap, transaction, and move-to-cart flows.

**Scale/Scope**: Single module, 3 requirements (2 High, 1 Medium), 0 new migrations, 0 new config files.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** — REQ-044-002 directly closes a Critical-class gap (a cross-tenant product could enter a tenant-scoped wishlist and be moved into the wrong-tenant cart); this plan does not proceed without it, per Governance's rule that plans violating a NON-NEGOTIABLE principle (I) are rejected. REQ-044-001's 404-on-missing-tenant-header behavior also reinforces Principle I's "never from the request body" / clean-failure posture.
- **Principle II (Module-First Architecture)** — PASS; no layering change. The `moveToCart` → `CartServiceInterface` cross-module contract is already correctly DI-bound and stays untouched.
- **Principle III (Convention Over Invention)** — REQ-044-001's fix reuses `Cart`'s own existing null-tenant-check pattern verbatim rather than inventing a new one; REQ-044-002's fix reuses the existing `isAvailable()` badge convention.
- **Principle IV (Layered Guards and RBAC)** — PASS; User guard + no permission-key requirement for user-owned resources (consistent with sibling `Cart`). No Admin/Tenant/Vendor surface is in scope, per the spec's Out of Scope section.
- **Principle V (Migration Discipline)** — N/A; no migration in this plan.
- **Principle VI (API Surface Consistency)** — PASS; no route/name changes, only response-status/behavior fixes on existing routes.
- **Principle VII (Observability and Testability)** — REQ-044-001 and REQ-044-002 both get feature-test coverage (module currently has none); this plan adds the first tests for the module.

No violations requiring Complexity Tracking justification — REQ-044-002 (High, Principle I) is a mandatory, non-optional task per Governance.

## Project Structure

### Documentation (this feature)

```text
specs/044-wishlist-audit/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
└── tasks.md   # /speckit.tasks — not created here
```

### Source Code (repository root)

```text
Modules/Wishlist/
├── App/
│   ├── Http/
│   │   └── Controllers/User/WishlistController.php   # MODIFIED — null-tenant-id guard on store/destroy/moveToCart (REQ-044-001)
│   ├── Services/
│   │   └── WishlistService.php                        # MODIFIED — cross-tenant variant check in addItem() (REQ-044-002)
│   ├── Models/
│   │   └── WishlistItem.php                            # MODIFIED — isAvailable() extended to check variant.product.tenant_id (REQ-044-002)
│   ├── Exceptions/
│   │   └── WishlistItemNotFoundException.php           # REUSED — thrown for the cross-tenant-variant 404 case too (REQ-044-002)
│   └── Providers/
│       ├── WishlistServiceProvider.php                 # MODIFIED — add declare(strict_types=1); (REQ-044-003)
│       ├── RouteServiceProvider.php                    # MODIFIED — add declare(strict_types=1); (REQ-044-003)
│       └── EventServiceProvider.php                    # MODIFIED — add declare(strict_types=1); (REQ-044-003)
└── tests/Feature/   # NEW — WishlistControllerTest, WishlistTenantIsolationTest
```

**Structure Decision**: No new files or migrations. All changes are targeted edits to
the existing controller, service, and model, plus 3 one-line `declare(strict_types=1);`
additions. New PHPUnit feature tests are added under the module's existing
`tests/Feature/` directory (must be added to `phpunit.xml`'s testsuites if not
already present — confirm during `/speckit.tasks`).

## Complexity Tracking

*No Constitution Check violations requiring justification — REQ-044-002 resolves the one NON-NEGOTIABLE Principle I gate concern.*
