# Commission Module — Implementation

> **Status**: Draft (re-planned 2026-08-05 — supersedes the 2026-07-10 draft)
> **Spec Type**: IMPLEMENT
> **Phase**: Finance (Tier 8, per `specs/SPEC-KIT-BACKLOG.md`)
> **Feature ID**: 057
> **Module**: `Modules/Commission/`

## Overview

Commission is the marketplace's revenue engine: for every vendor-owned order
line whose payment has been captured, it resolves the applicable commission
rule deterministically, computes the amount with decimal-safe arithmetic from
frozen order-item snapshots, and writes one immutable commission record.
Refunds and returns never rewrite that record — they append signed
adjustments to a ledger. `SettlementPayout` (058) aggregates
`order_item_commissions + commission_adjustments` per vendor/currency/period
without touching history.

## Why this spec was re-planned

The 2026-07-10 draft scoped Commission to a minimal MVP under three
assumptions that are **no longer true of this repository**:

| Old assumption | Reality on 2026-08-05 |
|---|---|
| "Order (050) and Payment (051) are specced but not implemented; no domain event exists to hook" | Both are implemented. `Modules\Payment\App\Events\PaymentSucceeded` → `ConfirmOrderOnPaymentSucceeded` → `OrderService::confirmOrder()` → dispatches `Modules\Order\App\Events\OrderConfirmed`. A real capture-time trigger exists. |
| "Refund (052) is not implemented; Commission cannot be called on refund" | Refund shipped 2026-08-04. `RefundService::attemptCommissionClawback()` already resolves the container key `commission.refund-clawback` and calls `handle(Refund $refund)` from **both** `markSucceeded()` and `settle()`, catching `BindingResolutionException`. The integration socket is already in the codebase, waiting for Commission to fill it. |
| "Product-level rules are a doc error — drop them; keep the existing three tables as-is" | `prompt.md` explicitly requires product-scoped rules, a resolution trace, a commission base broken into components, a signed adjustment ledger with refund idempotency, currency snapshots, and settlement-state immutability. `order_items.product_id` and `products.vendor_id` both exist, so product scoping is supported by the product domain. |

This spec therefore builds the **full commission engine** described in
`prompt.md`, grounded in the schema and integration points that actually
exist today. It replaces the earlier "smallest-correct-scope" reading; the
earlier draft's Clarification (product-level dropped as a doc error) is
**reversed** and recorded as such below.

## Problem / Current State

`Modules/Commission/` contains: three Eloquent models (`CommissionRule`,
`OrderItemCommission`, `CommissionAdjustment`), three migrations, three
EloquentFilter classes — and nothing else. No Contracts, Services,
Repositories, Enums, ACL configs, Requests, Resources, lang files, or tests.
`routes/{admin,tenant,vendor}-api.php` are empty `<?php` files. The only
wired route file is `user-api.php`, pointing at a default Laravel resource
stub (`User/CommissionController`) that returns Blade views — a User-facing
Commission surface exists in neither the module doc nor `prompt.md`.
`phpunit.xml` has no `Modules/Commission/tests` suite.

The three existing tables are **too thin for an auditable engine**. They
carry the final numbers but not the evidence: no commission base, no rule
snapshot, no resolution source or trace, no currency, no settlement state, no
uniqueness constraint on the original commission, and no refund/order links
or adjustment typing on the ledger.

### Documentation drift found

| Drift | Reality |
|---|---|
| Doc header: namespace `Modules\MarketplaceOperations\App\Commission` | Real namespace is `Modules\Commission\App` (every model, filter and provider). `Modules/MarketplaceOperations/` is a separate, near-empty module. |
| Doc: "Status: Scaffolded" | Accurate, but understates it — the one wired controller is an out-of-scope stub. |
| Doc "Rules" §: precedence `product > category > vendor > tenant default` | Correct as an intent; `commission_rules` simply lacks the `product_id` column to express it. This spec **adds the column** rather than dropping the tier. |
| Doc Brief: "category-specific rates (Phase 2)" | Superseded by `prompt.md`, which requires product/category/vendor/tenant-wide scoping in this build. |
| Doc Workflow #1: `OnOrderItemConfirmedListener` | No per-item confirmation event exists. The real capture signal is `OrderConfirmed(Order)`; the listener iterates the order's vendor-owned items. |
| Doc: "Default commission comes from `tenant_vendors.commission_percentage`" | Confirmed real: `tenant_vendors.commission_percentage` `decimal(5,2) default 0`. |

### Schema conflicts with `prompt.md` (and their resolutions)

| `prompt.md` expectation | Repository reality | Resolution |
|---|---|---|
| Namespace `Modules\MarketplaceOperations\App\Commission` | `Modules\Commission\App` | Real namespace wins; doc corrected. |
| `CommissionService::reverse($refund)` invoked by Refund | Refund calls container key **`commission.refund-clawback`** with method **`handle(Refund $refund)`** — already shipped, cannot be changed without reopening a shipped module | Commission binds that exact key to a `RefundClawbackHandler` that delegates to `ReverseCommissionAction`. `reverse()` still exists on the interface for direct/manual use. |
| "Use the Coupon module's frozen line-level discount allocation" | **No such allocation exists.** `coupon_redemptions` records redemption, not per-line allocation. The frozen per-line discount snapshot that *does* exist is `order_items.unit_discount` (per unit, captured at placement) and `order_items.line_total` (customer-paid, **tax-inclusive**, already net of discount). Order-level `orders.coupon_discount` is never allocated to lines today. | Base is built from `order_items` only: `line_total` is the frozen, discount-applied gross. Order-level coupon discount not allocated to lines is recorded as an **open business decision**, not silently invented. |
| `order_item.vendor_id` | `order_items` has **no** `vendor_id`. Vendor ownership derives via `order_items.product_id → products.vendor_id` — the hop `RefundRepository::whereOwnedByVendor()` already uses and `OrderItem::product()`'s docblock names as canonical. | Reuse the same hop; snapshot the resolved `vendor_id` onto `order_item_commissions` so later product edits cannot rewrite ownership. |
| "currency's minor-unit precision" | `currencies` has **no** precision/minor-unit column. Every money column platform-wide is `decimal(_,2)`; all existing money math (`RefundService`) uses `bcadd/bcsub/bcmul/bccomp` at scale 2. | Scale is a platform constant of 2. A guard exception exists for the day a non-2-dp currency is introduced. |
| "tax-inclusive or tax-exclusive" policy | `tenant_settings.tax_mode` enum(`inclusive`,`exclusive`,`none`) exists and is per tenant. `order_items.tax_amount` is **per unit**; `line_total` is tax-inclusive. | Policy object with three settings: `exclusive` (default), `inclusive`, `inherit` (reads `tenant_settings.tax_mode`). |
| "commissionable shipping allocation" | Shipping exists **only at order level** (`orders.shipping_total`). No per-item shipping column anywhere. | Policy default **off**. When enabled, allocate `shipping_total` across the order's items pro-rata on line net, remainder to the last line by `order_items.id ASC`. |
| "platform default, if configured" | `Modules/Settings` is real: `platform_settings` table + `PlatformSettingServiceInterface::get()`, keys whitelisted by `Modules/Settings/config/settings_registry.php` (its documented single source of truth). | Register one platform key `default_commission_percentage` in that registry; read via the interface. Commission does **not** build a second settings system, and adds **no** admin settings endpoint — Settings already owns that surface. |
| "tenant default, if the existing tenant configuration supports one" | `tenant_settings` has **no** commission column, and its registry keys map 1:1 to that table's columns — adding one is Tenant/Settings schema surgery outside this module. | The tenant default **is** the tenant-wide `CommissionRule` (all scope columns null). `prompt.md`'s tiers 2-last and 4 collapse into one tier here. |
| "status: pending, available, settled, or reversed **as appropriate to existing settlement conventions**" | `settlements`/`settlement_lines` exist (scaffold only — no service). `settlement_lines.source` is a nullable morph. | Commission owns a `status` + `settled_at` on its own rows and exposes `markSettled()`; the settlement↔line linkage stays SettlementPayout's (058) to write. No `settlement_id` column in Commission. |

## Outcome

`Modules/Commission` becomes a complete, auditable commission engine:
small composable domain services (resolver / base builder / calculator /
actions / preview / settlement query) behind a thin `CommissionService`
facade; three schema-extending migrations that turn the existing tables into
evidence-bearing records; capture wired to the real `OrderConfirmed` event;
reversal wired to Refund's already-shipped `commission.refund-clawback`
port; Tenant/Vendor/Admin API surfaces with per-guard ACL; and the stray
User surface removed.

## Actors & Scopes

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Platform Admin | `admin-api` | Cross-tenant commission/adjustment reporting; cross-tenant manual adjustment (explicit permission, audit-logged). Platform default rate is managed through **Settings**' existing surface, not Commission's. | All tenants |
| Tenant Admin | `tenant-api` | Full rule CRUD (product/category/vendor/tenant-wide), preview, commission + adjustment reads, manual adjustments | Own tenant |
| Vendor Admin | `vendor-api` | **Read-only**: own commissions, own adjustment ledger, own effective rate | Own vendor × active (approved) tenant workspace |
| Customer / Guest | `user-api` | None — surface removed | — |

## User Stories

- **US1 — Rule authoring.** As a Tenant Admin, I want to define a commission rule at exactly one scope (a product, a category, a vendor, or the whole tenant) with a priority, and be stopped at write time if I create an ambiguous duplicate, so that the rate a sale gets is never a coin flip.
- **US2 — Deterministic resolution.** As a Tenant Admin, I want to preview which rule would apply to a given vendor/product/category and see the full precedence trail, so that I can explain a rate before a sale rather than argue about it after.
- **US3 — Correct, frozen money.** As a Finance Admin, I want commission computed with decimal-safe arithmetic from the order line's frozen snapshot — never from live product, price, or rule data — so that a rate change tomorrow cannot rewrite yesterday's revenue.
- **US4 — Capture.** As the platform, I want exactly one commission record per vendor-owned order line once its payment is captured, even if the capture event is replayed, so that revenue is never double-counted.
- **US5 — Clawback.** As a Finance Admin, I want a refund or return to append a negative adjustment computed from the original commission snapshot, never to edit or delete it, and never to over-reverse across repeated partial refunds.
- **US6 — Manual adjustment.** As a Tenant Admin, I want to record a goodwill or correction adjustment with a mandatory reason attributed to me, so that every off-cycle money movement has an owner.
- **US7 — Scoped visibility & settlement.** As a Vendor Admin, I want to see my own commissions and adjustments for the tenant workspace I'm in and nothing else; as SettlementPayout, I want to aggregate a vendor/currency/period without mutating anything.

## Functional Requirements

### US1 — Rule authoring and integrity

**REQ-057-001** — A `CommissionRule` declares **exactly one** scope: product-specific (`product_id` set), category-specific (`category_id` set), vendor-specific (`vendor_id` set), or tenant-wide (all three null). Any other combination is rejected. `type` is `percentage` or `fixed`; a `percentage` value must be `>= 0` and `<= 100`; a `fixed` value must be `>= 0`. Every referenced `vendor_id` / `product_id` / `category_id` must belong to the **same tenant** as the rule, validated by tenant-scoped existence checks (never a bare `exists`), and `tenant_id` is always taken from the authenticated context.
- Acceptance: a request supplying both `vendor_id` and `category_id` is rejected 422; a `vendor_id` from another tenant is rejected 422 (and never leaks whether that vendor exists); `value: 120` with `type: percentage` is rejected 422.

**REQ-057-002** — Creating or updating a rule that would be **ambiguous** — same tenant, same scope tuple, same `priority`, and `active` — is rejected at write time inside a transaction that locks the candidate set, so two concurrent writes cannot both succeed.
- Acceptance: two identical active rules with equal priority cannot coexist; the second write fails with a domain error naming the conflicting rule id. (A database `UNIQUE` cannot express this: MySQL treats each `NULL` in a nullable scope column as distinct, so the guard is transactional + application-level by necessity, and is covered by a concurrency test.)

**REQ-057-003** — Rules support list (filterable by vendor/product/category/type/status, paginated, deterministically sorted), show, create, update, and activate/deactivate. A rule that is referenced by any `order_item_commissions.commission_rule_id` **cannot be hard-deleted** — the delete attempt is rejected and deactivation is the supported path. An unreferenced rule may be deleted.
- Acceptance: deleting a referenced rule returns a domain error, not a 500 and not a cascade; the historical commission rows keep pointing at a readable rule.

### US2 — Deterministic rule resolution

**REQ-057-004** — `CommissionRuleResolver` resolves a rate for `(tenantId, vendorId, productId?, categoryId?)` using this order, considering **only** `active` rules belonging to that tenant:
1. Highest `priority` among all matching rules.
2. On equal priority, most specific scope: **product → category → vendor → tenant-wide**.
3. `tenant_vendors.commission_percentage` for that vendor/tenant pair (the vendor contract).
4. Platform default (`default_commission_percentage`, read via `PlatformSettingServiceInterface`).
5. Module config fallback when Settings is unbound or the key is unset.

It returns an immutable result carrying: resolved `type`, resolved `value`, `source`, matched rule id (nullable), `priority`, `specificity`, and a `resolution_trace` recording every tier consulted and why it did or did not win.
- Acceptance: with equal priorities, a product rule beats a category rule beats a vendor rule beats a tenant-wide rule; a priority-100 vendor rule beats a priority-0 product rule; inactive rules and other tenants' rules are invisible; with no rule at all the vendor contract supplies the rate; the trace names the winning tier in every case.

**REQ-057-005** — Resolution never guesses. If two rules tie on both priority and specificity, the resolver raises `AmbiguousCommissionRuleException` carrying both rule ids. If no tier yields a usable rate (no rule, no `tenant_vendors` row, no platform default, no config fallback), it raises `CommissionConfigurationMissingException`. A rule whose scope reference belongs to a different tenant raises `InvalidTenantRelationshipException`.
- Acceptance: a data state that survived a pre-REQ-057-002 write is diagnosable from the exception alone (both rule ids present); an existing `tenant_vendors` pivot row with `commission_percentage = 0.00` resolves to `0` (a legitimate zero-commission arrangement), **not** an error — only a truly absent chain errors.

### US3 — Commission base and calculation

**REQ-057-006** — `CommissionBaseBuilder` computes the base **only** from frozen order-item snapshots, in explicit components:

```text
line_gross      = order_items.line_total                   (customer-paid, tax-inclusive, discount-applied)
line_tax        = order_items.tax_amount × quantity        (tax_amount is PER UNIT)
line_net        = line_gross − line_tax
shipping_share  = allocated share of orders.shipping_total (0 unless enabled)

commission_base = line_net
                + line_tax        (only when tax treatment resolves to "inclusive")
                + shipping_share  (only when shipping inclusion is enabled)
```

Both switches are policy, not hard-coded: `commission.base.include_shipping` (default `false`) and `commission.base.tax_treatment` ∈ `exclusive` (default) | `inclusive` | `inherit` (reads `tenant_settings.tax_mode`). Shipping, when enabled, is allocated pro-rata on `line_net` across the order's items with the remainder assigned to the last line by `order_items.id ASC`.
- Acceptance: with defaults, a line of `line_total = 115.00`, `tax_amount = 1.50`, `quantity = 10` yields `commission_base = 100.00`; flipping tax treatment to `inclusive` yields `115.00`; the component values are persisted, not just the total, so the number can be re-derived.

**REQ-057-007** — `CommissionCalculator` computes with `bcmath` only — never floats — at scale 2, half-up rounding:
- percentage: `commission = commission_base × value ÷ 100`
- fixed: `commission = value`, applied **per order item**, capped at the non-negative commission base (a fixed rule never drives vendor proceeds negative).
A zero or negative base yields `0.00`. If a currency ever requires a precision other than 2 decimal places, `UnsupportedCurrencyPrecisionException` is raised rather than silently rounding wrong.
- Acceptance: `100.00 × 12.50%` = `12.50`; `33.33 × 33.333%` rounds half-up deterministically and identically on every run; a `fixed` rule of `50.00` against a base of `20.00` yields `20.00`; identical inputs always produce identical output.

**REQ-057-008** — Preview and capture share one code path. `CommissionPreviewService` calls the same resolver, base builder, and calculator that capture uses, with the caller-supplied amounts substituted for the frozen snapshot. Preview responses are explicitly labelled non-binding.
- Acceptance: no second implementation of resolution or calculation exists anywhere in the module; a preview and the subsequent real capture with the same inputs return the same figure.

### US4 — Capture lifecycle

**REQ-057-009** — `OnOrderConfirmedListener` handles `Modules\Order\App\Events\OrderConfirmed` (dispatched by `OrderService::confirmOrder()`, itself driven by Payment's `PaymentSucceeded` → `ConfirmOrderOnPaymentSucceeded`). It is queued, serializes only the order id, restores tenant context from the trusted order row, and runs **after commit** (`OrderConfirmed` is dispatched inside `confirmOrder()`'s transaction). For each order item it: derives the vendor via `order_items.product_id → products.vendor_id`, verifies the item's `tenant_id` matches the order's, verifies the vendor is linked to that tenant, resolves the rule, builds the base, calculates, and writes one `OrderItemCommission` in a transaction. Items with no resolvable vendor (`product_id` null or product deleted) are skipped and logged — never guessed at.
- Acceptance: a confirmed two-vendor order produces one commission row per vendor-owned line; an item whose product row is gone is logged and skipped without failing the other lines; a rolled-back transaction leaves no partial row.

**REQ-057-010** — Capture is idempotent, backed by a database `UNIQUE (tenant_id, order_item_id)` — not only an application check. A replayed `OrderConfirmed` (or a manual re-run) returns the existing row instead of creating a second or throwing to the caller; a genuine duplicate-insert race surfaces as `DuplicateCommissionException` internally and is resolved to the existing row.
- Acceptance: firing the event twice yields exactly one row; the row's stored `commission_value`/`commission_percentage`/`commission_rule_id`/`resolution_source`/`resolution_trace`/`currency_id` are unchanged after the underlying rule is later edited or deactivated.

**REQ-057-011** — After a successful commit, `OrderItemCommissionCreated` is dispatched carrying stable scalar ids (`tenant_id`, `order_id`, `order_item_id`, `vendor_id`, `order_item_commission_id`, `currency_id`, `commission_amount`) — never a serialized Eloquent model.

### US5 — Refund and return reversal

**REQ-057-012** — Commission binds the container key **`commission.refund-clawback`** to a handler exposing `handle(Refund $refund): void`, matching the socket `RefundService::attemptCommissionClawback()` already calls from `markSucceeded()` and `settle()`. Refund's shipped code is not modified. Returns need no separate hook: `ReturnService` settles returns through `RefundServiceInterface::initiate()`, so return-driven clawback arrives through the same path.
- Acceptance: with Commission installed, a refund reaching `succeeded` (webhook) or being manually settled produces adjustments; with Commission's provider disabled, Refund's existing `BindingResolutionException` catch still logs and proceeds — no regression in the shipped module.

**REQ-057-013** — For each `refund_items` row, the reversal is computed from the **original commission snapshot**, never from current rules:

```text
refunded_line_gross = refund_items.amount + refund_items.tax_amount
reversal            = original.commission_amount × (refunded_line_gross ÷ original.gross_amount)
```

rounded half-up at scale 2, written as a **negative** `CommissionAdjustment` of type `refund` (or `return` when the refund originated from a return). The original `OrderItemCommission` row is never updated or deleted; only its `status` may move to `reversed` when cumulative reversals reach the full amount.
- Acceptance: a 50%-of-line refund produces exactly −50% of that line's commission; the original row's money columns are byte-identical before and after; a rule edited between capture and refund changes nothing about the reversal.

**REQ-057-014** — Reversal is idempotent and cannot over-reverse. Idempotency is backed by a database `UNIQUE (refund_id, order_item_id)` on `commission_adjustments` (nullable columns keep non-refund adjustments unconstrained). Cumulative reversals across repeated partial refunds are capped at the original `commission_amount`, enforced under `lockForUpdate()` on the `OrderItemCommission` row so concurrent refunds cannot both pass the cap check. Exceeding the cap outside the authorized correction workflow raises `ReversalExceedsCommissionException`.
- Acceptance: replaying the same refund creates no second adjustment; three partial refunds summing to more than the line (defensively) reverse at most the original commission; two concurrent reversals of the same commission serialize and the second sees the first's effect.

**REQ-057-015** — Every reversal stores enough to reconstruct itself: `order_id`, `order_item_id`, `refund_id`, `order_item_commission_id`, `vendor_id`, `currency_id`, signed `amount`, `type`, and a `metadata` JSON carrying the refunded gross, refunded quantity, the ratio used, and the system actor. `CommissionReversed` is dispatched after commit with scalar ids only.

### US6 — Manual adjustments

**REQ-057-016** — A Tenant Admin (own tenant) or a Platform Admin (cross-tenant, under an explicit platform permission) may record a manual `CommissionAdjustment` of type `correction`, `goodwill`, or `manual`. `reason` is **mandatory** for these types; `amount` may be positive or negative but never zero; `currency_id` and the vendor↔tenant relationship are validated server-side; the actor morph is populated from the authenticated principal, never the request body; the write runs in a transaction and dispatches `CommissionAdjustmentCreated` after commit.
- Acceptance: a missing `reason` is 422; `amount: 0` is 422; a vendor not linked to the acting tenant is 422 with no existence leak; the stored `actor_type`/`actor_id` identify the acting admin; every manual adjustment is retrievable with its actor and reason.

**REQ-057-017** — Vendor Admins can never create, update, recalculate, reverse, or delete any commission or adjustment record; the vendor surface exposes no write route and the service layer rejects a vendor principal on every write path.

### US7 — Read surfaces, settlement and reporting

**REQ-057-018** — Tenant surface (`auth:tenant-api`) exposes rule CRUD + activate/deactivate, `commissions/preview`, commission list/show, adjustment list, and manual adjustment creation — all filtered to the authenticated tenant, all permissioned via `tenantPermission:` keys, all paginated and deterministically sorted.

**REQ-057-019** — Vendor surface (`auth:vendor-api`) is read-only and dual-scoped: `vendor_id` = the authenticated vendor admin's assigned vendor **and** `tenant_id` = the resolved workspace, with the `tenant_vendors` link `approved`. Neither id is ever accepted from the request. Cross-vendor or cross-tenant ids return **404, not 403**. Vendor reads support filters for date range, order, status, currency, and settlement state, and return gross amount, commission base, commission amount, effective rate or fixed value, rule source, adjustments, net commission after adjustments, and settlement status.
- Acceptance: a vendor admin fetching another vendor's commission id gets 404; switching `X-Tenant-ID` to a tenant the admin is not approved for gets 404 at the middleware, not a filtered-empty 200.

**REQ-057-020** — Admin surface (`auth:admin-api`) is cross-tenant **read-only** reporting plus the audit-logged cross-tenant manual adjustment of REQ-057-016. Commission adds **no** platform-settings endpoint: the platform default lives in Settings' registry and is managed through Settings' existing admin surface.

**REQ-057-021** — `CommissionSettlementQuery` exposes aggregation for `(tenantId, vendorId, currencyId, from, to)` returning commissions, adjustments, and their net, without mutating anything; plus `markSettled()` which moves qualifying rows `available → settled` and stamps `settled_at`. A `settled` `OrderItemCommission` is immutable: any attempted mutation raises `SettledCommissionMutationException`, and a post-settlement correction must be a compensating `CommissionAdjustment`.
- Acceptance: the aggregate equals `SUM(commission_amount) + SUM(adjustment.amount)` over the window; calling the query twice returns identical results and changes no row; an update attempt on a settled row is refused.

**REQ-057-022** — Reporting query services (commission by vendor, commission by category, marketplace take rate, clawback ratio, vendor statement detail) live in dedicated query classes, not controllers. Vendor statement exports respect the same dual scoping as REQ-057-019 and run through a queued Job on the `exports` queue — never synchronously in a request.

**REQ-057-023** — Tenant isolation is enforced at every layer (routes, middleware, requests, services, repositories, queries, jobs, listeners, exports). `tenant_id` for any write is derived from authenticated context or a trusted aggregate root (the order), never mass-assigned from input. Queued listeners and jobs serialize stable ids and re-resolve tenant context from the database before querying.

## Compliance Gaps

> IMPLEMENT spec — the gaps below are what makes this an implementation rather than an audit.

| Gap | Source | Severity |
|---|---|---|
| Zero business logic: no Contracts/Services/Repositories/Enums/ACL/Requests/Resources/lang/tests in a module holding three financial tables | Constitution Principles II, III, IV, VII | High |
| Existing tables cannot explain their own numbers (no base, rule snapshot, source, trace, currency, or settlement state) and have no uniqueness constraint on the original commission | `prompt.md` auditability + Principle V | High |
| A `User`-guard resource-stub controller returning Blade views is the module's only wired route, on a surface no actor table describes | Scope/doc mismatch | Medium |
| `commission_rules.type`/`status` are MySQL ENUMs with no backing PHP enums | Principle III | Medium |
| Doc namespace header (`Modules\MarketplaceOperations\App\Commission`) is stale | Documentation drift | Medium |
| `Modules/Commission/tests` is absent from `phpunit.xml` — tests would not run even if written | Principle VII | Medium |
| Module has no `lang/{en,ar}` directory, so ACL keys and error messages have nowhere to resolve | Convention drift | Low |

## Success Criteria

- Any commission amount on the platform can be explained months later from its own row: the base components, the rule snapshot, the precedence trail, and the rounding are all stored.
- A rate change never alters a single historical figure.
- A refund always appends; nothing in the financial history is ever edited or deleted.
- Repeated capture events and repeated refund confirmations are provably no-ops.
- A vendor admin's visibility never crosses a vendor or tenant boundary, and probing returns 404.
- Preview and production capture cannot disagree, because they are the same code.

## Tenant Isolation Rules

- `commission_rules`, `order_item_commissions`, `commission_adjustments` are tenant-scoped by `tenant_id`, always from context.
- Rule scope references (`vendor_id`/`product_id`/`category_id`) are validated against the **same tenant** at write time; the database cannot express this cross-table constraint, so it is enforced transactionally in the domain layer and covered by tests.
- Capture derives `tenant_id` from the order, never from the event payload or request.
- Vendor reads are triple-gated: authenticated vendor id, resolved workspace tenant id, and an `approved` `tenant_vendors` row (already enforced by `ResolveVendorTenantMiddleware` mounted on the `api/vendor` prefix — reused, not reimplemented).
- Cross-tenant resource access returns 404.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|---|---|---|
| `CommissionRule` | A rate at exactly one scope (product / category / vendor / tenant-wide) with a priority and status | Yes |
| `OrderItemCommission` | The immutable, evidence-bearing commission snapshot for one vendor-owned order line | Yes |
| `CommissionAdjustment` | A signed, append-only ledger entry: refund/return clawback, correction, goodwill, or manual | Yes |

## Reference Modules

- **`Refund` (052, shipped)** — the money-math house style this module copies: `bcadd/bcsub/bcmul/bcdiv/bccomp` at scale 2, `lockForUpdate()` on the row whose balance is being consumed, transactional writes with post-commit side effects, and the `whereOwnedByVendor()` `product_id → products.vendor_id` vendor hop. Also the owner of the `commission.refund-clawback` socket this module fills.
- **`Order` (050, shipped)** — the frozen order-item snapshot semantics (`line_total` tax-inclusive, `tax_amount` per unit) and the `OrderConfirmed` event this module listens to.
- **`Payment` (051, shipped)** — the capture chain (`PaymentSucceeded` → `ConfirmOrderOnPaymentSucceeded`) that makes `OrderConfirmed` the real commission-recognition point.
- **`Tax` (054)** — `TaxResolverInterface`: the producer-owned, scalar-only, narrowly-scoped cross-module contract shape `CommissionServiceInterface` mirrors.
- **`Settings` (032)** — `PlatformSettingServiceInterface` + `config/settings_registry.php`: the sanctioned way to add a platform default instead of inventing a config system.

## Documentation Sources

- `documentation/modules/commission.md`
- `documentation/business-rules.md`, `documentation/multitenancy.md`, `documentation/architecture.md`
- `.specify/memory/constitution.md`
- `prompt.md` (the feature brief this re-plan implements)
- `Modules/Refund/App/Services/RefundService.php` (`attemptCommissionClawback()` — the integration contract)
- `Modules/Vendor/Database/migrations/…create_tenant_vendors_table.php` (`commission_percentage`)
- `Modules/Settings/config/settings_registry.php` (platform key registration)

## Edge Cases

- **Zero-rate vendor.** No rule, `tenant_vendors.commission_percentage = 0.00` → commission `0.00`, a legitimate arrangement, recorded with `resolution_source = vendor_contract`. Only a completely absent chain errors.
- **Zero or negative base.** A fully discounted line (`line_total = 0.00`) yields `commission_base = 0.00` and `commission_amount = 0.00`; no division by zero anywhere (guarded like `RefundService`'s `tax_ratio`).
- **Fixed rule larger than the base.** Capped at the base; vendor proceeds never go negative.
- **Product deleted after the order.** `order_items.product_id` is a soft reference with no FK; if the product row is gone at capture time the vendor cannot be derived — the line is skipped and logged, never guessed. Already-captured rows are unaffected: `vendor_id` was snapshotted.
- **Multi-vendor order, single refund.** Refund headers span vendors; each `refund_items` row maps to one order item and therefore one vendor — reversals never cross vendors.
- **Refund settled twice (webhook replay + manual settle).** Refund's own status machine blocks the second transition, and the `UNIQUE (refund_id, order_item_id)` blocks a duplicate adjustment regardless.
- **Rounding remainder across lines.** Per-line commission is computed per line (no order-level allocation), so no remainder arises for commission itself. The one allocation that does exist — optional shipping — assigns its remainder to the last line by `order_items.id ASC`.
- **Rule deactivated between capture and refund.** Irrelevant by construction: reversal reads the snapshot, not the rule.
- **Currency mismatch.** Commission snapshots `orders.currency_id`; an adjustment whose `currency_id` differs from the commission it reverses is rejected.

## Assumptions

- **Recognition point is order confirmation after payment capture.** `OrderConfirmed` fires from `confirmOrder()`, which is invoked by `ConfirmOrderOnPaymentSucceeded`. Order-level confirmation is used because no per-item confirmation event exists; the listener fans out to items itself.
- **Percentages are human-readable** (`10.00` = 10%), matching `tenant_vendors.commission_percentage` and `commission_rules.value`.
- **Money scale is 2 platform-wide**, because `currencies` carries no precision column and every money column is `decimal(_,2)`.
- **A tenant-wide `CommissionRule` is "the tenant default".** `prompt.md`'s separate tier-4 "tenant default" has no separate storage in this repo; adding a `tenant_settings` column would be schema surgery in another module's table.
- **A tenant-wide rule outranks the vendor contract**, following `prompt.md`'s stated ordering literally (rules first, contract third). This is worth revisiting: a per-vendor contract is arguably more specific than a tenant-wide rule. Recorded as an open decision rather than silently reordered.
- **Order-level coupon discount is not allocated to lines.** Only `order_items.unit_discount`/`line_total` are line-frozen today. Commission uses what is frozen; it does not invent an allocation.
- **Fixed commission is per order item**, per `prompt.md`'s stated preference.
- **Historical records are append-only after settlement**; corrections are compensating adjustments.

## Dependencies

- **Requires (hard, all shipped and real)**: `Order` (order/order-item snapshots, `OrderConfirmed`), `Payment` (capture chain), `Refund` (`refund_items`, the clawback socket), `Vendor` (`tenant_vendors`, `ResolveVendorTenantMiddleware`), `Product` (`products.vendor_id` ownership hop), `Currency` (`currency_id` snapshot), `Tenant`.
- **Requires (soft)**: `Settings` — `PlatformSettingServiceInterface` for the platform default; degrades to the module config fallback if unbound.
- **Enables**: `SettlementPayout` (058) — aggregation via `CommissionSettlementQuery`; `Reports`; a future `Invoice` (076) credit-note flow.

## Out of Scope

- Creating settlement periods, settlements, or payouts — SettlementPayout (058) owns those; Commission only supplies queries and `markSettled()`.
- Allocating order-level coupon discount to lines — belongs to Order/Coupon, not to a downstream consumer of frozen snapshots.
- A per-item shipping-allocation **column** on `order_items` — the optional allocation is computed, not persisted on another module's table.
- A Commission-owned platform-settings endpoint — Settings already owns that surface.
- Any User (customer) Commission surface — the existing stub is removed, not built out.
- Changing `Modules/Refund`'s shipped clawback socket signature.
- Non-2-decimal currency support — guarded by an exception, not implemented.

## Clarifications

### Session 2026-08-05 (re-plan)

- **Q: The 2026-07-10 draft dropped product-level rules as a documentation error and kept the existing thin schema. `prompt.md` requires product scoping, a resolution trace, base components, currency, settlement state, and refund idempotency. Which governs?**
  **A: `prompt.md` governs; the earlier Clarification is reversed.** The earlier decision rested on the schema having no `product_id` and on Order/Payment/Refund being unbuilt. The product domain does support product scoping (`order_items.product_id`, `products.vendor_id`), and Order/Payment/Refund are now shipped. Adding the columns is ordinary Commission-owned migration work (Refund set the precedent of a module adding its own columns rather than reopening another module's migration), not a scope overreach.

- **Q: `prompt.md` names `CommissionService::reverse($refund)`; Refund's shipped code calls a container key `commission.refund-clawback` with `handle(Refund)`. Which is authoritative?**
  **A: The shipped socket.** Reopening a module that shipped 2026-08-04 to rename its integration point would be a backward-compatibility break for zero functional gain. Commission binds the key that already exists and additionally exposes `reverse()` on its own interface for direct and manual use.

- **Q: `prompt.md` requires "the Coupon module's frozen line-level discount allocation", which does not exist.**
  **A: Use the frozen snapshot that does exist** (`order_items.line_total`, already discount-applied, and `unit_discount`), and record the unallocated order-level `coupon_discount` as an open business decision. Inventing an allocation inside Commission would violate "calculate from immutable order-item snapshots" by manufacturing a number the order never froze.

- **Q: `prompt.md` wants a "tenant default" tier distinct from a tenant-wide rule, and a "platform default, if configured".**
  **A: Tenant default = the tenant-wide `CommissionRule`** (no `tenant_settings` commission column exists, and that table is another module's); **platform default = a `default_commission_percentage` key in Settings' existing registry**, read through `PlatformSettingServiceInterface`, with a module config fallback. No new configuration system.

## Open Business Decisions

These are surfaced deliberately rather than silently defaulted. Each is behind
a policy/config value, changeable without touching the commission domain.

1. **Commission on shipping** — default **excluded**. Enabling it requires agreeing that shipping revenue is commissionable and that pro-rata-by-net is the right allocation.
2. **Tax treatment** — default **exclusive**. `inherit` (follow `tenant_settings.tax_mode`) is implemented and available if per-tenant behaviour is preferred.
3. **Tenant-wide rule vs. vendor contract precedence** — implemented per `prompt.md` (rule wins). Flagged for product review.
4. **Order-level coupon discount** — currently reduces neither the base nor anything else at line level, because it is not line-allocated anywhere upstream.
5. **Whether a `correction` adjustment may exceed the original commission** — implemented as: blocked by the cap for `refund`/`return`, permitted for `correction`/`manual` (the "explicitly authorized correction workflow" `prompt.md` carves out).
