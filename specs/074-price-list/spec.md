# PriceList Module — Implementation (Replanned 2026-08-07)

> **Status**: Draft (replanned)
> **Spec Type**: IMPLEMENT
> **Tier**: 10 — Discovery, Growth, Storefront (per `specs/SPEC-KIT-BACKLOG.md`)
> **Feature ID**: 074
> **Module**: `Modules/PriceList/`

## Why this spec was replanned

The 2026-07-11 draft rested on a false premise — it proposed adding a new
`PriceListStage` to the Pricing pipeline "mirroring `GiftCardStage`/
`LoyaltyStage`." A live-code audit against `Modules/` disproved every part of
that premise:

1. **`GiftCardStage`/`LoyaltyStage` do not exist.** There is no `GiftCard` or
   `Loyalty` module. The real pipeline is **5 stages**: `BasePrice → FlashSale
   → Promotion → Coupon → Tax`.
2. **Price-list resolution is ALREADY wired.** `Modules\Pricing\App\Services\
   Stages\BasePriceStage` already injects `PriceListResolverInterface` and
   calls `resolve()` as its *first* priority (before tier pricing and the
   variant fallback). The `PriceListResolverInterface`, `PriceListResolver`,
   and `PriceListPrice` DTO all already exist and are bound in
   `PriceListServiceProvider` — landed by the `036-pricing-audit`. A new
   `PriceListStage` would **duplicate** this logic and break `BasePriceStage`.
3. **The real blockers are two documented bugs, not a missing stage.** The
   `036-pricing-audit` carried over a known defect verbatim and reported it for
   a follow-up spec: `PriceListResolver::resolve()` queries
   `->where('currency', $currency)` on `price_lists`, but the column is
   `currency_id` (FK to `currencies.code`) — so the lookup raises an SQL error
   on **every** resolution and price-list overrides have never applied.
   Separately, `$ctx->userGroupId` is **always `null`** at both production call
   sites (`PriceQuoteController::show()` and `CartService::resolveQuote()`)
   because no code anywhere maps a user to a group — the `user_group_members`
   pivot is completely unread/unwritten and `User` has no group relationship.
4. **The CRUD surface — the doc's primary deliverable — was an afterthought**
   (Phase 7 in the draft). No CRUD contracts, services, repositories,
   controllers, ACL, form requests, or resources exist today; only the
   models/filters/migrations/resolver exist.

**This is the follow-up spec the `036` audit asked for.** It makes the B2B
segmented-pricing feature actually work and ships the full Admin/Tenant CRUD
stack.

## Problem / Current State

`Modules/PriceList/` has:

- **3 real models** (`UserGroup`, `PriceList`, `PriceListItem`) + all 4
  migrations matching the doc's schema (no `UserGroupMember` model — the
  `user_group_members` pivot is accessed only via `UserGroup::users()`
  belongsToMany).
- **3 eloquentfilter filters** (`UserGroupFilter`, `PriceListFilter`,
  `PriceListItemFilter`) — already complete.
- **A resolver contract + impl + DTO** (`PriceListResolverInterface`,
  `PriceListResolver`, `PriceListPrice`) landed by `036` — the foundation to
  **fix and extend**, not throwaway.
- **Zero** CRUD layer: no service/repository interfaces, no CRUD services, no
  repositories, no controllers (Admin/Tenant dirs are `.gitkeep`-only), no ACL
  config, no form requests, no API resources.
- **A stray stub** `User/PriceListController.php` + an `apiResource` route in
  `user-api.php` — the doc's own Actors table shows User has no direct
  capability; removed in Phase 1.
- `vendor-api.php` is correctly empty — Vendor Admin is explicitly "(Phase 2)"
  per the doc's Business Feature Brief.

## Outcome

`documentation/modules/price-list.md`'s B2B segmented-pricing feature
**actually works**: the resolver's `currency`/`currency_id` bug is fixed;
user→group resolution is built and threaded through the two Pricing call
sites; `min_quantity` gating is enforced; and a full Admin/Tenant CRUD stack
(user groups + membership + price lists + items) ships, mirroring `FlashSale`
(`040`) — the closest sibling in the pricing domain.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Tenant Admin | `tenant-api` | User-group + price-list CRUD, membership sync, item bulk upsert | Own tenant |
| Platform Admin | `admin-api` | Cross-tenant user-group oversight (read-only index) | All tenants |

Vendor Admin has no capability in this MVP — confirmed correct per the Brief's
explicit "(Phase 2)" marking. User has no direct capability — they simply see
the resolved price their segment produces via `Modules\Pricing`'s
`PriceQuoteController` (no dedicated PriceList user surface).

## User Stories

- As a **Tenant Admin**, I want to define a "Wholesale −20%, min qty 10" price
  list for my `wholesale` group, so that B2B customers automatically see their
  negotiated price.
- As a **Tenant Admin**, I want an expired price list to stop applying
  immediately, so a promotional wholesale rate doesn't linger past its window.
- As a **Customer** in a price-list-eligible group, I want to simply see my
  price — never which list or rule produced it — so pricing logic isn't
  exposed.

## Functional Requirements

### REQ-074-001 — Currency resolution bug fix (Critical)

`PriceListResolver::resolve()` filters `price_lists` on the non-existent
`currency` column; the table stores `currency_id` (FK). The lookup MUST resolve
the currency FK from the incoming ISO `code` string (e.g. `'USD'`) via the
`currencies` table, so overrides stop raising an SQL error and start matching.
- Acceptance: resolving a price for an existing list whose currency matches
  the context returns the override; a list on a different currency is never
  matched.

### REQ-074-002 — User→group resolution (Critical)

No code today maps a user to a user group; `$ctx->userGroupId` is always
`null`. The resolver contract MUST take `?int $userId` and resolve the user's
group(s) **internally** inside PriceList (the data owner, per constitution
Principle II — Pricing must not import PriceList models). `BasePriceStage`
MUST pass `$ctx->userId`.
- Acceptance: a user in a group whose list targets the variant resolves the
  override; a user with no membership resolves no group-scoped list
  (`null`, falls through). A `NULL user_group_id` list (tenant-wide per the
  doc's schema note) applies to any authenticated user.

### REQ-074-003 — Minimum-quantity gating

A new `price_list_items.min_quantity` (nullable, default `1`) MUST be met by
the cart line's quantity for the override to apply. The resolver contract MUST
accept an `int $quantity` and the item lookup MUST filter
`min_quantity <= $quantity`.
- Acceptance: an item with `min_quantity = 10` never applies at quantity 5;
  applies at 10+.

### REQ-074-004 — Expiry drops out immediately

A list past its `valid_to` (or before `valid_from`) never applies. Both
conditions are checked at resolution time against `$evaluatedAt`, never cached
past the window.
- Acceptance: updating `valid_to` to yesterday makes the next `resolve()` call
  return `null`.

### REQ-074-005 — Segment-leakage prevention

No API response or price-resolution payload ever exposes which price list
or user group produced a resolved price. Only the final numeric price crosses
to the client.
- Acceptance: a resolved-price response contains no `price_list_id`,
  `user_group_id`, or list/group name.

### REQ-074-006 — User-group CRUD & membership

Tenant Admin can create/read/update/delete tenant-scoped user groups and
sync their membership. `tenant_id` always comes from the resolved auth
context, never the request body; cross-tenant access returns **404**.
- Acceptance: a tenant cannot see, create for, or mutate another tenant's
  groups; members can be added/removed in one call.

### REQ-074-007 — Price-list CRUD & bulk item upsert

Tenant Admin can create/read/update/delete tenant-scoped price lists and
bulk-upsert their items on `(price_list_id, variant_id)` uniqueness in one
call (`syncItems`).
- Acceptance: submitting 50 items in one call results in exactly 50 rows
  (upserted, not duplicated); a repeat call with changed prices updates in
  place.

## Compliance Gaps Closed

| Gap | Source | Severity |
|---|---|---|
| Resolver queries non-existent `currency` column → SQL error on every resolution (price lists never apply) | `036`-audit documented defect | Critical |
| `$ctx->userGroupId` always `null` — no user→group resolution; `user_group_members` pivot entirely unused | Live-code audit | Critical |
| `min_quantity` missing from `price_list_items` despite MVP acceptance criterion demanding it | Doc spec | High |
| No CRUD layer (services/repos/controllers/ACL/requests/resources) — doc's primary deliverable absent | Live-code audit | High |
| Stray `User/PriceListController` stub + `user-api` route despite Actors table showing no user capability | Scope mismatch | Low |

## Success Criteria

- A price-list override never applies to a user outside its target group.
- An expired price list never applies, immediately upon expiry.
- A price-list-derived price is never distinguishable from a regular price in
  any client-facing response.
- A `min_quantity`-gated item never discounts below its threshold.
- Resolving a price for a matching, active, in-window, group-targeted list
  returns the override (today it raises an SQL error / never matches).
- Tenant Admin can fully manage groups, membership, lists, and items across
  Admin/Tenant surfaces; cross-tenant access returns 404.

## Tenant Isolation Rules

- `user_groups`/`price_lists` are tenant-scoped via `tenant_id`; `price_list_items`
  inherit scope via `price_list_id → price_lists.tenant_id`; `user_group_members`
  inherit via `user_group_id → user_groups.tenant_id`. All `tenant_id` values
  come from resolved context, never the request body.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| `UserGroup` | A tenant-defined customer segment (wholesale, VIP, etc.) | Yes |
| `UserGroupMember` | A user's membership in a group (bare pivot, no model) | Yes (via parent) |
| `PriceList` | A tenant-scoped, currency-specific, time-bounded price override set for one group (nullable = tenant-wide) | Yes |
| `PriceListItem` | A per-variant override price within a list, with `min_quantity` | Yes (via parent) |

## Reference Modules

- **`FlashSale` (`040-flash-sale-audit`)** — exact template for the CRUD
  stack, the three-contract split (CRUD service vs nested-resource service vs
  resolver interface), lazy `resolvedTenantId()`, `requireTenantOwnership()`
  (cross-tenant → 404), per-surface controllers/requests/resources, ACL config
  shape.
- **`Pricing` (`036-pricing-audit`)** — confirms price-list resolution already
  lives in `BasePriceStage` (NOT a separate stage) and documents the `currency`
  bug this spec fixes.

## Documentation Sources

- `documentation/modules/price-list.md` (business requirements, resolution
  chain position, ACL keys, endpoints, schema)
- `.specify/memory/constitution.md` (Principles I–VII)
- `Modules/Pricing/App/Services/Stages/BasePriceStage.php` (where
  `PriceListResolverInterface::resolve()` is already consumed)
- `Modules/Pricing/App/Services/PriceResolver.php` (display cache key uses
  `userGroupId` as the segment dimension)

## Edge Cases

- A user in two groups, each with a matching list — resolved by `orderByDesc('id')`
  with a deterministic winner (latest list), never an ambiguous result.
- A price list with `user_group_id = NULL` — tenant-wide; applies to any
  authenticated user in that tenant, still subject to `min_quantity` and the
  validity window.
- A currency mismatch — lists on a different currency than the context never
  match (the fix makes this check actually work).

## Assumptions

- Full quantity-break tiers within one entry (the doc's harder, unresolved open
  decision) are deferred — `min_quantity` is a single threshold per item.
- Vendor-covered discount funding (the doc's "who funds tenant-wide discounts
  on vendor items?") is deferred — tenant lists apply uniformly to vendor
  products for now.
- "Bulk pricing tier" (resolution step 3 in the doc) refers to a capability
  outside this module — `product_prices` tier rows are already handled by
  `BasePriceStage` as its second priority; this spec only fixes/improves step 2.

## Dependencies

- **Requires**: `Pricing` (already consumes `PriceListResolverInterface` —
  small wiring change to pass `userId`/`quantity`), `User` (membership targets
  `users.id`), `Currency` (FK target for the currency fix).
- **Enables**: Nothing further in this rollout.

## Out of Scope

- A new `PriceListStage` — resolution already lives in `BasePriceStage`.
- Full quantity-break tiers within one entry — deferred per Assumptions.
- Vendor price lists (Phase 2, per the Brief's Actors table).
- Vendor-consent/funding mechanism for tenant-wide discounts — deferred.
- Replacing `userGroupId` with `userId` on `PriceContext` itself — only the
  resolver contract and the two call-site args change; `PriceContext` keeps its
  `userGroupId` property for forward compatibility (it stays unused/null).

## Clarifications

_(none — the live-code audit and the doc's own explicit MVP acceptance criteria
resolve all scope boundaries without a `/speckit.clarify` question)_
