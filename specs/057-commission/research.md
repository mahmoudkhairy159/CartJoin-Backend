# Research: Commission Module Implementation

> Re-planned 2026-08-05. Every decision below was verified against the code in
> this repository on that date, not against documentation. Where a doc and the
> code disagree, the code is quoted.

## R1 — What actually exists in `Modules/Commission` today

**Finding**: three models, three migrations, three filters, one stray
`User/CommissionController` resource stub (returns Blade views) wired via
`routes/user-api.php`. `routes/{admin,tenant,vendor}-api.php` are empty
`<?php` files. No Contracts / Services / Repositories / Enums / ACL / Requests
/ Resources / lang / tests. `phpunit.xml` has no Commission testsuite entry.

**Decision**: build the full stack; delete the User surface rather than
extend it (no actor table in either the module doc or `prompt.md` describes a
customer-facing commission capability).

## R2 — The commission recognition point (verified event chain)

**Finding**: the chain is real and complete today:

```text
PaymentService  →  Payment\Events\PaymentSucceeded(Payment)
                →  Payment\Listeners\ConfirmOrderOnPaymentSucceeded
                →  OrderServiceInterface::confirmOrder(Order)
                →  Order\Events\OrderConfirmed(Order)      // dispatched INSIDE the DB transaction
```

There is **no** per-order-item confirmation event, so the doc's
`OnOrderItemConfirmedListener` cannot be built as named.

**Decision**: `OnOrderConfirmedListener` subscribes to
`Modules\Order\App\Events\OrderConfirmed` and fans out to the order's items.

**Consequence that must not be missed**: `OrderConfirmed::dispatch()` runs
inside `confirmOrder()`'s `DB::transaction()`. The listener must therefore be
queued with `$afterCommit = true` (or dispatched via the after-commit
dispatcher), otherwise commission rows could be written against an order that
subsequently rolls back.

**Alternatives considered**: listening to `PaymentSucceeded` directly —
rejected: it fires before `confirmOrder()` runs, so inventory confirmation
and order status would not yet be settled, and `PaymentSucceeded` also fires
for payments whose order confirmation later fails.

## R3 — The Refund integration is already wired (and dictates our contract)

**Finding**, from `Modules/Refund/App/Services/RefundService.php` (shipped
2026-08-04):

```php
private function attemptCommissionClawback(Refund $refund): void
{
    try {
        $commission = $this->container->make('commission.refund-clawback');
        $commission->handle($refund);
    } catch (BindingResolutionException) {
        Log::info('Refund settled without a Commission clawback — port not bound.', [...]);
    }
}
```

Called from **`markSucceeded()`** (webhook-confirmed online refunds) and
**`settle()`** (manual/COD refunds), in both cases *inside* the refund's own
`DB::transaction()`.

**Decision**: Commission binds `commission.refund-clawback` to a
`RefundClawbackHandler` with exactly `handle(Refund $refund): void`. It must
**not** open its own outer transaction (it is already inside one) and must
defer its events to after commit. `CommissionServiceInterface::reverse()`
exists in addition, for direct and administrative use.

**Alternatives considered**: asking Refund to depend on
`CommissionServiceInterface` instead — rejected: it means editing a shipped
financial module for a rename, and the string-key port was a deliberate
decoupling choice recorded in `specs/052-refund`.

**Corollary**: returns need no separate hook. `ReturnService` settles returns
via `RefundServiceInterface::initiate()`, so return clawback arrives through
the same socket. The adjustment `type` is `return` when the refund traces
back to a return request, `refund` otherwise.

## R4 — Vendor ownership of an order line

**Finding**: `order_items` has **no** `vendor_id`. Ownership is derived via
`order_items.product_id → products.vendor_id`. `RefundRepository::whereOwnedByVendor()`
already implements this hop as a `whereIn(subquery)`, and `OrderItem::product()`
documents it as canonical — explicitly preferring `product_id` over
`variant_id` because `variant_id` is nullable.

**Decision**: reuse the identical hop for capture and for vendor-scoped
reads, and **snapshot** the resolved `vendor_id` onto `order_item_commissions`
(the column already exists) so a later product transfer or deletion cannot
retroactively change who owed commission.

**Edge case**: `product_id` is a soft reference with no FK. If the product row
is gone at capture time, no vendor can be derived — the line is skipped and
logged rather than assigned to a guessed vendor.

## R5 — What the frozen order-item snapshot actually means

**Finding**, from `create_order_items_table` and `RefundService`'s own
documented invariants:

- `order_items.line_total` — customer-paid, **tax-inclusive**, discount-applied line total.
- `order_items.tax_amount` — **per unit**; the line's tax is `tax_amount × quantity`.
- `order_items.unit_discount` — per unit, frozen at placement.
- `orders.shipping_total` — order level only; no per-item shipping anywhere.
- `orders.coupon_discount` — order level; never allocated to lines.
- Refund's per-line split: `refund_items.amount` (net) + `refund_items.tax_amount` (tax) = the refunded gross for that line.

**Decision**: the commission base is built as
`line_net = line_total − (tax_amount × quantity)`, with tax added back only
under an `inclusive` tax policy and shipping added only when explicitly
enabled (pro-rata on line net, remainder to the last line by `id ASC`).

**Consequence**: `prompt.md`'s "use the Coupon module's frozen line-level
discount allocation" cannot be satisfied literally — no such allocation
exists. `line_total` is already discount-applied, which is the closest true
frozen figure. Order-level coupon discount is recorded as an open decision.

## R6 — Money precision and rounding

**Finding**: `currencies` has `code`, `symbol`, `exchange_rate`,
`is_active` — and **no** precision/minor-unit column. Every money column on
the platform is `decimal(_, 2)`. `RefundService` computes exclusively with
`bcadd/bcsub/bcmul/bcdiv/bccomp` at scale 2 (using scale 4 only for
intermediate ratios), and guards division by zero explicitly.

**Decision**: scale 2, half-up, `bcmath` only, intermediate ratios at scale 4
then rounded once at the end — matching Refund exactly. A
`UnsupportedCurrencyPrecisionException` guards the day a non-2-dp currency
arrives, rather than silently rounding it wrong.

## R7 — Where the platform default rate lives

**Finding**: `Modules/Settings` is fully implemented:
`platform_settings` table + `PlatformSettingServiceInterface::get(string $key)`,
with keys whitelisted by `Modules/Settings/config/settings_registry.php`,
whose header states it is "the ONLY source of truth for which setting keys
exist" and that unknown keys are rejected 422. `tenant_settings` has
`tax_mode` but **no** commission column, and the registry's `tenant` scope
keys are documented as mapping 1:1 to that table's columns.

**Decision**:
- **Platform default** → register one key, `default_commission_percentage`, in Settings' registry (platform scope); read it via the interface. Commission adds no settings endpoint — Settings' admin surface already manages platform keys.
- **Tenant default** → the tenant-wide `CommissionRule` (all scope columns null). Adding a `tenant_settings.commission_percentage` column would be schema surgery in another module's table for something a rule row already expresses.
- **Config fallback** → `Modules/Commission/config/config.php` supplies a last-resort value when Settings is unbound or the key is unset, so the module degrades rather than throwing in a fresh install.

**Alternatives considered**: a Commission-owned config-only default (the
2026-07-10 draft's `commission.default_percentage`) — rejected now that
Settings is real: `prompt.md` explicitly says not to invent an unrelated
configuration system when platform configuration already exists.

## R8 — Why the ambiguity guard cannot be a database UNIQUE

**Finding**: the scope columns (`vendor_id`, `category_id`, `product_id`) are
all nullable, and MySQL treats each `NULL` in a unique index as distinct.
`UNIQUE (tenant_id, vendor_id, category_id, product_id, priority, status)`
would therefore permit unlimited duplicate tenant-wide rules — precisely the
ambiguity case that matters most.

**Decision**: enforce at write time inside a transaction that locks the
candidate set (`SELECT ... FOR UPDATE` over the tenant's rules at that scope
+ priority), and have the resolver additionally raise
`AmbiguousCommissionRuleException` if a tie somehow reaches it. Both paths
get tests, including a concurrency test.

Contrast: the constraints that *can* be expressed in the database are, and
are relied on rather than duplicated in PHP:
- `UNIQUE (tenant_id, order_item_id)` on `order_item_commissions` → capture idempotency.
- `UNIQUE (refund_id, order_item_id)` on `commission_adjustments` → refund reversal idempotency (nullable columns leave manual adjustments unconstrained, which is intended).

## R9 — Enum backing style for new columns

**Finding**: the module's existing `commission_rules.type`/`status` are MySQL
`ENUM` string columns. Newer financial modules (`Refund`, `Vendor`) use
`unsignedTinyInteger` + int-backed PHP enums (`RefundStatus`,
`TenantVendorStatus`) precisely to avoid MySQL ENUM-widening migrations — a
lesson recorded in `specs/052-refund` ("no MySQL ENUM widening here").

**Decision**: cast the two existing ENUM columns to **string-backed** PHP
enums (no schema change, no data migration); make every **new** status/type
column `unsignedTinyInteger` with an **int-backed** enum, following
Refund/Vendor. `resolution_source` is the one exception — a short string
column with a string-backed enum, because its values appear verbatim in
audit output and API responses where a magic integer would be hostile.

## R10 — Settlement coupling

**Finding**: `Modules/SettlementPayout` is scaffold-only (models, migrations,
filters, one stray User controller — no services). `settlement_lines.source`
is a `nullableMorphs`, so a settlement line can already point at an
`OrderItemCommission` or a `CommissionAdjustment` without Commission owning
any linkage column.

**Decision**: Commission owns only its own `status` (`pending` → `available`
→ `settled` / `reversed`) and `settled_at`, plus `CommissionSettlementQuery`
(pure read) and `markSettled()` (the one state transition SettlementPayout
drives). No `settlement_id` column in Commission — that would invert the
dependency and duplicate `settlement_lines`.

**Immutability**: a `settled` row rejects mutation with
`SettledCommissionMutationException`; post-settlement corrections are
compensating adjustments, per `prompt.md`.

## R11 — Namespace and module boundary

**Finding**: every real file is `Modules\Commission\App\…`. The doc header's
`Modules\MarketplaceOperations\App\Commission` matches nothing;
`Modules/MarketplaceOperations/` is a separate module with 4 PHP files.

**Decision**: `Modules\Commission\App` is authoritative; the doc header is
corrected as a documentation task, not honoured as a requirement.
