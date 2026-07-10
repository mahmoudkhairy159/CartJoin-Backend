# Research: Promotion Module Implementation

No `NEEDS CLARIFICATION` markers remain — the one architectural ambiguity
(single-best vs. combinable stacking) was resolved in `/speckit.clarify`. This
file documents the remaining implementation-pattern decisions.

## Decision: Contract ownership and shape

**Decision**: `PromotionResolverInterface` lives in
`Modules/Promotion/App/Contracts/`, with a single method
`resolve(PromotionCartContext $ctx): PromotionResolution` (or equivalent DTO
pair), returning an explicit applied/not-applied result carrying the reward
type, discount payload, `promotion_id`, `is_stackable`, and a reason string
for the not-applied case — matching the shape `Pricing`'s existing
`PromotionStage` already produces via `$quote->withSource('promotion', [...])`.

**Rationale**: Reuses the exact precedent already corrected for Coupon in
`042-coupon` (`CouponPriceResolverInterface`, owned by Coupon) and originally
established correctly by FlashSale (`FlashSalePriceResolverInterface`, owned
by FlashSale) — the producer module owns the interface. `PromotionStage`
already has a well-shaped output contract (the `withSource('promotion', [...])`
array); the new interface's return DTO should carry the same fields so the
stage's refactor is a like-for-like swap of "query models" for "call
resolver," not a redesign of the stage's own downstream logic.

**Alternatives considered**: Placing the interface in `Modules/Pricing/App/Contracts/`
(the original, now-known-wrong precedent claimed by Pricing's own spec 036
for Coupon) — rejected for the same reason `042-coupon` rejected it: the
actual, correct precedent (FlashSale) places the interface in the producer
module, not the consumer.

## Decision: Fixing the `status = true` bug within the same refactor

**Decision**: The status-comparison fix (`->where('status', 'active')` or,
once a `PromotionStatus` backed enum exists per Principle III's enum-helper
convention, `->where('status', PromotionStatus::Active->value)`) is made
*inside* the new `PromotionService`'s resolver implementation, not patched in
place inside `Pricing`'s `PromotionStage` first and then moved later.

**Rationale**: `PromotionStage` is being deleted/replaced by a resolver call
in this same spec — patching the bug in the soon-to-be-removed direct query
would be wasted, confusing work that produces a throwaway diff. Fixing it
once, in the new resolver, is both the correct fix location per REQ-046-003
and the only place needed per REQ-046-004.

**Alternatives considered**: Two separate commits (hotfix the enum bug in
Pricing immediately, then refactor later) — rejected: the constitution's
Development Workflow requires spec-first, planned work, and this bug has no
separate spec of its own; splitting it out would mean shipping an
unspec'd hotfix outside the pipeline this rollout is following.

## Decision: `PromotionStatus` backed enum

**Decision**: Introduce a `PromotionStatus` PHP 8.1+ backed (string) enum with
cases `Draft`, `Active`, `Ended`, `Cancelled` and the project's standard
helper set (`getValues`, `getNames`, `toArray`, `isValidValue`, `isValidName`,
`label()`), used by both the `Promotion` model's cast and the new resolver's
comparison — closing the root cause of the bug (a magic string/boolean
comparison against a raw enum column) rather than just patching the literal.

**Rationale**: Constitution Principle III mandates the standard enum-helper
set for backed enums; every other status-like field in mature modules in this
codebase (e.g. Coupon's `type`, Order's future status) follows this pattern.
Using an enum cast also makes a future `status = true` regression a
compile-time type error, not a silent runtime miss.

**Alternatives considered**: Leaving `status` as a raw string column comparison
(`->where('status', 'active')`) without introducing an enum — rejected as
inconsistent with the project's own Principle III convention for status-like
fields, and it would leave the door open for the same class of mistake
(comparing to a non-string value) to recur elsewhere in the module.

## Decision: Overlap validation implementation

**Decision**: `PromotionService::activate()` runs the overlap check
(`tenant_id` match, `priority` match, date-window overlap, either promotion
non-stackable) inside a `DB::transaction()` with a `lockForUpdate()` on the
candidate conflicting rows, mirroring `Cart::getOrCreateForUser()`'s
concurrency-safety precedent flagged in `045-cart-audit`'s Edge Cases.

**Rationale**: Two concurrent activation requests for conflicting promotions
is a realistic race (two admin users, or a retried request); a simple
pre-save `exists()` check without locking has the same TOCTOU gap Cart's own
precedent was built to close.

**Alternatives considered**: A unique database constraint on
`(tenant_id, priority)` for active promotions — rejected: the actual
uniqueness rule is conditional (only when both are marked non-stackable, and
only when date windows overlap), which isn't expressible as a simple unique
index; this belongs in the Service layer per Principle II.

## Decision: Redemption-write integration point

**Decision**: `PromotionService` exposes a `recordRedemption(PromotionRedemptionData $data): PromotionRedemption`
method for the Order module to call on confirmation, rather than Promotion
subscribing to an Order-confirmed event.

**Rationale**: Order (050, Tier 7, not yet specced) will define its own
confirmation workflow; a direct method call on an explicit interface is the
simplest integration point available today and matches how Cart's
`CouponEligibilityInterface`/`ShippingEstimatorInterface` are consumer-called
rather than event-driven. Revisit as an event if Order's own spec finds a
stronger reason for one (e.g. multiple modules needing to react to
confirmation) — out of scope to decide here.

**Alternatives considered**: An `OrderConfirmed` domain event with a
Promotion listener — deferred; no other module in this rollout has
established an event-driven cross-module pattern yet, and introducing one
here would be inventing a new convention (Principle III) for a single caller.

## Decision: Test coverage scope

**Decision**: `PromotionControllerTest.php` (Tenant CRUD 401/403/404/422/200/201
matrix), `PromotionActivationTest.php` (REQ-046-002's overlap validation,
including the race condition), `PromotionResolverTest.php` (REQ-046-003's
resolver logic in isolation — status/date/targeting eligibility — plus an
integration assertion that `PromotionStage` now calls the interface and no
longer imports Promotion's models). Confirm `Modules/Promotion/tests` is
added to `phpunit.xml`'s testsuites (currently **absent**).

**Rationale**: Matches this rollout's established test-scope pattern
(Wishlist 044, Cart 045) and specifically must include a regression test for
the fixed `status` bug, since it was live and undetected until this audit.

**Alternatives considered**: None — this is the minimum coverage needed to
prove both the new CRUD surface and the bug fix.
