# Research: Commission Module Implementation

## R1 — Resolving the product/category/vendor precedence contradiction

**Decision**: Rate resolution supports vendor-level rules (optionally
category-filtered) and a tenant-default rule; product-level rules are not
built.

**Evidence**: `commission_rules` migration columns: `tenant_id`, `vendor_id`
(nullable), `category_id` (nullable), `type`, `value`, `priority`, `status`
— no `product_id`. The doc's main "Rules" section claims precedence
"product > category > vendor > tenant default"; its own "Business Feature
Brief" section describes MVP scope as "vendor-tenant pivot override → tenant
default → platform default," explicitly deferring category-specific rules
to "Phase 2," and never mentions product-level rules at all outside the
contradicting main section.

**Rationale**: The schema settles this — there is no column to filter by
product, so a "product" precedence tier cannot exist today regardless of
what either doc section says. Since the Brief (the more detailed, MVP-scoped
section) doesn't even build category-level rules yet, building product-level
(a level *more* granular than the deferred category level) would directly
contradict the doc's own stated phasing.

**Alternatives considered**: Add a `product_id` column now to fully satisfy
the main section's literal precedence — rejected per Clarifications; this
is a larger feature scope decision than an IMPLEMENT-gap-closing spec should
make unilaterally, especially when it would leapfrog the doc's own
Phase-2-deferred category level.

## R2 — Namespace drift

**Decision**: Treat `Modules\Commission\App` (the real, implemented
namespace, confirmed via every actual model/filter file) as authoritative;
correct the doc's stale `Modules\MarketplaceOperations\App\Commission`
header.

**Rationale**: The doc's header almost certainly predates Commission being
split into its own standalone module from an earlier `MarketplaceOperations`
consolidation plan; the code has already moved on.

## R3 — Directly-callable calculation vs. event listener

**Decision**: `CommissionServiceInterface::calculate()` is directly callable,
not bound to a domain event.

**Rationale**: The doc's Key Workflow #1 describes an
`OnOrderItemConfirmedListener`, but no such event exists — Order (050) is
only specced (not implemented per this rollout's human-run-`/speckit.implement`
rule) and its own spec defines no domain events at all. Building an event
class and listener now, for an event nothing fires, would be speculative
infrastructure. A directly-callable service method lets a future, real
Order/Payment implementation invoke `calculate()` synchronously (or from
their own job/listener, if they choose to add one) without this spec
guessing at an event contract Order hasn't defined.

**Alternatives considered**: Define the event class inside Commission itself
(consumer-owned) so Order can fire it later — rejected as premature; unlike
`OrderReturn`'s consumption of `Refund`'s already-fully-specced
`RefundServiceInterface` (a concrete contract exists to bind against),
Order's own spec has no analogous concept yet, so there's nothing concrete
to anchor an event contract to.

## R4 — Refund clawback: lazy vs. hard dependency

**Decision**: `CommissionServiceInterface::reverse()` is called by Refund's
(052) webhook-confirmed success path once implemented; Commission itself
does not poll or subscribe to anything — Refund (specced, not yet built)
would resolve `CommissionServiceInterface` from the container when it exists,
wrapping resolution failure in its own `FeatureUnavailableException` if
Commission isn't bound (mirroring the direction OrderReturn (053) consumed
Refund, just with the roles of consumer/producer reversed here since
Commission is the one being built now and Refund is the not-yet-built
consumer of this contract).

**Rationale**: Matches the established "producer builds a stable contract;
whichever side is missing degrades lazily" convention — here Commission is
the producer being implemented, and it's Refund's future implementation
that will need to resolve `CommissionServiceInterface` lazily, not the
reverse.

## R5 — Platform default rate fallback

**Decision**: `commission.default_percentage` config value, read only when
no rule and no `tenant_vendors.commission_percentage`-bearing row resolves
anything usable (i.e., `tenant_vendors.commission_percentage` itself
defaults to `0`, which is itself already a usable value — the platform
config default is a true last-resort, e.g. for data integrity edge cases
where no `tenant_vendors` pivot row exists at all for a vendor/tenant pair
that otherwise should).

**Rationale**: Mirrors `053-order-return`'s `orderreturn.return_window_days`
interim-config pattern — a one-method read, isolated so a future
Settings-backed per-tenant value can replace it without a signature change.
