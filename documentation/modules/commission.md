# Commission Module

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

> **Status:** Implemented (specs/057-commission) — full commission engine with deterministic rule resolution, bcmath calculation, immutable per-order-item snapshots, append-only reversal via the `commission.refund-clawback` port, manual adjustments, settlement queries, and Tenant/Vendor/Admin API surfaces. See the module [README](../../Modules/Commission/README.md).

**Namespace**: `Modules\Commission\App`
**Guards**: `auth:admin-api`, `auth:tenant-api`, `auth:vendor-api`
**Route files**: `admin-api.php`, `tenant-api.php`, `vendor-api.php`
**Priority**: P1 - marketplace revenue accounting

## Status and type storage

### Vendor-payable source correction (development, 19 November 2026)

`settlementSources` now separates five signed effects: `sale` credits the frozen paid merchandise gross; `commission` deducts its fee; `refund` deducts actual succeeded original-line gross; `commission_reversal` credits the automatically reversed fee; `manual_adjustment` preserves the existing signed vendor credit/debit. Gross100 minus fee10 is vendor payable90, not10. Zero-fee refunds do not depend on a commission-adjustment record. Source IDs plus kind have stable independent keys; Settlement owns exactly-once line acceptance. Sources retain original order IDs for its independent reconciliation.

Canonical captures use the Order-owned paid-item-basis port. Version 3 records the exact checkout line amounts and their store-funded coupon share. Paid gross subtracts the customer's allocated coupon and loyalty redemption. Wallet and gift-card funding remain money. Commission uses paid gross plus the frozen store-funded merchandise share, using original frozen tax once. The stored customer gross still governs refund clawbacks. Vendor statements show the coupon funding credit separately and reverse it proportionally as actual merchandise refunds succeed. A full monetary refund reverses the remaining funding to the cent. Shipping discounts affect the customer quote and are outside the merchandise commission basis.

Version 2 retains its original paid-item reconstruction. Null/1 pricing and already-recorded financial snapshots keep their declared legacy baseline. Original item vendor ownership wins over an edited product owner, and canonical first-party items do not acquire a vendor from today's catalog.

Store-sponsored merchandise with zero customer-paid value remains pending
for finance review. The commission record marks `coupon_funding_review_required`
and records the verification time if there is trusted payment and settlement
evidence. For a zero-charge invoice, proof requires a captured `system_credit`
payment, the confirmed invoice redemption, and the order's frozen settlement
and store subsidy. It remains outside paid-purchase cohort reporting. A
zero-money return has physical inspection records but no settled refund to
establish a funding reversal. The affected commission and subsidy stay out
of automatic payout, while other items in the same order can settle normally.

Confirmation alone creates a pending fee snapshot, never payable money. Availability requires a retained full-funding decision for that own frozen child and trusted original order provenance. Funding before or after snapshot creation is handled by queued ID-only observation and a rotating, bounded pending scan. Failed test attempts alone are not genuine capture; canonical test/unknown funding cannot promote. Existing restricted stores can still receive finance servicing. Collection is forward-only, without legacy payment backfill or provider calls.

`available_at` records the actual first successful promotion, with original `funding_occurred_at` and `funding_recorded_at` retained separately. Delayed capture or repair cannot backdate a new payable effect into a closed prior period. Actual succeeded refund clawbacks are replayed through the Refund-owned port before promotion, preserving the Refund→Commission lock order and idempotent refund/item identity. Fully reversed snapshots retain that state while gaining funding proof. Cumulative full monetary refunds consume the exact remaining fee, including a final rounding cent, without using physical quantities, mutable caches or manual corrections.

Source windows are half-open UTC and normalize ISO inputs before SQL comparisons, including legacy second-precision and microsecond boundaries. New originals use availability time; existing already-available legacy rows retain creation-time compatibility. Refunds and automatic reversal effects that predate first availability enter the first recognition period with the original sale, rather than disappearing into an earlier closed period. Missing original settlement timing fails closed for review.

Historical fee summaries include available/settled originals and reversed originals only with recognized availability/settlement proof. Only negative automatic REFUND/RETURN adjustments with exact original scope and actual succeeded refund-line proof reduce platform fees. Unproven automatic adjustments are unknown, not invented income. Positive or negative manual vendor adjustments are exposed separately and never silently inverted or counted as platform fees/profit. Both public manual requests and the manual action reject system-only refund/return types.

SettlementPayout retains tenant finance cases for known funded capture gaps,
unproven refund effects and retained subsidy holds. Commission exposes scoped
evidence for case review. Review actions do not promote a pending original or
create a reversal. See [Finance exception review](settlement-payout.md#finance-exception-review).

Vendor detail/list `net_after_adjustments` is the assessed fee after proven automatic reversals; `manual_vendor_adjustments` is a separate signed vendor effect and `fee_summary_complete` distinguishes unknown history. A positive manual vendor credit does not inflate the fee card. These values are not a claim of actual payout or profit. Live provider activation and deployment remain separate.

Commission rule type stores 1 for percentage and 2 for fixed. Status stores 1 for active and 2 for inactive. APIs and filters accept the same wire names, and immutable commission snapshots retain their prior representation.

Rule writes validate the resulting type, value, scope and active priority as one state. Creation, activation and updates serialize on the tenant row to prevent same-scope active priority conflicts. Order confirmation records the pending rate and reporting category within the confirmation transaction. Recoverable failures retain a retry receipt for the item and keep any rate already resolved. Legacy gaps without a receipt require review of the original terms.

## Responsibility

Contracted vendor orders capture `tenant_price_list_funding` separately
from buyer-paid gross and coupon funding. The funded contribution enters
the existing commission base alongside coupon funding. The customer-paid
gross remains the denominator for automatic refund clawbacks. A funded line
with zero customer-paid gross follows the existing funding review hold.

Calculates marketplace commission owed by vendors based on vendor-tenant contracts, product category, campaign funding, refunds, returns, tax handling, and settlement periods.

## Models

| Model | Table | Key Fields |
|---|---|---|
| `CommissionRule` | `commission_rules` | `tenant_id`, `vendor_id`, `category_id`, `type`, `value`, `priority`, `status` |
| `OrderItemCommission` | `order_item_commissions` | `tenant_id`, `order_id`, `order_item_id`, `vendor_id`, `gross_amount`, `commission_amount` |
| `CommissionAdjustment` | `commission_adjustments` | `tenant_id`, `vendor_id`, `amount`, `reason`, `actor_type`, `actor_id` |

## Database Tables

### `commission_rules`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `vendor_id` | bigint unsigned | nullable |
| `category_id` | bigint unsigned | nullable |
| `type` | unsigned tinyint | 1 percentage (default), 2 fixed |
| `value` | decimal(10,2) | — |
| `currency_id` | bigint unsigned | nullable, references `currencies` |
| `fixed_amount` | decimal(10,2) | nullable flat component for percentage rules |
| `minimum_amount` | decimal(10,2) | nullable fee floor |
| `priority` | integer | default `0` |
| `status` | unsigned tinyint | 1 active (default), 2 inactive |
| `effective_from`, `effective_until` | datetime | nullable inclusive start and exclusive end, UTC |
| `replaces_rule_id` | bigint unsigned | nullable previous rule in the same tenant, with at most one successor |
| `created_at` | timestamp | — |
| `updated_at` | timestamp | — |

Indexes: `INDEX(tenant_id, vendor_id)`, `INDEX(tenant_id, status)`

---

### `order_item_commissions`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `order_id` | bigint unsigned | — |
| `order_item_id` | bigint unsigned | — |
| `vendor_id` | bigint unsigned | — |
| `gross_amount` | decimal(12,2) | — |
| `commission_amount` | decimal(12,2) | — |
| `commission_percentage` | decimal(5,2) | — |
| `created_at` | timestamp | useCurrent |

Indexes: `INDEX(tenant_id, vendor_id)`, `INDEX(order_id)`, `INDEX(order_item_id)`

---

### `commission_adjustments`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned | PK |
| `tenant_id` | bigint unsigned | FK → tenants, cascade |
| `vendor_id` | bigint unsigned | — |
| `amount` | decimal(12,2) | — |
| `reason` | text | nullable |
| `actor_id` | bigint unsigned | nullable (nullableMorphs) |
| `actor_type` | varchar | nullable (nullableMorphs) |
| `created_at` | timestamp | useCurrent |

Indexes: `INDEX(tenant_id, vendor_id)`

---

## Key Workflows

1. **Order-item confirmation** — `OnOrderItemConfirmedListener` (fired once
   an order item's payment is captured) calls
   `CommissionService::calculate($orderItem)`, which resolves the applicable
   rule (product/category rule → vendor rule → tenant default, by
   `priority`) and writes an `OrderItemCommission` row.
2. **Refund reversal** — when a `Refund` is issued against a commissioned
   order item, `CommissionService::reverse($refund)` writes a negative
   `CommissionAdjustment`, never edits the original `OrderItemCommission` row.
3. **Settlement pickup** — the SettlementPayout module aggregates
   `order_item_commissions` + `commission_adjustments` for a vendor/period
   into a `Settlement`; Commission itself does not group by period.
4. **Manual adjustment** — tenant/platform admin can record a goodwill or
   correction adjustment with a required `reason`, always audit-logged.

## API Endpoints (planned)

```
GET  /api/tenant/v1/commission-rules              tenantPermission:commission.manage
POST /api/tenant/v1/commission-rules               { vendor_id?, category_id?, type, value, priority }
GET  /api/vendor/v1/commissions                    vendorPermission:commission.show — own vendor, current tenant only
GET  /api/tenant/v1/commissions/preview            ?vendor_id=&category_id=&amount=&currency_id=&as_of=
```

## Rules

- A rule is evaluated at the first recorded confirmation time. Capture retries reuse any stored resolved terms, including flat and minimum amounts. If an imported order lacks a confirmation record, use the first capture attempt time. If no prior attempt exists, use the current capture time.
- Candidates match the order currency or have no currency restriction. The precedence is priority, scope specificity, then an exact currency match. Fees stay in the order currency. The rule start is inclusive and the end is exclusive in UTC.
- Effective windows apply to commission rules. When no rule matches, the preview uses the current vendor contract or platform fallback. An existing order snapshot contains the original rate and fee.
- A percentage rule can add a flat component to its rounded fee. The flat component and minimum apply once per order line. The minimum raises a positive-base fee before it is capped at the commission base. Zero or negative bases produce zero fees. Legacy unscoped fixed rules retain their cap configuration.
- New captures retain the exact fee terms and resolution timestamp as `rate_snapshot`. Refunds prorate the original fee amount, including the original flat fee or minimum. A full refund reverses any remaining original fee.
- Default commission comes from `tenant_vendors.commission_percentage`.
- Category or product-level rules can override default commission by priority.
- Commission is calculated from immutable order item snapshots.
- Refunds and returns create reversal adjustments, not silent edits.
- Vendor admins can view but not alter commission calculations.
- Rule precedence is deterministic: highest `priority` wins; ties fall back to the most specific match (product > category > vendor > tenant default).

### Scheduled and bulk rates

Tenant operators with `commission.manage` can submit one rule to
`POST /api/tenant/v1/commission-rules` or 1–100 rules to
`POST /api/tenant/v1/commission-rules/bulk` as `{rules: [...]}`. Bulk writes
commit as one transaction. Invalid rows leave both newly submitted rules and
their predecessors unchanged. A row validation error identifies its
zero-based list position.

Active rule windows include their start and exclude their end. Timestamps use
ISO 8601 with `Z` or an explicit offset and are stored and returned as UTC.
The creation time applies when the start is blank. The rule continues
indefinitely when the end is blank. Windows at the same scope, currency and
priority may touch. They cannot overlap. Resolution prefers a matching
currency over a wildcard when priority and scope specificity tie.

A tenant can schedule a successor by sending `replaces_rule_id` and a future
`effective_from` for a new active rule with the same scope, currency and
priority. The write ends the predecessor at that exact boundary. After a
dated rule begins, its terms remain readable for its historical window.
Deactivation ends its current window while preserving that history.
Future linked successors allow editing their fee terms before the start.
Deleting or deactivating a future linked successor is disabled because it
would also change the predecessor's scheduled end. Rule responses expose
`window_status`, `replaces_rule_id` and `has_successor` so dashboards can show
the resulting timeline and available actions.

Use `currency_id` for new fixed fees and for percentage rules with a flat
component or minimum. For a percentage rule, `value` is the percentage and
`fixed_amount` is the optional flat amount in that currency. `minimum_amount`
is the optional floor. The fee uses the order currency without conversion.
Stored currencyless fixed rules retain their original behavior. The migration
can roll back while no rules depend on the new columns.

## Dependencies

`Vendor`, `Order`, `Refund`, `SettlementPayout`, `Tenant`.

## TODOs

- [ ] Add commission preview for tenant admins before vendor approval.
- [ ] Add commission recalculation guardrails for order corrections.
- [x] Make commission statements downloadable for platform, tenant and vendor operators.

### Downloadable commission statements

The Commission CSV uses one tenant, vendor, currency and half-open UTC window.
It includes recognized original fees and proven refund or return fee reversals,
plus manual adjustments at their recorded time. The sign is from the vendor's
perspective, so fees are debits, fee reversals are credits and manual effects
retain their recorded sign. Opening, running and closing balances are cumulative
commission and adjustment effects in posting order. Vendor proceeds and cash transfers appear in
the [Settlement CSV](settlement-payout.md#private-finance-statement-downloads).
When the selected ledger has an unresolved refund effect, the export reports
`ledger_incomplete` instead of publishing a balance. The linked statement and
line identifiers appear once the fee or adjustment has been posted.

---

## Commission — Business Feature Brief

### Problem & outcome

The marketplace's revenue model: a per-tenant-vendor cut of every vendor sale, computed deterministically and auditable to the cent. Outcome: rate resolution (vendor-tenant pivot override → tenant default → platform default), commission records per order line at placement/capture, and clawback on refunds.

| Actor | Guard | Capabilities | Data scope |
|---|---|---|---|
| Platform Admin | `auth:admin-api` | Platform defaults, cross-tenant reports | All tenants |
| Tenant Admin | `auth:tenant-api` | Tenant default + per-vendor rates, category overrides | Own tenant |
| Vendor Admin | `auth:vendor-api` | Read own effective rates + earned/withheld amounts | Own vendor + current tenant |

**MVP stories:** commission row per vendor order line computed on payment capture from resolved gross — acceptance: `bcmath` math, immutable once settled, rate snapshot stored on the row (later rate changes never rewrite history); refund emits a clawback entry, never edits the original.

**Marketplace scenarios:** rates differ per tenant for the same vendor; category-specific rates (Phase 2) resolve most-specific-wins with a recorded resolution trace.

**KPIs / risks / open decisions:** take rate, commission by vendor/category, clawback ratio. Risks: rounding drift across lines (allocate remainder deterministically); discount allocation ambiguity (consumes Coupon's frozen allocation). Open: commission on shipping fees? tax-inclusive or exclusive gross as base?

## Tenancy Ownership (Feature 077)

Rules, order-item commissions, and adjustments are immutable `T-FIN`.

### Persisted settlement finality and legacy refund ownership

Model saves and deletes lock and re-read the original tenant-scoped persisted commission. Once its stored status is SETTLED or its settlement timestamp is non-null, all model changes (including reopening status, clearing/replacing the settlement time, funding clocks and owner/money changes) and deletion are rejected. A stale pre-settlement model cannot overwrite that history; wrong-tenant mutation returns 404. Existing owned SQL settlement/promotion transitions remain explicit financial paths; legacy nonsettled model behavior is unchanged.

A recognized vendor original with an actual succeeded refund whose original order-item vendor is missing or differs from the selected immutable commission vendor cannot be safely credited at full gross, even when the commission fee is zero and no fee reversal exists. Settlement source reads fail closed for that matched original and require review, without inferring ownership from today's product. Checks use bounded batches of the selected vendor's own commission references, so unrelated missing/mismatched-owner refunds do not block another vendor. Proven original ownership continues to produce the actual gross refund debit at zero fee.

Manual adjustment references are optional, but every supplied order/item reference must resolve through the Order-owned scoped proof port to the selected tenant, vendor, currency and matching parent, including item-only input. A linked commission must also match those scopes; foreign/missing references return 404. An explicitly unreferenced manual vendor credit/debit remains valid. Reference validation and the adjustment insert share the same transaction.

Manual writes require a caller-generated `idempotency_key` of up to 64 characters. The Admin endpoint also accepts the existing `metadata.idempotency_key` shape. Posting and close serialize on the same tenant row. A tenant-scoped unique request hash protects new writes, and an unchanged request by the same actor returns the original entry with HTTP 200. Reusing the key with different command details returns HTTP 409. Existing Admin keys in adjustment metadata remain replayable without modifying historical rows.

Statement corrections inherit the source settlement's seller and currency and store `source_settlement_id` on the new adjustment. They post to a later statement and preserve the original closed statement.
