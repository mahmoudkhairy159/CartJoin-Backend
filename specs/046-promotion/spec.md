# Promotion Module — Implementation

> **Status**: Draft
> **Spec Type**: IMPLEMENT
> **Phase**: Shopping phase (Tier 5, per `specs/SPEC-KIT-BACKLOG.md`)
> **Feature ID**: 046
> **Module**: `Modules/Promotion/`

## Overview

`Promotion` lets Tenant Admins define codeless, rule-based automatic discounts
(buy-X-get-Y, spend-and-save, category percentage-off) that apply to a
buyer's cart without a coupon code, distinct from `Coupon` (code-gated) and
`FlashSale` (time-boxed price override). Without it, tenants have no
merchandising lever beyond manual coupon codes, and `Pricing`'s
`PromotionStage` — which already exists and is wired into the pricing
pipeline as stage 4 of 6 — has nothing real to resolve against, since it
currently reaches directly into Promotion's Eloquent models rather than a
stable contract, and contains a live, currently-shipping bug that silently
misapplies promotions.

## Problem / Current State

`Modules/Promotion` is schema-and-model-complete but has zero business logic
layer, and the one piece of pipeline integration that already exists is broken:

- **Present**: migrations for `promotions`, `promotion_rules`,
  `promotion_rewards`, `promotion_redemptions` (dated 2026-06-20); Eloquent
  models with correct relations (`Promotion` has `rules()`/`rewards()`/
  `redemptions()`/`createdBy()` morph); `Filterable` filter classes for all
  four models; empty route files for `admin-api.php`, `tenant-api.php`,
  `vendor-api.php` (literally just `<?php`); a `user-api.php` wiring an empty
  `Route::apiResource('promotions', ...)` under `auth:user-api` to a
  `PromotionController` whose every method is either a stub `view()` call or
  an empty body — this is wrong scaffolding to remove, since the module's own
  docs (`documentation/modules/promotion.md`) put User strictly in the
  `public` guard, seeing only applied adjustments, "never the rule internals."
- **Missing entirely**: Contracts, Services, Repositories, Requests (all
  `.gitkeep`), Resources, ACL config (`config/acl.php`/`tenant_acl.php`/
  `vendor_acl.php` don't exist), tests. `PromotionServiceProvider` extends the
  bare `Nwidart\Modules\Support\ModuleServiceProvider` scaffold default with
  no `register()`/bind() override at all — no interface bindings exist.
- **Live, shipping bug in `Pricing`'s already-integrated stage**:
  `Modules\Pricing\App\Services\Stages\PromotionStage::__invoke()` queries
  `Promotion::where('status', true)->orderByDesc('priority')->first()` to
  find the active promotion to apply. The `promotions.status` column is a
  MySQL `enum('draft','active','ended','cancelled')` (declared in that order,
  giving MySQL's internal enum index `draft=1, active=2, ended=3,
  cancelled=4`). Comparing an enum column to PHP `true` binds as integer `1`
  in the query — which MySQL resolves against the enum's **index**, not the
  string value, so the query actually matches rows where `status = 'draft'`
  (index 1) and **never** matches `status = 'active'` (index 2). Today this
  stage can never correctly apply a genuinely active promotion, and would
  silently apply a draft one if any exist. This spec must fix the comparison
  to the literal string (or enum case, once one exists) `'active'`.
- **Cross-module blocker, self-documented in the code**: `PromotionStage`'s
  own docblock carries a `@todo`: "refactor when Modules\Promotion ships
  PromotionResolverInterface — replace the direct Promotion/PromotionRule/
  PromotionReward query with a contract call." This is the same
  Module-First Architecture violation already flagged and corrected for
  Coupon in `042-coupon` (`CouponPriceResolverInterface`, owned by Coupon,
  mirroring FlashSale's real pattern) — Promotion is the third and final
  sibling in this rollout to repeat and then close this exact violation.
- **Stacking policy has no real storage.** `PromotionStage::payloadField()`
  reads `$promotion->payload_json` to determine `is_stackable` — but
  `payload_json` exists only on `PromotionRule`/`PromotionReward`, never on
  `Promotion` itself (confirmed against the migration). This means
  `is_stackable` always silently falls back to its hardcoded default
  (`true`) — stacking is effectively unconfigurable today, matching the
  doc's own open TODO ("Define stacking policy: exclusive, combinable, best
  discount, or priority ordered") which this spec must resolve with a real
  column.
- **Redemption tracking is entirely unused.** `PromotionRedemption` exists as
  a migration and model but nothing anywhere writes to it — per-user/
  per-promotion usage limits (mentioned in the doc's Key Workflows section)
  have no enforcement path.

## Outcome

`Modules/Promotion` gains a full Controller→Service→Repository→Model stack
for Tenant Admin CRUD (create/update/activate/deactivate a promotion with
its rules and rewards); a `PromotionResolverInterface` contract (owned by
Promotion, mirroring Coupon's and FlashSale's now-corrected pattern) that
resolves the single best-eligible active promotion for a cart context in one
call; `Modules/Pricing`'s `PromotionStage` is updated to depend on this
interface instead of Promotion's Eloquent models directly, and its
`status = true` bug is fixed as part of the same change; a real `is_stackable`
column backs the stacking policy; redemption rows are written on order
confirmation so usage limits (if configured) are enforceable; baseline test
coverage exists.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Tenant Admin | `tenant-api` | Full Promotion CRUD (with rules/rewards) for own tenant, activate/deactivate, view redemption performance | Own tenant only |
| Customer | public | Sees the applied discount line in cart/checkout; never manages promotions directly | Own tenant (auto-scoped via cart context) |
| Vendor Admin | `vendor-api` | None in this spec (Phase 2 per documentation — vendor-funded promotions deferred) | N/A |

## User Stories

- As a **Tenant Admin**, I want **to create a "10% off Electronics over $100" promotion with a schedule and priority**, so that I can run automatic merchandising campaigns without issuing coupon codes.
- As a **Tenant Admin**, I want **overlapping exclusive promotions in the same priority window to be rejected at activation**, so that I don't accidentally create conflicting campaigns.
- As a **Customer**, I want **an eligible promotion to apply automatically in my cart and show as a labeled discount line**, so that I benefit from active merchandising without doing anything.
- As a **Customer**, I want **a cart-time-eligible promotion to be re-validated at checkout**, so that stale eligibility (e.g. dates changed, cart contents changed) never produces a wrong charge.
- As a **maintainer**, I want **`Pricing`'s `PromotionStage` to depend on a stable Promotion-owned contract instead of querying Promotion's Eloquent models directly**, so that Promotion's internal implementation can evolve without breaking Pricing, and so the currently-broken `status` comparison is fixed as part of one coherent change instead of patched in place inside a foreign module.

## Functional Requirements

### Promotion CRUD

**REQ-046-001**: Tenant Admins must be able to create, read, update, and
delete a promotion, each with: a name, a type, a status (draft/active/ended/
cancelled), an active date window, a priority, one or more rules (condition
type + payload), one or more rewards (reward type + payload), and a
stackability flag.
- Acceptance: Creating, editing, and deleting a promotion is scoped to the
  requesting Tenant Admin's own tenant; a cross-tenant promotion ID returns 404.

### Activation & Overlap Validation

**REQ-046-002**: Activating a promotion (transitioning `draft` → `active`)
must reject the transition if another `active` promotion in the same tenant
has the same `priority` and an overlapping date window and either promotion
is marked non-stackable/exclusive.
- Acceptance: Attempting to activate a conflicting promotion returns a clear
  validation error naming the conflicting promotion.

### Promotion Resolution (Pricing integration)

**REQ-046-003**: A `PromotionResolverInterface` (owned by `Modules/Promotion`)
must resolve the single best-eligible active promotion for a given cart
context (tenant, variant/product, cart subtotal, evaluation time) and return
either an applicable discount result or an explicit "not applicable" result
with a reason — performing the full eligibility check (status = literally
`active`, date window, product/category targeting, condition-type
matching) in one call. Only the single highest-priority eligible promotion
ever applies per cart (no combining/summing multiple promotions); a
promotion's `is_stackable` flag governs only whether it also suppresses the
later Coupon stage, matching `PromotionStage`'s existing selection behavior.
- Acceptance: `Pricing`'s `PromotionStage` calls this single interface method
  and receives a complete eligibility verdict; it does not run any
  promotion-eligibility logic of its own, and no longer imports
  `Modules\Promotion\App\Models\*` directly.

### Status Comparison Fix

**REQ-046-004**: The promotion-active lookup MUST compare `status` to the
literal active value, never to a PHP boolean.
- Acceptance: A promotion with `status = 'active'` is found and applied; a
  promotion with `status = 'draft'` is never applied, even though its MySQL
  enum index (1) is what the current buggy `true`-comparison actually matches.

### Stacking Policy

**REQ-046-005**: Each promotion's stackability MUST be stored in a real,
queryable column, not read from a JSON field that doesn't exist on the
`Promotion` table.
- Acceptance: Setting a promotion's stackability at creation/update time is
  persisted and is what `PromotionResolverInterface` actually reads — not a
  hardcoded default.

### Redemption Tracking

**REQ-046-006**: On order confirmation, a `PromotionRedemption` row is
written for each applied promotion, recording the tenant, promotion, user,
order, and discount amount actually granted.
- Acceptance: After an order containing an applied promotion is confirmed, a
  matching `promotion_redemptions` row exists with the correct
  `discount_amount`.

## Compliance Gaps

> This module has one already-shipping code path (`Pricing`'s
> `PromotionStage`) that predates this spec; the gaps below are the
> divergences between that existing code and `documentation/`/the
> constitution that this spec must close alongside building the new module.

| Gap | Source | Severity |
|---|---|---|
| `PromotionStage::__invoke()` compares `status` to PHP `true`, which MySQL resolves against the enum's internal index — matches `'draft'`, never `'active'` | Confirmed via reading `2026_06_20_110000_create_promotions_table.php` alongside `PromotionStage.php` | High |
| `PromotionStage` imports and queries `Promotion`/`PromotionRule`/`PromotionReward` Eloquent models directly from within `Pricing` — self-documented `@todo` in the code itself | Constitution Principle II; `042-coupon`'s already-corrected precedent for the identical violation | High |
| `is_stackable` is read from `$promotion->payload_json`, a column that does not exist on the `promotions` table — always silently defaults to `true` | `documentation/modules/promotion.md` open TODO ("Define stacking policy") | Medium |
| `user-api.php` wires an `apiResource` for `promotions` under `auth:user-api` to a non-functional stub controller — wrong actor per the module's own documented actor table (User is `public`, not a promotion manager) | `documentation/modules/promotion.md` actor table | Medium |
| No Service/Repository/Contract layer, no ACL config, no tests | Constitution Principle II (layering), Principle IV (ACL), Principle VII (testability) | Medium |
| `PromotionRedemption` table/model exist but nothing ever writes to them — usage limits are unenforceable | `documentation/modules/promotion.md` Key Workflows §2 | Medium |

## Success Criteria

- A Tenant Admin can create, schedule, and activate a promotion end-to-end, and see it apply automatically to an eligible cart.
- `Pricing`'s cart-pricing pipeline never applies a `draft`/`ended`/`cancelled` promotion, and always applies a genuinely `active`, date-in-window, eligible one.
- Promotion's own Eloquent models are never imported outside `Modules/Promotion` — `Pricing` depends only on `PromotionResolverInterface`.
- A promotion's stacking behavior is exactly what was configured for it, not a hardcoded default.
- Every applied promotion on a confirmed order has a corresponding redemption record.

## Tenant Isolation Rules

- `promotions`, `promotion_rules`, `promotion_rewards`, and
  `promotion_redemptions` are all scoped to a single tenant via their own
  `tenant_id` column; a cross-tenant promotion ID returns 404, never 403.
- `tenant_id` for all CRUD operations is resolved from the authenticated
  Tenant Admin's own tenant context — never from the request body.
- `PromotionResolverInterface::resolve()` takes `tenant_id` as an explicit
  parameter from the cart context (already tenant-resolved upstream by
  Cart/Pricing) — the resolver itself does not re-derive tenant context, it
  only filters by the id it's given.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| `Promotion` | A named, scheduled, prioritized discount campaign | Yes |
| `PromotionRule` | A condition (e.g. `min_cart_subtotal`, `category_in_cart`) attached to a promotion | Yes (via parent) |
| `PromotionReward` | A reward (e.g. `percentage_off_cart`, `free_gift_item`) attached to a promotion | Yes (via parent) |
| `PromotionRedemption` | A record of a promotion actually applied to a confirmed order | Yes |

## Reference Modules

- `Coupon` (`042-coupon`) — the direct, most-recent precedent for extracting a Pricing-stage's direct-model-query into a producer-owned resolver interface; same fix shape applies here.
- `FlashSale` (`040-flash-sale-audit`) — the original correct pattern (`FlashSalePriceResolverInterface`, owned by the producer module) that both Coupon's and this spec's contracts mirror.
- `Cart` (`045-cart-audit`) — lazy-port resolution pattern (`$this->container->make(...)`, `FeatureUnavailableException` on missing binding) for how a consumer module should treat an optional producer contract.

## Documentation Sources

- `documentation/modules/promotion.md`
- `documentation/business-rules.md` (Promotion/discount-stacking sections)
- `documentation/planning/08-promotions-coupons.md`
- `.specify/memory/constitution.md`
- `specs/036-pricing-audit/spec.md` (documents the Pricing-side layering violation precedent)
- `specs/042-coupon/spec.md` (documents the identical fix already applied to Coupon)

## Edge Cases

- Two active, same-priority, overlapping-window, non-stackable promotions exist due to a race between two activation requests — REQ-046-002's validation must be enforced with the same transaction-safety rigor as Cart's `lockForUpdate()` precedent, not just a pre-save check.
- A promotion is active at cart-add time but its date window ends before checkout — the doc's own rule ("re-validated at checkout, same rule as Coupon") means `PromotionResolverInterface` must be called again at checkout time by Pricing's existing `forCart()` pipeline, not cached from an earlier cart view.
- A promotion has no rules at all (order-wide) vs. product-targeting rules — `isVariantEligible()`'s existing "no rules = applies to all products" behavior in `PromotionStage` should be preserved by the new resolver, since it is not itself a bug.

## Assumptions

- The doc's own open question ("generic condition DSL vs 3-4 hardcoded rule types") is resolved toward the smallest MVP: the existing `condition_type`/`reward_type` string-keyed payload approach already in the migrations, no new DSL.
- Vendor-funded promotions (commission impact, vendor approval) are explicitly Phase 2 per the doc's own Vendor Admin row ("(Phase 2)") — out of scope here.
- REQ-046-005's new `is_stackable` column is added via an additive migration on the `promotions` table (boolean, default `true`, matching the current hardcoded default so no existing behavior changes until a Tenant Admin explicitly sets it).

## Dependencies

- **Requires**: `Pricing` (036, already audited — owns the `PromotionStage` this spec refactors), `Coupon` (042, already specced — supplies the direct fix-shape precedent this spec reuses), `Cart` (045, audited this same tier — supplies the lazy-port consumption pattern), `Tenant` (027, already audited).
- **Enables**: `Order` (050, Tier 7) can rely on `PromotionResolverInterface` for checkout-time re-validation and `PromotionRedemption` writes on confirmation.

## Out of Scope

- Vendor-funded promotions and their commission-impact rules (Phase 2 per docs).
- Campaign performance reporting endpoint and preview endpoint (both listed as open TODOs in the doc — deferred to a follow-up once the core resolver and CRUD exist).
- A generic condition/rule DSL — the existing string-keyed `condition_type`/`payload_json` approach is kept as-is per Assumptions.
- Admin-guard (platform-wide) promotion management — the doc's actor table lists only Tenant Admin and (Phase 2) Vendor Admin; no Platform Admin surface is documented.

## Clarifications

### Session 2026-07-09

- Q: Should multiple eligible promotions be able to stack (apply simultaneously), or should only the single highest-priority eligible promotion ever apply per cart? → A: Single-best — only the top-priority eligible promotion applies per cart; `is_stackable` only controls whether it also suppresses the later Coupon stage (matches existing `PromotionStage` behavior)
