# Research: PriceList Module Implementation (Replanned 2026-08-07)

## R1 — The `currency` / `currency_id` defect (Critical)

**Decision**: Replace `->where('currency', $currency)` in
`PriceListResolver::resolve()` with a join/subquery resolving `currency_id`
from `currencies.code`.

**Evidence**: `price_lists` migration declares `currency_id` (FK →
`currencies.id`, `onDelete('restrict')`); the `Currency` model's `$fillable`
includes `code` (string(10), unique). The resolver's own docblock (lines
21–27) flags this as a deliberately-carried-over defect from `036-pricing-audit`,
which deferred the fix because "fixing it would make price-list overrides
start applying for the first time — a real pricing-behaviour change, outside
this audit's scope." **This spec is that follow-up.**

**Rationale**: The defect makes the entire feature inert. The fix is
scoped exactly to what the doc needs: match lists whose currency equals the
context currency. Implemented as a `whereHas('currency', fn($q) =>
$q->where('code', $currency))` on the `PriceList` query, reusing the existing
`currency()` BelongsTo relationship we add to the model (or a `whereIn` with a
sub-select) — no schema change, no migration.

**Alternatives considered**: (a) Store a denormalized `currency` string column
on `price_lists` — rejected, duplicates the FK and invites drift. (b) Change
`PriceContext` to carry `currencyId` instead of `code` — rejected, `code` is
the established cross-module currency identifier and `Currency`'s `code` is
unique.

## R2 — User→group resolution: `userId` on the contract, groups resolved inside PriceList

**Decision**: Change `PriceListResolverInterface::resolve()`'s 4th argument
from `?int $userGroupId` to `?int $userId`. `PriceListResolver` resolves the
user's group membership internally by querying `user_group_members` (scoped to
the tenant) and applies `whereIn('user_group_id', $groupIds)` (plus the
tenant-wide `NULL user_group_id` case).

**Evidence**: A full codebase trace shows `$ctx->userGroupId` is **always
`null`** at both production call sites — `PriceQuoteController::show()` and
`CartService::resolveQuote()` never pass it. There is **no code anywhere**
mapping a user to a group (`getGroupForUser`/`resolveUserGroup`/etc. return
zero matches). The `user_group_members` pivot table is completely unread/
unwritten in real code; the `User` model has no `userGroups()` relationship.

**Rationale**: Moving resolution inside PriceList (the data owner) is the
constitutionally-correct fix — it keeps Pricing's dependency on a scalar-only
interface (`PriceListResolverInterface`) and avoids Pricing importing
PriceList's Eloquent models (Principle II). The change is minimal at the call
sites: `BasePriceStage` already has `$ctx->userId`, it just passes that instead
of `$ctx->userGroupId`.

**Alternatives considered**: (a) Build a separate `UserGroupResolverInterface`
consumed by `PriceQuoteController`/`CartService` to populate
`$ctx->userGroupId` before resolving — rejected, spreads the concept across
two modules and forces Cart/Pricing to learn about user groups. (b) Repurpose
`$ctx->userGroupId` and resolve it upstream — rejected, requires touching both
call sites AND keeping the always-null property. The chosen approach touches
one call site argument and centralizes all group logic in PriceList.

## R3 — Resolution stays in `BasePriceStage` (no new stage)

**Decision**: Keep price-list resolution in `BasePriceStage` (where it already
is). Do NOT add a `PriceListStage`.

**Evidence**: `Modules/Pricing/App/Services/Stages/BasePriceStage.php` already
injects `PriceListResolverInterface` and calls `resolve()` as its **first**
priority (lines 72–82), before tier pricing and the variant fallback. The real
pipeline is 5 stages: `BasePrice → FlashSale → Promotion → Coupon → Tax`.
There is no `GiftCardStage`/`LoyaltyStage` (no such modules exist) — the 2026-
07-11 draft's cited "precedent" was fictional. Existing Pricing tests pin
`source['base']['rule'] === 'price_list'` for matched variants; extracting to
a new stage would break those tests and duplicate working logic.

**Rationale**: The doc's "Price Resolution Integration" section describes a
numbered *position* in the chain, not a requirement for a separate stage class.
`BasePriceStage` already honors that position (price list is the first base-
price candidate). The minimal, correct fix is to repair the resolver that
stage already calls.

## R4 — `min_quantity` gating

**Decision**: Add `price_list_items.min_quantity` (unsignedInteger, nullable,
default `1`); thread `int $quantity` through the resolver; item lookup adds
`->where('min_quantity', '<=', $quantity)`.

**Evidence**: The doc's own MVP acceptance criterion: "`min_quantity` honored
per line." The column is absent from the original migration.

**Rationale**: Default `1` preserves backward compatibility for any
seeded/fixture rows (a single-unit line always meets threshold `1`). Nullable
for the migration to apply cleanly to existing rows. Single-threshold per item
— the doc's harder "quantity-break tiers within one entry" open decision stays
deferred.

## R5 — Segment-leakage prevention

**Decision**: The resolver returns a plain `PriceListPrice` DTO (`price`,
`priceListId`) used only internally by `BasePriceStage`. The `priceListId` is
never serialized into any client-facing `PriceQuote.source` that reaches an API
response — `PriceQuoteResource` exposes only monetary fields and aggregate
discount context. Admin/Tenant PriceList resources DO expose list/group ids
(the tenant admin owns that data), but no *resolved-price* response does.

**Evidence**: The doc's named risk: "segment leakage (never expose which list
won to the client)."

## R6 — Display cache segment: `userId` not `userGroupId`

**Decision**: `PriceResolver::displayCacheKey()` keys the display-price cache
by `userId` (was `userGroupId`, which was always `null` → every user shared
the `'guest'` slot).

**Evidence**: `PriceResolver.php:155-160` — `$segment = $ctx->userGroupId ??
'guest'`. Since `userGroupId` is always null, two users in different groups
would share a cached display price — a real cross-segment leak risk once
overrides apply.

**Rationale**: With resolution now driven by `userId`, the cache must segment
the same way. Guests (no `userId`) still share the `'guest'` slot, which is
correct (guests never resolve group-scoped lists).
