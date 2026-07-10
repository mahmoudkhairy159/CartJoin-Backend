# Research: Cart Module Audit

No `NEEDS CLARIFICATION` markers remain in the spec — the one architectural
ambiguity (report-only vs. auto-clamping `validate()`) was resolved in
`/speckit.clarify` and is recorded in spec.md's Clarifications section. Two
further decisions (cross-tenant HTTP status; legacy-item visibility) were
resolved by direct reuse of `044-wishlist-audit`'s already-clarified answers,
recorded as Assumptions rather than re-asked. This file documents the
remaining implementation-pattern decisions.

## Decision: Null-tenant-id guard placement

**Decision**: Add the identical `if ($tenantId === null) { return
$this->errorResponse(...) }` guard already used in `CartController::index()`,
`update()`, and `destroy()` to the 4 unguarded actions:
`store()`, `applyCoupon()`, `removeCoupon()`, `shippingEstimate()` — each
immediately after resolving `$tenantId = $this->resolveTenantId($request);`
and before calling `resolveCart()`.

**Rationale**: Three of Cart's own seven actions already do this correctly.
Copying the identical guard into the other four is the smallest possible
diff and requires no new abstraction (Constitution Principle III). This is
the same fix shape `044-wishlist-audit` applies to Wishlist — both modules
converge on one pattern, owned independently by each module's own controller
(no shared trait is introduced, per that spec's own "alternatives considered"
reasoning against premature abstraction for a 2-module duplication).

**Alternatives considered**: Same as `044-wishlist-audit`'s research.md —
loosening `getOrCreateForUser`'s signature, or extracting a shared trait —
both rejected for the same reasons (pushes an HTTP-layer concern into the
service; premature abstraction for 2 modules).

## Decision: Cross-tenant variant check location

**Decision**: Enforce the tenant match in `CartService::addItem()` (query
`variant.product.tenant_id` before the stock-clamp/insert logic) and in
`CartItem::isAvailable()`/`issues()` (extend both to also require
`$this->variant->product->tenant_id === $this->tenant_id`, adding a
`product-cross-tenant`-class issue code when it fails), reusing
`CartItemNotFoundException` for the add-time 404 — mirroring
`044-wishlist-audit`'s `WishlistItemNotFoundException` reuse exactly.

**Rationale**: `addItem()` is the sole write path (the controller never
bypasses the service). `isAvailable()`/`issues()` are the sole read-time gate
already used by both the cart resource (for the badge) and `validate()` (for
checkout-blocking) — extending them once closes the legacy-data half of the
gap for both call sites simultaneously.

**Alternatives considered**: Same as `044-wishlist-audit` — a global tenant
scope (rejected per the constitution's Tenant Isolation Mandate deferring
`BelongsToTenant` rollout) and a DB-level constraint (rejected — `variant_id`
is deliberately FK-less, and cross-table tenant-match isn't expressible at
the schema level anyway).

## Decision: Stock-integrity check implementation

**Decision**: Add an `insufficient-stock` issue code to `CartItem::issues()`,
computed by calling the already-injected `InventoryServiceInterface::getBalance()`
for the item's `variant_id`/`tenant_id` and comparing `quantity` against
`available`. Per the clarified answer, this is a pure read — no quantity
mutation.

**Rationale**: Reuses the exact same inventory port `CartService::clampQuantity()`
already calls at add/update time — no new dependency, no new contract.
Placing it in `issues()` (rather than duplicating logic in `validate()`)
keeps the "what's wrong with this line" logic in one place, matching the
existing pattern for the other three issue codes.

**Alternatives considered**: Re-running `clampQuantity()`'s full logic inside
`validate()` and auto-correcting — rejected per the clarified answer (report-only).
Checking stock only in `CartService::validate()` directly (bypassing
`issues()`) — rejected because it would fork the "what's wrong with this
line" logic across two places instead of one, and the cart resource's
existing per-line badge display already reads `issues()`, not `validate()`,
so a `validate()`-only check would be invisible until checkout time instead
of visible on every `GET /cart`.

## Decision: `max_items` enforcement location

**Decision**: Enforce in `CartService::addItem()`, mirroring Wishlist's
`addItem()` cap check exactly: count current distinct `cart_items` rows
before inserting a genuinely new line (an existing-variant quantity bump does
not count against the cap), throw when at `config('cart.max_items', 50)`.

**Rationale**: Direct reuse of Wishlist's already-established, already-clarified
convention (transaction-wrapped count-then-insert) — no new pattern.

**Alternatives considered**: A database-level trigger or check constraint —
rejected for the same reasons the constitution assigns cardinality business
rules to the Service layer, not the schema (same reasoning as Wishlist's
research.md).

## Decision: Test coverage scope

**Decision**: Add `Modules/Cart/tests/Feature/CartControllerTest.php`
(401/404/422/200/201 matrix across all 7 endpoints),
`CartTenantIsolationTest.php` (REQ-045-002), and `CartStockIntegrityTest.php`
(REQ-045-003, REQ-045-004). Confirm `Modules/Cart/tests` is added to
`phpunit.xml`'s testsuites (currently **absent** — verified via `grep -n
"Cart" phpunit.xml` returning no match).

**Rationale**: Matches the `test-writer` agent's established project pattern
and `044-wishlist-audit`'s own test-scope decision; closes Principle VII's
"every public service method SHOULD be coverable" for a module with zero
existing tests.

**Alternatives considered**: Unit-testing `CartService` with mocked
repositories/inventory — deferred; feature tests exercise the real guard +
tenant-resolution + inventory-port chain end-to-end, the higher-value gap to
close first.
