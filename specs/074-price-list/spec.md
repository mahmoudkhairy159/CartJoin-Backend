# PriceList Module — Implementation

> **Status**: Draft
> **Spec Type**: IMPLEMENT
> **Phase**: Discovery, Growth, Storefront (Tier 10, per `specs/SPEC-KIT-BACKLOG.md`)
> **Feature ID**: 074
> **Module**: `Modules/PriceList/`

## Overview

PriceList manages user groups and group-specific price lists, enabling B2B
pricing (wholesale, distributor, VIP segments) — applied as the second
step in the price resolution chain, right after flash sales. This is the
final module in this rollout's tier structure.

## Problem / Current State

`Modules/PriceList/` has real `UserGroup`/`UserGroupMember`/`PriceList`/
`PriceListItem` models with all 4 migrations matching the doc's schema,
plus filters — but zero Contracts/Services/Repositories/ACL. The only
wired controller (User guard) is a default Laravel resource-stub
`apiResource` route, despite the doc's own Business Feature Brief Actors
table showing User has no direct guard/capability at all ("—") — this
stray stub is removed, matching the pattern established throughout this
session. `vendor-api.php` is correctly empty — Vendor Admin is explicitly
"(Phase 2)" per the Brief, consistent with the main section's "Guards"
header listing only `admin-api`/`tenant-api`.

**Confirmed real schema gap.** The Brief's own MVP acceptance criterion
states "`min_quantity` honored per line" — but `price_list_items` has no
`min_quantity` column at all (confirmed via the migration). This spec adds
a nullable `min_quantity` column (default `1`) for the simple
single-threshold-per-item case, without resolving the Brief's separately-
listed, harder open decision about full quantity-break tiers *within* one
entry (multiple price breakpoints per item) — that stays deferred.

**Real pipeline integration.** This module integrates directly into
`Modules\Pricing`'s existing, real 6-stage `PriceResolver` pipeline
(confirmed via reading `PriceResolver.php`: currently
`BasePriceStage → FlashSaleStage → PromotionStage → CouponStage → TaxStage`)
per the doc's own explicitly numbered resolution order ("1. Active flash
sale, 2. Price list for user's group ← THIS MODULE, 3. Bulk pricing tier,
4. Regular price"). This spec adds a new `PriceListStage`, positioned
immediately after `FlashSaleStage`, mirroring the `GiftCardStage`/
`LoyaltyStage` precedent already established for adding a new stage to
this same real pipeline (Tier 8, `059`/`060`).

## Outcome

`Modules/PriceList` gains a full Controller→Service→Repository→Contract
stack for user-group management and price-list CRUD across Admin/Tenant
surfaces; a new `PriceListStage` resolving segment-and-validity-window
pricing (expired lists drop out without cache staleness, never exposing
which list won to the client, per the doc's own explicit segment-leakage
risk); `min_quantity` gating; and bulk price-list-item upsert.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Tenant Admin | `tenant-api` | User-group + price-list CRUD, membership, item bulk upsert | Own tenant |
| Platform Admin | `admin-api` | Cross-tenant user-group oversight | All tenants |

Vendor Admin has no capability in this MVP — confirmed correct per the
Brief's own explicit "(Phase 2)" marking. User has no direct capability —
the existing stray stub is removed; users simply see the resolved price
their segment produces, with no dedicated API surface of their own.

## User Stories

- As a **Tenant Admin**, I want to define a "Wholesale −20%, min qty 10" price list for my `wholesale` group, so that B2B customers automatically see their negotiated price.
- As a **Tenant Admin**, I want an expired price list to stop applying immediately, so that a promotional wholesale rate doesn't linger past its intended window.
- As a **Customer** in a price-list-eligible group, I want to simply see my price — never which list or rule produced it — so that pricing logic isn't exposed as a competitive or support-confusion surface.

## Functional Requirements

### User Group Management

**REQ-074-001**: `PriceListServiceInterface::createGroup()`/`addMembers()`/`getGroupForUser()` manage tenant-scoped user groups and their membership; a user belongs to at most the groups they're explicitly added to (no default-group auto-assignment beyond the schema's own `is_default` flag semantics).
- Acceptance: `getGroupForUser()` returns the correct group for a member; a user with no group membership resolves to no group (falls through to the default/regular price).

### Price List Resolution (New Pricing Stage)

**REQ-074-002**: A new `Pricing\PriceListStage`, positioned immediately after `FlashSaleStage`, calls `PriceListServiceInterface::resolvePrice(int $variantId, ?int $userId, int $tenantId): ?string` — returning the matching, currently-valid (`is_active`, within `valid_from`/`valid_to`), user-group-scoped override price, or `null` if none applies (falling through to the next stage); only when no flash sale already applied to that line.
- Acceptance: A price list past its `valid_to` date never applies, immediately upon expiry — no stale cached price persists past the validity window; a user not in the list's `user_group_id` never sees the override price.

### Minimum Quantity Gating

**REQ-074-003**: A `price_list_items.min_quantity` (new nullable column, default `1`) must be met by the cart line's quantity for that item's override price to apply; below the threshold, the stage falls through to the next resolution step.
- Acceptance: A wholesale price list item with `min_quantity = 10` never applies to a line with quantity 5; it applies at quantity 10 or more.

### Segment-Leakage Prevention

**REQ-074-004**: No API response or price-resolution payload ever exposes which price list (or user group) produced a resolved price — only the final numeric price is returned to the client.
- Acceptance: A resolved price response contains no `price_list_id`, `user_group_id`, or list name anywhere in its payload.

### Bulk Item Management

**REQ-074-005**: `PriceListServiceInterface::syncPriceListItems(int $priceListId, array $items): void` bulk-upserts `PriceListItem` rows for a list (`(price_list_id, variant_id)` uniqueness enforced), replacing or adding entries in one call rather than requiring one request per item.
- Acceptance: Submitting 50 items in one call results in exactly 50 `PriceListItem` rows (upserted, not duplicated) for that list.

## Compliance Gaps

| Gap | Source | Severity |
|---|---|---|
| Brief's own MVP acceptance criterion demands `min_quantity` gating, but no such column exists on `price_list_items` | Missing schema | High — resolved via new migration |
| A `User`-guard `apiResource` route + stub controller exists despite the Brief's own Actors table showing User has no direct capability | Scope/doc mismatch | Low |
| No `PriceListStage` exists in `Pricing`'s real pipeline despite the doc's own explicit numbered resolution-chain position for this module | Scope gap | Medium — resolved, mirrors GiftCard/Loyalty precedent |

## Success Criteria

- A price-list override never applies to a user outside its target group.
- An expired price list never applies, immediately upon expiry.
- A price-list-derived price is never distinguishable from a regular price in any client-facing response.
- A `min_quantity`-gated item never discounts below its configured threshold.

## Tenant Isolation Rules

- `user_groups`/`price_lists`/`price_list_items` (via parent) are all
  tenant-scoped via `tenant_id`, always resolved from context, never the
  request body.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| `UserGroup` | A tenant-defined customer segment (wholesale, VIP, etc.) | Yes |
| `UserGroupMember` | A user's membership in a group | Yes (via parent) |
| `PriceList` | A tenant-scoped, currency-specific, time-bounded price override set for one group | Yes |
| `PriceListItem` | A per-variant override price within a list, with `min_quantity` | Yes (via parent) |

## Reference Modules

- `GiftCard` (`059-gift-card`) / `Loyalty` (`060-loyalty`) — the "add a new stage to the real Pricing pipeline" precedent this spec's `PriceListStage` follows exactly.
- `Pricing` (`Modules/Pricing/App/Services/PriceResolver.php`) — the real, existing 6-stage pipeline this spec extends.

## Documentation Sources

- `documentation/modules/price-list.md`
- `.specify/memory/constitution.md`
- `Modules/Pricing/App/Services/PriceResolver.php` (confirms the real stage-pipeline pattern and current stage order)

## Edge Cases

- Two active, non-expired price lists both matching a user's groups (a user
  in two groups, each with a matching list) — resolved by priority with a
  recorded winner (per the Brief's own MVP acceptance criterion), never an
  ambiguous or randomly-chosen result.
- A price list with `user_group_id = NULL` (per the schema's own
  nullability) — per the doc's model table, this represents a tenant-wide
  list not scoped to any specific group; applies to any authenticated user
  in that tenant, still subject to `min_quantity` and validity-window
  checks.

## Assumptions

- Full quantity-break tiers within a single price-list entry (the Brief's
  own harder, unresolved open decision) are deferred — this spec's
  `min_quantity` is a single threshold per item, not a multi-tier
  schedule.
- Vendor-covered tenant-wide discounts (the Brief's own "who funds them?"
  open decision) are deferred entirely, consistent with Vendor price lists
  themselves being Phase 2 — tenant lists apply uniformly to vendor
  products for now, with no consent-flag mechanism built.
- "Bulk pricing tier" (step 3 in the doc's own numbered resolution chain)
  refers to a capability outside this module's own scope (no separate
  "bulk pricing tier" module exists in this rollout) — this spec's
  `PriceListStage` only implements step 2; step 3 is out of scope entirely,
  matching the absence of any such module in the codebase.

## Dependencies

- **Requires**: `Pricing` (already real, supplies the pipeline this spec extends), `User` (already real), `Currency` (already real, supplies `currency_id` FK).
- **Enables**: Nothing further in this rollout — this is the final module.

## Out of Scope

- Full quantity-break tiers within one price-list entry — deferred per Assumptions.
- Vendor price lists (Phase 2, per the Brief's own Actors table).
- Vendor-consent/funding mechanism for tenant-wide discounts on vendor products — deferred per Assumptions.
- "Bulk pricing tier" (resolution step 3) — no such module exists in this rollout; out of scope entirely.

## Clarifications

_(none — the doc's own explicit MVP acceptance criteria and numbered resolution-chain position resolve scope without requiring a `/speckit.clarify` question)_
