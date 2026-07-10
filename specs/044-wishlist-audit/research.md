# Research: Wishlist Module Audit

No `NEEDS CLARIFICATION` markers remain in the spec — both ambiguities (HTTP
status for cross-tenant add; visibility of legacy cross-tenant items) were
resolved in `/speckit.clarify` and are recorded in spec.md's Clarifications
section. This file documents the implementation-pattern decisions made while
translating the spec's requirements into concrete code changes.

## Decision: Null-tenant-id guard placement

**Decision**: Add the same `if ($tenantId === null) { return $this->errorResponse(...) }`
guard used in `Cart\CartController::index/store/update/destroy` to
`WishlistController::store()`, `destroy()`, and `moveToCart()`, immediately
after resolving `$tenantId = $this->resolveTenantId($request);` and before
calling `resolveWishlist()`.

**Rationale**: `WishlistController::index()` already does this correctly.
Copying the identical guard into the other three actions is the smallest
possible diff, requires no new abstraction, and matches Constitution Principle
III ("reuse the established patterns rather than introducing new ones") using
the module's own sibling as the pattern source, per the spec's Reference
Modules section.

**Alternatives considered**:
- *Loosen `getOrCreateForUser(int $userId, int $tenantId)` to accept
  `?int $tenantId` and return early* — rejected: pushes a controller-level
  concern (missing HTTP context) into the service layer, and the
  `WishlistServiceInterface` contract should keep a hard `int` guarantee for
  every other caller (e.g. tests, future internal callers).
- *A shared `resolveTenantIdOrFail()` trait across Cart and Wishlist* —
  rejected as premature abstraction for a 2-module, 4-line duplication (violates
  "don't design for hypothetical future requirements"); worth revisiting only if
  a third sibling repeats the same pattern.

## Decision: Cross-tenant variant check location

**Decision**: Enforce the tenant match in `WishlistService::addItem()` (query
`variant.product.tenant_id` before creating the item) **and** in
`WishlistItem::isAvailable()` (extend the existing boolean chain to also
require `$this->variant->product->tenant_id === $this->tenant_id`), reusing
the existing `WishlistItemNotFoundException` for the add-time 404 per the
spec's clarified answer.

**Rationale**: `addItem()` is the single write path for new items (the
controller does not bypass the service), so gating there closes the
new-data half of the gap. `isAvailable()` is the single read-time gate already
used by both `list()` (via the resource, for the "unavailable" badge) and
`moveToCart()` (to block the move) — extending it in one place closes the
legacy-data half of the gap for both call sites simultaneously, with no
duplicated condition logic.

**Alternatives considered**:
- *A global scope on `WishlistItem` filtering by tenant match* — rejected:
  the constitution's Tenant Isolation Mandate explicitly defers the
  `BelongsToTenant` global-scope rollout to a dedicated platform-wide effort;
  introducing one ad hoc, module-local global scope here would contradict "every
  new module MUST be written so it can adopt the global scope without a
  rewrite" without actually being that adoption.
- *A database-level check constraint or trigger* — rejected: the project's
  `variant_id` column is deliberately FK-less ("soft reference... survives
  hard-deletion"), and a DB constraint can't express a cross-table tenant-match
  rule portably; this is exactly the kind of business rule the constitution
  assigns to the Service layer, not the schema.

## Decision: Test coverage scope

**Decision**: Add `Modules/Wishlist/tests/Feature/WishlistControllerTest.php`
covering the 401/404/422/200/201 matrix for all 4 endpoints, plus a focused
`WishlistTenantIsolationTest.php` for REQ-044-002 (cross-tenant add rejected,
cross-tenant legacy item badged unavailable and blocked from move-to-cart).
Confirm `Modules/Wishlist/tests` is added to `phpunit.xml`'s testsuites (it is
currently **absent** — verified via `grep -n "Wishlist" phpunit.xml`
returning no match), since the constitution notes new module test directories
are not auto-discovered.

**Rationale**: Matches the `test-writer` agent's established pattern for this
project (auth/authz/validation/success/edge-case coverage) and closes
Principle VII's "every public service method SHOULD be coverable by a feature
test" for a module that currently has zero tests.

**Alternatives considered**: Unit-testing `WishlistService` in isolation with
mocked repositories — deferred as a "nice to have" once feature-test coverage
exists; feature tests exercise the real guard + permission + tenant-resolution
chain end-to-end, which is the higher-value gap to close first.
