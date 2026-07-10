# Research: Currency Module Audit

## R1 — Confirming the cross-module Model reach-through

**Decision**: Treat this as a confirmed Medium-severity architecture defect.

**Evidence**: `Modules/Cart/App/Services/CartService.php` imports
`Modules\Currency\App\Models\Currency` at the top of the file and, inside
`resolveCurrencyId()`, runs `Currency::where('code', $code)->first() ??
Currency::query()->orderBy('id')->first()`. `Modules\Currency\App\Contracts\
CurrencyServiceInterface::findByCode(string $code)` already exists and
performs the equivalent lookup through the proper layered stack
(Controller pattern notwithstanding — Cart is a Service-to-Service consumer
here) — Cart bypasses it entirely.

**Rationale**: Same class of violation as Tax/Pricing (054) — a consumer
module reaching into a producer module's Model layer instead of its exposed
Service contract. The constitution's Module-First Architecture principle
exists precisely to prevent this: it means any future change to Currency's
internal query logic (e.g. adding `is_active` filtering, soft-deactivation
semantics) would silently fail to apply to Cart's currency resolution, since
Cart has its own separate, unmanaged copy of the query logic.

**Alternatives considered**: Leave Cart's direct query as-is since it's
"just a read" — rejected; the constitution's Principle II makes no
read/write distinction, and the whole point of a producer-owned interface is
that the producer can evolve its own internal query logic without hunting
down every cross-module copy.

## R2 — Contract change: reuse vs. new interface

**Decision**: Add one no-throw fallback method to the *existing*
`CurrencyServiceInterface`, rather than building a new interface (unlike
Tax's `TaxResolverInterface`, which didn't exist at all before).

**Rationale**: `findByCode()` already does 90% of what Cart needs. The only
gap is that Cart's current fallback ("if the configured code doesn't exist,
use the first currency row instead") has no throw-free equivalent on the
interface today. Extending the existing interface with one more method is
simpler and more consistent than introducing a second, parallel resolution
interface for what is really one capability (currency resolution with
graceful degradation).

**Alternatives considered**: Have Cart catch `findByCode()`'s thrown
exception and then call a second interface method for "get any active
currency" — rejected as more convoluted than a single purpose-built method
that encodes the fallback semantics once, in the producer, where the
"what counts as a valid fallback" business rule actually belongs.

## R3 — Preserving exact fallback behavior

**Decision**: The new fallback method matches Cart's existing fallback
exactly: prefer the configured default code if it exists, otherwise return
the first `currencies` row ordered by `id` — no `is_active` filtering added,
since today's code doesn't filter by it either.

**Rationale**: This is a defect-closing audit, not a behavior-improvement
task. Introducing an `is_active` filter now would be a scope-creeping
behavior change riding along with an architecture fix — if today's fallback
can silently select an inactive currency, that's a separate, currently-latent
question the doc/business owner would need to weigh in on, not something to
quietly fix inside a Module-First Architecture compliance pass.

**Alternatives considered**: Add `is_active` filtering to the new fallback
method while doing this fix, since "it's obviously more correct" — rejected;
flagged instead as a candidate follow-up outside this spec's scope (see
Out of Scope), keeping this audit's blast radius to exactly the confirmed
architecture defect.

## R4 — Documentation drift correction scope

**Decision**: Correct only the specific stale "still planned" line for Cart
in `documentation/modules/currency.md`; leave the rest of the doc's "still
planned" list (Order, Payment, PriceList, GiftCard, Wallet, SettlementPayout,
ShippingProvider) as-is, since this rollout's own tier tracking confirms
those modules' actual current implementation status independently (some are
now real per Tier 7/8, some remain scaffolded) and a full doc rewrite is
out of scope for this narrowly-targeted audit.

**Rationale**: Matches this rollout's established pattern of correcting only
the specific doc-drift finding surfaced by the audit, not performing a
speculative full doc rewrite untethered to a verified code check for every
other listed module.
