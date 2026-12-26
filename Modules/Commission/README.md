# Commission Module

An auditable, append-only marketplace commission engine. Calculates the
marketplace commission for each vendor-owned order item after successful
payment capture, reverses commission proportionally on refunds/returns, and
exposes tenant/vendor/admin APIs with strict tenant scoping.

**Namespace**: `Modules\Commission\App`
**Spec**: `specs/057-commission/`

---

## Architecture overview

The calculation domain is decomposed into small, individually testable
components rather than concentrated in one service class:

```
Controller → CommissionServiceInterface (façade)
                ├─ CommissionRuleResolver      (deterministic rate resolution)
                ├─ CommissionBaseBuilder        (frozen-snapshot base)
                ├─ CommissionCalculator         (bcmath, scale 2, half-up)
                ├─ CreateOrderItemCommissionAction (capture, idempotent)
                ├─ ReverseCommissionAction      (proportional clawback)
                ├─ CreateCommissionAdjustmentAction (manual adjustments)
                ├─ CommissionPreviewService     (non-binding preview)
                └─ CommissionSettlementQuery    (read-time aggregation)
```

`CommissionService` is a **façade only** — it holds no calculation logic.

---

## Rule precedence

Resolution is deterministic. For a given `(tenant, vendor, product, category)`
context, exactly one rate wins:

1. **Highest `priority`** active rule
2. On priority tie, **most specific scope**: product → category → vendor → tenant-wide
3. **Vendor-tenant contract** (`tenant_vendors.commission_percentage`, approved only)
4. **Platform default** (`default_commission_percentage` setting)
5. **Config fallback** (`commission.default_percentage_fallback`)

A fully-identical tie (same priority AND specificity) raises
`AmbiguousCommissionRuleException` naming both rule ids — the engine never
silently picks.

---

## Commission base formula

Built from frozen order-item snapshots (never live data after capture):

```
line_gross   = order_items.line_total          (tax-inclusive, discount-applied)
line_tax     = order_items.tax_amount × quantity
line_net     = line_gross − line_tax
shipping     = pro-rata on line_net (only when commission.base.include_shipping = true)
commission_base = line_net (+ shipping_share, + tax under inclusive policy)
```

**Defaults** (behind config, changeable without rewriting the domain):

| Setting | Default |
|---|---|
| `commission.base.include_shipping` | `false` |
| `commission.base.tax_treatment` | `exclusive` (`inclusive` / `inherit`) |
| `commission.fixed_cap_at_base` | `true` |
| `commission.rounding.scale` | `2` |
| `commission.default_percentage_fallback` | `0.00` |

---

## Rounding policy

- **bcmath only**, never floats.
- Scale **2** for stored money; scale **4** for intermediate ratios.
- **Half-up** rounding at the cent boundary.
- One rounding per calculation; line-allocation remainder to the last line by
  `order_items.id ASC`.
- The same input always produces the same result (determinism tested).

---

## Lifecycle

### Capture (payment confirmed)

```
PaymentService → PaymentSucceeded
  → ConfirmOrderOnPaymentSucceeded → OrderService::confirmOrder()
    → OrderConfirmed (dispatched INSIDE the transaction)
      → OnOrderConfirmedListener (synchronous in the confirmation transaction)
        → CreateOrderItemCommissionAction (per vendor-owned item)
          → resolve → build base → calculate → persist snapshot
          → OrderItemCommissionCreated (after commit)
```

The selected rate and category are fixed in a pending snapshot when the order
is confirmed. Funding promotion is separate and happens after commit. The
`UNIQUE (tenant_id, order_item_id)` constraint makes replay return the original
snapshot. A rule or pricing evidence failure leaves a scoped retry record with
the original vendor, category, and any successfully resolved rate. The
commission repair job processes a bounded batch alongside availability repair.
Manual capture requires a confirmed original order and can replay an existing
snapshot.

### Refund / return reversal

```
RefundService::markSucceeded() / settle()
  → attemptCommissionClawback($refund)
    → container->make('commission.refund-clawback')->handle($refund)
      → RefundClawbackHandler → ReverseCommissionAction
        → per refund_items row: proportional reversal, capped at remaining
        → CommissionReversed (after commit)
```

- Reversal = `original.commission_amount × (refunded_line_gross ÷ original.gross_amount)`
- Capped at `commission_amount − already_reversed`, under a row lock.
- Append-only: the original `OrderItemCommission` money columns are **never** edited.
- `UNIQUE (refund_id, order_item_id)` on `commission_adjustments` is the
  idempotency guard.

### Settlement

The Commission module does **not** create settlement periods or payouts. It
provides:

- `CommissionSettlementQuery::totals()` — pure-read aggregation:
  `SUM(commission_amount) + SUM(adjustments.amount)`.
- `CommissionSettlementQuery::markSettled()` — transitions
  `pending/available → settled`, idempotent.

A `settled` row is **immutable** — `guardNotSettled()` throws
`SettledCommissionMutationException`. Post-settlement corrections are
compensating adjustments.

---

## Worked examples

### Full refund

- Capture: line_total = 100.00, rate = 10% → commission = 10.00
- Full refund of 100.00 → reversal = 10.00 × (100/100) = **−10.00**
- Commission status flips to `reversed`.

### Partial refund

- Capture: line_total = 100.00, rate = 10% → commission = 10.00
- Partial refund of 30.00 → reversal = 10.00 × (30/100) = **−3.00**
- Remaining reversible = 10.00 − 3.00 = 7.00

### Multiple partial refunds

- Two refunds of 60.00 each against a 100.00 line:
  - First: 10.00 × (60/100) = −6.00 (remaining 4.00)
  - Second: capped at 4.00 (cannot exceed remaining)
- Cumulative |reversal| never exceeds the original commission.

---

## API endpoints

The [ledger service](App/Services/CommissionLedgerService.php) receives a [scope](App/DTOs/CommissionLedgerScope.php) derived from the authenticated guard. A filter can narrow the result within that scope. A cross-store or cross-vendor record lookup returns 404. Lists accept `page`, `per_page`, `search`, linked IDs and two-element `dateRange` and `amountRange` arrays. The default page holds 15 entries. The Admin picker defaults to 20. Both cap at 100.

Vendor pages load translated currency names together and group fee evidence by store, seller and currency. An unverified reversal yields `fee_summary_complete: false` and a null net fee. Manual amounts retain their sign separately. Manual writes require a reason, a nonzero signed amount with up to two decimal places, and an idempotency key. Older Admin clients can still send the key in metadata. A contradictory top-level key is rejected. Tenant clients must use the top-level key.

### Tenant API (`auth:tenant-api`)

| Method | Path | Permission |
|---|---|---|
| GET | `/api/tenant/v1/commission-rules` | `commission.manage` |
| POST | `/api/tenant/v1/commission-rules` | `commission.manage` |
| GET | `/api/tenant/v1/commission-rules/{id}` | `commission.manage` |
| PUT/PATCH | `/api/tenant/v1/commission-rules/{id}` | `commission.manage` |
| DELETE | `/api/tenant/v1/commission-rules/{id}` | `commission.manage` |
| POST | `/api/tenant/v1/commission-rules/{id}/activate` | `commission.manage` |
| POST | `/api/tenant/v1/commission-rules/{id}/deactivate` | `commission.manage` |
| GET | `/api/tenant/v1/commissions` | `commission.show` |
| GET | `/api/tenant/v1/commissions/{id}` | `commission.show` |
| GET | `/api/tenant/v1/commissions/preview` | `commission.manage` |
| POST | `/api/tenant/v1/commissions/capture` | `commission.manage` |
| POST | `/api/tenant/v1/commissions/export` | `commission.show` |
| GET | `/api/tenant/v1/commissions/exports/{id}` and `/{id}/download` under `/commissions/exports` | `commission.show` |
| GET | `/api/tenant/v1/commission-adjustments` | `commission.show` |
| POST | `/api/tenant/v1/commission-adjustments` | `commission.adjust` |

### Vendor API (`auth:vendor-api`) — **READ-ONLY**

| Method | Path | Permission |
|---|---|---|
| GET | `/api/vendor/v1/commissions` | `commission.show` |
| GET | `/api/vendor/v1/commissions/{id}` | `commission.show` |
| GET | `/api/vendor/v1/commission-adjustments` | `commission.show` |
| POST | `/api/vendor/v1/commissions/export` | `commission.show` |
| GET | `/api/vendor/v1/commissions/exports/{id}` and `/{id}/download` under `/commissions/exports` | `commission.show` |

`X-Tenant-ID` selects the active tenant workspace (resolved by
`ResolveVendorTenantMiddleware`). Requesting an export leaves the finance ledger intact.
`resolution_trace` is withheld from vendor payloads; `resolution_source` is present.

### Admin API (`auth:admin-api`)

| Method | Path | Permission |
|---|---|---|
| GET | `/api/admin/v1/commissions` | `commission.show` |
| GET | `/api/admin/v1/commissions/{id}` | `commission.show` |
| GET | `/api/admin/v1/commissions/reports` | `commission.report` |
| POST | `/api/admin/v1/commissions/export` | `commission.report` |
| GET | `/api/admin/v1/commissions/exports/{id}` and `/{id}/download` under `/commissions/exports` | `commission.report` |
| GET | `/api/admin/v1/commission-adjustments` | `commission.show` |
| POST | `/api/admin/v1/commission-adjustments` | `commission.adjust` |

The [finance statement contract](../../documentation/modules/settlement-payout.md#private-finance-statement-downloads)
defines the dates, filters, status and authenticated download.

---

## Permissions

Defined in `config/{acl,tenant_acl,vendor_acl}.php`, merged into the global
`acl` / `tenant-acl` / `vendor-acl` keys:

| Key | Surface | Action |
|---|---|---|
| `commission.manage` | tenant | manage rules, preview, capture |
| `commission.show` | tenant, vendor, admin | view commissions |
| `commission.adjust` | tenant, admin | record manual adjustments |
| `commission.report` | admin | view reports |

---

## Events

**Emitted** (after commit, scalar ids only):

- `OrderItemCommissionCreated` — capture
- `CommissionReversed` — refund/return clawback
- `CommissionAdjustmentCreated` — manual adjustment

**Consumed**:

- `Modules\Order\App\Events\OrderConfirmed` triggers pending capture before
  the order confirmation commits.

**Ports filled**:

- `commission.refund-clawback` → `RefundClawbackHandler::handle(Refund)` —
  the exact key `RefundService::attemptCommissionClawback()` resolves.

---

## Settlement integration

`SettlementPayout` aggregates via `CommissionServiceInterface::settlementTotals()`
and `markSettled()`. No `settlement_id` column exists in Commission — the
dependency points the other way (SettlementPayout references Commission rows
through `settlement_lines.source` morph).

---

## Tenant isolation controls

- `tenant_id` is derived from authenticated context or trusted order data,
  never the request body.
- Cross-tenant resource requests return **404, not 403**.
- Vendor reads are dual-scoped (`vendor_id` + resolved `tenant_id`) and
  require an approved `tenant_vendors` link.
- Rule scope references (vendor/product/category) are tenant-validated at
  write time.
- Queued listeners serialize stable ids and re-resolve tenant context from
  the database.

---

## Open business decisions

1. **Order-level coupon discount allocation**: `order_items.line_total` is
   already discount-applied; order-level `coupon_discount` is not split to
   lines (no frozen allocation exists today). Recorded as a future
   enhancement.
2. **Return vs refund adjustment typing**: the `type` is inferred from the
   refund's reason string today. A dedicated `return_request_id` column on
   refunds would make this deterministic.
3. **Non-2-dp currencies**: guarded by `UnsupportedCurrencyPrecisionException`
   — no currency on the platform currently uses a precision other than 2.
