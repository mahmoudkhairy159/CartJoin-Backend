# Data Model: Commission Module Implementation

> Re-planned 2026-08-05. **Three new migrations are required** — this
> supersedes the previous draft's "no new migrations" claim, which assumed a
> narrower engine with no audit trail, no currency, and no settlement state.
>
> All three are **Commission-owned** and only touch Commission's own tables.
> No other module's migration is reopened (the precedent Refund set with
> `add_refund_caches_to_orders_and_order_items`).

## Migration 1 — `commission_rules`: scope columns and indexes

Adds product scoping and the indexes `prompt.md` requires.

| Change | Detail |
|---|---|
| `product_id` | `unsignedBigInteger` nullable, after `vendor_id`. Soft reference (no FK) — mirrors `order_items.product_id`, so a deleted product cannot cascade away a rule's history. |
| index | `(tenant_id, category_id)` |
| index | `(tenant_id, product_id)` |
| index | `(tenant_id, status, priority)` — the resolver's hot path |

Existing columns are unchanged: `tenant_id` (FK → tenants, cascade),
`vendor_id`, `category_id`, `type` ENUM(`percentage`,`fixed`) default
`percentage`, `value` `decimal(10,2)`, `priority` `integer` default `0`,
`status` ENUM(`active`,`inactive`) default `active`, timestamps, and the
existing `(tenant_id, vendor_id)` / `(tenant_id, status)` indexes.

**No unique index on the scope tuple** — deliberate; see research.md R8
(MySQL treats each NULL as distinct, which would make the constraint useless
exactly where ambiguity matters most). The guard is transactional and
application-level, with a concurrency test.

### Scope validity (application-enforced)

Exactly one of the four scopes:

| Scope | `product_id` | `category_id` | `vendor_id` | Specificity |
|---|---|---|---|---|
| product | set | null | null | 4 (most specific) |
| category | null | set | null | 3 |
| vendor | null | null | set | 2 |
| tenant-wide | null | null | null | 1 |

Every non-null reference must resolve **within the rule's tenant**.

## Migration 2 — `order_item_commissions`: make the record explain itself

Turns a bare figure into an auditable snapshot.

| Column | Type | Notes |
|---|---|---|
| `commission_base_amount` | `decimal(12,2)` default `0` | The base the rate was applied to |
| `commission_type` | `unsignedTinyInteger` | `CommissionRuleType` snapshot (1 = percentage, 2 = fixed) |
| `commission_value` | `decimal(10,2)` | The rule's `value` at calculation time |
| `commission_rule_id` | `unsignedBigInteger` nullable | Null when the rate came from the vendor contract or a default. Soft reference — rules are deactivated, never deleted, when referenced |
| `resolution_source` | `string(30)` | `product_rule` / `category_rule` / `vendor_rule` / `tenant_rule` / `vendor_contract` / `platform_default` / `config_default` |
| `resolution_trace` | `json` nullable | Every tier consulted, in order, with why it did or did not win |
| `currency_id` | `unsignedBigInteger` | FK → `currencies`, `restrict` — snapshot of `orders.currency_id` |
| `status` | `unsignedTinyInteger` default `1` | `CommissionStatus`: 1 = pending, 2 = available, 3 = settled, 4 = reversed |
| `settled_at` | `timestamp` nullable | Stamped by `markSettled()` |
| `base_components` | `json` nullable | `{line_gross, line_tax, line_net, shipping_share, tax_treatment, include_shipping}` — the inputs, so the base is re-derivable |

Column modification:

| Column | Change | Why |
|---|---|---|
| `commission_percentage` | `decimal(5,2)` → **nullable** | A `fixed` rule has no percentage. Laravel 12 changes columns natively (no `doctrine/dbal`). |

Constraints and indexes added:

| Constraint | Purpose |
|---|---|
| `UNIQUE (tenant_id, order_item_id)` | **Capture idempotency, at the database** (REQ-057-010) — not merely an application check |
| index `(tenant_id, vendor_id, status)` | Settlement and vendor listing |
| index `(tenant_id, currency_id, created_at)` | Period/currency aggregation |
| index `(commission_rule_id)` | The referenced-rule check that blocks hard deletes |

Unchanged: `tenant_id`, `order_id`, `order_item_id`, `vendor_id`,
`gross_amount`, `commission_amount`, `created_at` (`useCurrent`, no
`updated_at` — the row is write-once by construction).

## Migration 3 — `commission_adjustments`: a real ledger

| Column | Type | Notes |
|---|---|---|
| `order_id` | `unsignedBigInteger` nullable | Null for a vendor-level manual adjustment |
| `order_item_id` | `unsignedBigInteger` nullable | |
| `refund_id` | `unsignedBigInteger` nullable | Soft reference; the idempotency half-key |
| `order_item_commission_id` | `unsignedBigInteger` nullable | The commission being reversed |
| `type` | `unsignedTinyInteger` default `5` | `CommissionAdjustmentType`: 1 = refund, 2 = return, 3 = correction, 4 = goodwill, 5 = manual |
| `currency_id` | `unsignedBigInteger` | FK → `currencies`, `restrict` |
| `metadata` | `json` nullable | Refunded gross, refunded quantity, ratio used, system/actor source |

Constraints and indexes added:

| Constraint | Purpose |
|---|---|
| `UNIQUE (refund_id, order_item_id)` | **Refund reversal idempotency** (REQ-057-014). Both columns are nullable, so manual adjustments (both null) remain unconstrained — MySQL's NULL-distinctness works *for* us here |
| index `(tenant_id, vendor_id, created_at)` | Vendor + settlement-period aggregation |
| index `(order_item_commission_id)` | Cumulative-reversal cap lookup |
| index `(order_item_id)` | Order-item audit lookup |

Unchanged: `tenant_id` (FK → tenants, cascade), `vendor_id`, `amount`
(`decimal(12,2)`, **signed** — negative for clawbacks), `reason` (`text`
nullable at the DB level; **required by validation** for `correction`,
`goodwill`, `manual`), `nullableMorphs('actor')`, `created_at` (`useCurrent`,
no `updated_at` — append-only).

`amount != 0` is enforced by validation and by the domain action, not by a
CHECK constraint (this codebase uses none, and MySQL 5.7 would silently
ignore one).

## New backed enums (`Modules/Commission/App/Enums/`)

All carry the project's standard helper set (`getValues`, `getNames`,
`toArray`, `isValidValue`, `isValidName`, `label()`).

| Enum | Backing | Values |
|---|---|---|
| `CommissionRuleType` | **string** | `percentage`, `fixed` — casts the existing MySQL ENUM column, no schema change |
| `CommissionRuleStatus` | **string** | `active`, `inactive` — same |
| `CommissionRuleScope` | string | `product`, `category`, `vendor`, `tenant` — derived, not stored; carries the specificity ranking |
| `CommissionStatus` | **int** | 1 `pending`, 2 `available`, 3 `settled`, 4 `reversed` |
| `CommissionAdjustmentType` | **int** | 1 `refund`, 2 `return`, 3 `correction`, 4 `goodwill`, 5 `manual` |
| `CommissionResolutionSource` | **string** | `product_rule`, `category_rule`, `vendor_rule`, `tenant_rule`, `vendor_contract`, `platform_default`, `config_default` |
| `TaxTreatment` | string | `exclusive`, `inclusive`, `inherit` — the base policy switch |

String vs. int backing follows research.md R9: existing ENUM columns get
string enums (no migration); new columns get tinyint + int enums (Refund's
precedent); `resolution_source` stays a readable string because it is
surfaced verbatim in audit output.

## Immutable DTOs (`App/DTOs/`)

`readonly` classes, no Eloquent, no container:

| DTO | Carries |
|---|---|
| `ResolvedRate` | `type`, `value`, `source`, `ruleId`, `priority`, `specificity`, `trace` |
| `CommissionBase` | `lineGross`, `lineTax`, `lineNet`, `shippingShare`, `base`, `taxTreatment`, `includeShipping` |
| `CalculatedCommission` | `base`, `amount`, `percentage` (nullable), `type`, `value`, `currencyId` |
| `ReversalPlan` | `orderItemCommissionId`, `refundedGross`, `ratio`, `reversalAmount`, `alreadyReversed`, `cap` |

## Contracts (`App/Contracts/`)

`CommissionServiceInterface` — the façade other modules bind against:

| Method | Purpose |
|---|---|
| `resolveRate(int $tenantId, int $vendorId, ?int $productId = null, ?int $categoryId = null): ResolvedRate` | REQ-057-004 |
| `preview(int $tenantId, int $vendorId, array $input): array` | REQ-057-008 — non-binding |
| `captureForOrder(int $orderId): array` | REQ-057-009/010 — returns the rows created or already present |
| `captureForOrderItem(int $orderItemId): OrderItemCommission` | Single-line capture, idempotent |
| `reverse(Refund $refund): array` | REQ-057-012/013 — the adjustments written |
| `recordAdjustment(CommissionAdjustmentData $data): CommissionAdjustment` | REQ-057-016 |
| `settlementTotals(int $tenantId, int $vendorId, int $currencyId, string $from, string $to): array` | REQ-057-021 |
| `markSettled(int $tenantId, int $vendorId, int $currencyId, string $from, string $to): int` | REQ-057-021 |

`CommissionClawbackPortInterface` — `handle(Refund $refund): void`. Bound to
the container key **`commission.refund-clawback`**, which is the exact key
`RefundService::attemptCommissionClawback()` already resolves.

## Domain components

Small, individually testable, per `prompt.md`:

`CommissionRuleResolver` · `CommissionBaseBuilder` · `CommissionCalculator` ·
`CreateOrderItemCommissionAction` · `ReverseCommissionAction` ·
`CreateCommissionAdjustmentAction` · `CommissionPreviewService` ·
`CommissionSettlementQuery` · report queries
(`CommissionByVendorQuery`, `CommissionByCategoryQuery`,
`MarketplaceTakeRateQuery`, `ClawbackRatioQuery`, `VendorStatementQuery`).

`CommissionService` is a façade over these — it holds no calculation logic.

## Exceptions (`App/Exceptions/`)

`CommissionConfigurationMissingException` ·
`AmbiguousCommissionRuleException` · `InvalidTenantRelationshipException` ·
`DuplicateCommissionException` · `ReversalExceedsCommissionException` ·
`SettledCommissionMutationException` ·
`UnsupportedCurrencyPrecisionException` · `CommissionRuleInUseException`
(blocks hard-deleting a referenced rule).

## Events (`App/Events/`)

Scalar ids only, dispatched **after commit**:
`OrderItemCommissionCreated` · `CommissionReversed` ·
`CommissionAdjustmentCreated`.

## State / lifecycle

```text
OrderItemCommission:  pending ──(settlement window opens)──> available
                              ──(markSettled)──> settled        [immutable]
                              ──(cumulative reversal == amount)──> reversed

CommissionAdjustment: append-only. Never updated, never deleted.
```

Net commission for a vendor/currency/period is always computed at read time:

```text
SUM(order_item_commissions.commission_amount) + SUM(commission_adjustments.amount)
```

Nothing denormalized, nothing cached, nothing rewritten.

## Cross-module reads (no writes)

| Table | Used for |
|---|---|
| `orders` | `currency_id`, `shipping_total`, `tenant_id` |
| `order_items` | `line_total`, `tax_amount`, `quantity`, `product_id`, `tenant_id` |
| `products` | `vendor_id` — the ownership hop |
| `tenant_vendors` | `commission_percentage`, `status` (approved) |
| `refunds` / `refund_items` | `amount`, `tax_amount`, `quantity`, `order_item_id` |
| `platform_settings` (via `PlatformSettingServiceInterface`) | `default_commission_percentage` |
| `tenant_settings` | `tax_mode`, only under the `inherit` policy |

## Settings registry addition (Settings-owned file, one key)

`Modules/Settings/config/settings_registry.php`, `platform` scope:

```php
'default_commission_percentage' => [
    'key' => 'default_commission_percentage',
    'type' => SettingType::NUMBER->value,
    'value' => 0,
    'validation' => ['nullable', 'numeric', 'min:0', 'max:100'],
    'section' => SettingSection::…,          // the finance/marketplace section
    'display_name' => 'Default Marketplace Commission (%)',
    'is_encrypted' => false,
],
```

This is the registry's own documented extension point ("the ONLY source of
truth for which setting keys exist"). It is a `platform`-scope key, so it
needs no `tenant_settings` column.
