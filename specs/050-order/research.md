# Research: Order Module Implementation

No `NEEDS CLARIFICATION` markers remain — all three of the doc's own open
decisions were resolved in `/speckit.clarify`. This file documents the
remaining implementation-pattern decisions.

## Decision: Checkout idempotency mechanism

**Decision**: `CheckoutServiceInterface::checkout()` accepts a caller-supplied
`idempotency_key` (string, required). `CheckoutService` first checks for an
existing `Order` with `(tenant_id, user_id, idempotency_key)` inside a
`DB::transaction()` with a `lockForUpdate()`-guarded lookup (mirroring
Cart's own `getOrCreateForUser()` race-closing precedent) — if found,
returns that order immediately without repeating any of the 8 steps; if not
found, proceeds and stores the key on the new `Order` row.

**Rationale**: This is the exact concurrency-safety shape already validated
in this codebase (`Cart::getOrCreateForUser()`), applied to the new
checkout-idempotency requirement. A dedicated `idempotency_key` column on
`orders` (nullable, unique per `(tenant_id, idempotency_key)`) is the
simplest correct mechanism — no new table needed.

**Alternatives considered**: A separate `checkout_idempotency_keys` table
mapping key → order_id — rejected as unneeded complexity; a single nullable
unique column on `orders` itself is sufficient and keeps the lookup a single
indexed query.

## Decision: `PaymentInitiatorInterface` shape

**Decision**: `PaymentInitiatorInterface::initiate(Order $order): PaymentInitiationResult`
— a single method, called as checkout's step 7. `PaymentInitiationResult`
carries `status` (`succeeded`/`pending`/`failed`), an optional
`redirect_url` (for hosted-checkout gateways), and an optional
`gateway_reference`. When no binding exists yet (Payment/051 not
implemented), `CheckoutService` catches the resulting
`BindingResolutionException`, wraps it in `FeatureUnavailableException`
(reusing Cart's own exception class/pattern), and the order is created in
`pending` with `payment_status = pending` — checkout does not hard-fail,
matching the doc's own atomicity risk note ("never charge without an order
row existing first").

**Rationale**: Mirrors `Cart::resolveCoupon()`/`resolveShipping()`'s lazy-port
resolution exactly — same try/catch shape, same fallback philosophy
(degrade gracefully, don't block the whole flow on an optional integration).

**Alternatives considered**: Making Payment a hard dependency of this spec
(i.e., blocking 050 until 051 exists) — rejected: the tier's own dependency
notes explicitly sequence Payment *after* Order, meaning Order must be
independently completable and testable first.

## Decision: Status-transition enforcement location

**Decision**: The transition graph (REQ-050-003) and the actor-restriction
rule (Tenant-only cancellation past `processing`, per Clarifications) both
live in `OrderService::updateStatus(Order $order, OrderStatus $to, $actor,
?string $comment)` as a single authoritative table-driven check
(`array<OrderStatus, array{allowed: OrderStatus[], actorRestrictions: array<OrderStatus, string[]>}>`),
not scattered `if` conditions — so the whole graph is readable and testable
in one place.

**Rationale**: A single declarative transition table is the standard
approach for state machines and keeps the constitution's "convention over
invention" intent — the whole graph, including the actor restriction, is
visible in one data structure rather than requiring a reader to trace
multiple branches.

**Alternatives considered**: Enforcing the actor restriction only at the
Controller layer (checking guard type before calling the Service) — rejected:
the constitution's layering rule keeps business rules in the Service, and a
future non-HTTP caller (e.g. a scheduled job) should get the same protection
without relying on controller-level gatekeeping.

## Decision: Vendor buyer-PII redaction implementation

**Decision**: `Vendor\OrderResource`/`Vendor\OrderItemResource` are separate
resource classes from the Tenant/Admin equivalents (not a single resource
with conditional fields) — they simply never reference `email`/`phone` at
all, rather than computing and then hiding them.

**Rationale**: A resource that never touches the field can't leak it via a
future refactor mistake (e.g. someone adding a debug field that
accidentally includes the whole model). Matches the project's established
convention of per-surface Resource classes (`resources/{Admin,Tenant,Vendor,User}/<Entity>/`).

**Alternatives considered**: One shared resource with a `$request->user()`-based
conditional (`when(...)`) — rejected: relies on runtime branching to enforce
a security-relevant redaction, which is more fragile than the field simply
not existing in the Vendor resource's `toArray()` at all.

## Decision: Vendor order-item scoping query

**Decision**: `OrderItemRepository` (or a query scope on `OrderItem`)
provides a `whereOwnedByVendor(int $vendorId, int $tenantId)` method doing
the same join Shipping/Inventory already use:
`whereHas('variant.product', fn ($q) => $q->where('vendor_id', $vendorId)->where('tenant_id', $tenantId))`
(or the raw `DB::table` join equivalent for list-query performance), reused
by all Vendor-guard order endpoints.

**Rationale**: Per Clarifications, no new column — the join-based approach
already proven correct and performant enough in Shipping's/Inventory's own
audits is reused verbatim rather than re-derived.

**Alternatives considered**: A materialized view or cached vendor-item
mapping table — rejected as premature optimization; no performance problem
has been observed or is anticipated at this stage in any sibling module
using the same join pattern.

## Decision: Test coverage scope

**Decision**: `CheckoutServiceTest.php` (happy path, insufficient-stock
abort with no partial state, idempotency-key replay, concurrent double-submit),
`OrderStatusTransitionTest.php` (every allowed transition + every disallowed
transition + the Tenant-only cancellation-after-processing rule),
`VendorOrderScopingTest.php` (404 on cross-vendor/cross-tenant, PII redaction
verified absent from the Vendor resource's serialized output),
`OrderCancellationTest.php` (cancellation triggers inventory release + coupon
release events, per the doc's `OrderCancelled` domain event listeners).

**Rationale**: This is a from-scratch module with zero existing tests and
the platform's most consequential business logic (money, inventory,
fulfillment) — full coverage from day one per Principle VII, with particular
weight on the two guarantees (atomicity, idempotency) that are hardest to
verify by inspection alone.

**Alternatives considered**: None — this is the baseline expected for a
module of this criticality.
