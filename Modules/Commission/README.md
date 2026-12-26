# Commission Module

An auditable, append-only marketplace commission engine. Calculates the
marketplace commission for each vendor-owned order item after successful
payment capture, reverses commission proportionally on refunds/returns, and
exposes tenant/vendor/admin APIs with strict tenant scoping.

**Namespace**: `Modules\Commission\App`
**Spec**: `specs/057-commission/`

---

## Architecture overview

The public service delegates to the calculation, capture and reversal components.

```
Controller → CommissionServiceInterface (façade)
                ├─ CommissionRuleResolver      (deterministic rate resolution)
                ├─ CommissionBaseBuilder        (frozen-snapshot base)
                ├─ CommissionCalculator         (bcmath, scale 2, half-up)
                ├─ CreateOrderItemCommissionAction (capture, idempotent)
                ├─ ReverseCommissionAction      (proportional clawback)
                ├─ CreateCommissionAdjustmentAction (manual adjustments)
                ├─ CommissionPreviewServiceInterface (non-binding preview)
                └─ CommissionSettlementQuery    (read-time aggregation)
```

The [service provider](App/Providers/CommissionServiceProvider.php) binds each
repository contract. Services and actions decide eligibility and transaction
boundaries. Repositories handle SQL, row locks and persistence.

| Contract | Responsibility |
|---|---|
| [CommissionRuleRepositoryInterface](App/Contracts/CommissionRuleRepositoryInterface.php) | Serialize changes under the store lock, validate references, resolve approved vendor contracts and fetch active candidates. |
| [OrderItemCommissionRepositoryInterface](App/Contracts/OrderItemCommissionRepositoryInterface.php) | Read order confirmation evidence and persist the frozen fee, retry state and settlement status. |
| [CommissionAdjustmentRepositoryInterface](App/Contracts/CommissionAdjustmentRepositoryInterface.php) | Lock the store for posting, check idempotency and read or append adjustments. |
| [CommissionFinanceReportRepositoryInterface](App/Contracts/CommissionFinanceReportRepositoryInterface.php) | Aggregate recognized fees and pending refund effects by currency, and read statement rows. |

---

## Rule precedence

Resolution is deterministic. For a given `(tenant, vendor, product, category)`
context, exactly one rate wins:

1. **Highest `priority`** active rule
2. On a priority tie, the order is product → category → vendor → tenant-wide. An exact currency wins a further tie.
3. **Vendor-tenant contract** (`tenant_vendors.commission_percentage`, approved only)
4. **Platform default** (`default_commission_percentage` setting)
5. **Config fallback** (`commission.default_percentage_fallback`)

A fully-identical tie (same priority AND specificity) raises
`AmbiguousCommissionRuleException` naming both rule ids — the engine never
silently picks.

---

## Commission base formula

For pricing snapshot version 2 or later, capture reads the exact paid line
basis from Order. The fee calculation adds the store's coupon and price list
funding to the buyer-paid gross, then applies the tax policy using the frozen
line tax once. Refund ratios use the buyer-paid gross. Missing exact amounts
leave a retry record. A fully subsidized version 3 line requires funding review.

Legacy orders use the discount-adjusted line total and per-unit tax multiplied
by quantity. The exclusive policy subtracts tax. An inclusive policy keeps it
in the base. Optional shipping shares apply only if configured and supplied.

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
snapshot. The active store limits both order and order-item reads. The action
locks the order item before checking for a prior capture or retry record.

### Refund / return reversal

```
RefundService::markSucceeded() / settle()
  → attemptCommissionClawback($refund)
    → container->make('commission.refund-clawback')->handle($refund)
      → RefundClawbackHandler → ReverseCommissionAction
        → per refund_items row: proportional reversal, capped at remaining
        → CommissionReversed (after commit)
```

The reversal uses the change in the rounded cumulative fee target at each
refund's position in settlement order. A lock on the original fee protects
the remaining cap. Replay uses the unique refund and order-item pair.
The original amount stays intact.

If a legacy item has no fee snapshot, the refund and item must belong to the
same store and order. An eligible percentage rule can supply a provisional
reversal, marked `computed_from_current_rule`. A mismatched reference aborts
the transaction. Return adjustments use the refund command's typed source,
with reason text as a fallback for older records.

### Settlement

SettlementPayout owns settlement periods and payouts. Commission checks the
active store before reading totals, enumerating sources or changing status.
All three operations also scope the ledger to the requested seller and currency.
Windows include the UTC start and exclude the UTC end.

Recognized fees plus proven automatic reversals determine net commission.
Manual seller adjustments retain their sign and appear separately. A missing
reversal proof can leave net commission unknown and hold settlement. Pending
fees remain outside settlement. Only eligible, unsettled available or reversed
fees transition to settled, and repeating the transition changes zero rows.
Attempts to edit or delete a settled fee raise `SettledCommissionMutationException`.
Corrections use compensating adjustments.

---

## Worked examples

### Full refund

- Capture: line_total = 100.00, rate = 10% → commission = 10.00
- Full refund of 100.00 → reversal = 10.00 × (100/100) = **−10.00**
- An unsettled fee moves to `reversed`. An already settled fee retains its status.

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

## Regression coverage

- [CommissionCaptureTest](Tests/Feature/CommissionCaptureTest.php) covers store isolation, confirmation requirements and replay.
- [CommissionReversalTest](Tests/Feature/CommissionReversalTest.php) checks refund matching with and without fee snapshots, cumulative rounding, replay and reversal caps.
- [SettlementAndAdjustmentTest](Tests/Feature/SettlementAndAdjustmentTest.php) covers store context, settlement eligibility and immutability.
- [ProfitFeeAttributionTest](../Reports/Tests/Feature/ProfitFeeAttributionTest.php) verifies fee attribution across reports.
- [FinanceStatementExportTest](../SettlementPayout/Tests/Feature/FinanceStatementExportTest.php) verifies exported statement effects.
