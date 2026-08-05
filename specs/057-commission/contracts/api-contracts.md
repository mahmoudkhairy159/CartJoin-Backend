# API Contract: Commission Module — Implementation

> Re-planned 2026-08-05. All surfaces are new; `routes/{admin,tenant,vendor}-api.php`
> are currently empty files. Envelope is the project-wide
> `{data, success, statusCode, message}` from `ApiResponseTrait`.
> Every list endpoint is paginated (`per_page`, default 15) and
> deterministically sorted (default `created_at DESC, id DESC`).

## Permission keys

| Config file | Keys |
|---|---|
| `config/tenant_acl.php` | `commission-rules.show`, `commission-rules.create`, `commission-rules.update`, `commission-rules.destroy`, `commissions.show`, `commissions.export`, `commission-adjustments.show`, `commission-adjustments.create` |
| `config/vendor_acl.php` | `commissions.show`, `commissions.export` |
| `config/acl.php` (platform) | `commissions.show`, `commission-rules.show`, `commission-adjustments.show`, `commission-adjustments.create` |

One permission per middleware entry, also re-declared in each controller
constructor so the check holds however the route is reached (the pattern
Refund's controllers already use).

## Tenant surface — `api/tenant/v1`, guard `auth:tenant-api`

Tenant id comes from the authenticated context. `tenant_id` is never accepted
in a body or query. Cross-tenant ids return **404**.

| Method | Route | Permission | Notes |
|---|---|---|---|
| GET | `/commission-rules` | `tenantPermission:commission-rules.show` | Filters: `vendor_id`, `product_id`, `category_id`, `scope`, `type`, `status`, `priority`. Paginated, deterministic sort |
| POST | `/commission-rules` | `tenantPermission:commission-rules.create` | Body below |
| GET | `/commission-rules/{rule}` | `tenantPermission:commission-rules.show` | 404 if cross-tenant |
| PUT | `/commission-rules/{rule}` | `tenantPermission:commission-rules.update` | Same scope/ambiguity validation as create |
| PATCH | `/commission-rules/{rule}/activate` | `tenantPermission:commission-rules.update` | `status → active`, re-runs the ambiguity guard |
| PATCH | `/commission-rules/{rule}/deactivate` | `tenantPermission:commission-rules.update` | `status → inactive` |
| DELETE | `/commission-rules/{rule}` | `tenantPermission:commission-rules.destroy` | **409** (`CommissionRuleInUseException`) when referenced by any `order_item_commissions.commission_rule_id`; deactivation is the supported path |
| GET | `/commissions/preview` | `tenantPermission:commission-rules.show` | Non-binding preview, see below |
| GET | `/commissions` | `tenantPermission:commissions.show` | Filters: `vendor_id`, `order_id`, `status`, `currency_id`, `date_from`, `date_to`, `resolution_source` |
| GET | `/commissions/{commission}` | `tenantPermission:commissions.show` | Full snapshot incl. `resolution_trace` and `base_components` |
| POST | `/commissions/export` | `tenantPermission:commissions.export` | Queues an export job (`exports` queue); returns 202 |
| GET | `/commission-adjustments` | `tenantPermission:commission-adjustments.show` | Filters: `vendor_id`, `type`, `order_id`, `refund_id`, `currency_id`, date range |
| POST | `/commission-adjustments` | `tenantPermission:commission-adjustments.create` | Manual adjustment, see below |

### `POST /commission-rules`

```json
{
  "vendor_id": null,
  "product_id": null,
  "category_id": null,
  "type": "percentage",
  "value": "12.50",
  "priority": 100,
  "status": "active"
}
```

Validation (`StoreCommissionRuleRequest`, with the mandatory
`failedValidation()` override):

- exactly one of `vendor_id` / `product_id` / `category_id` may be non-null (all null = tenant-wide rule);
- each supplied id must exist **within the authenticated tenant** (tenant-scoped rule, never bare `exists`) — a foreign-tenant id fails 422 without revealing existence;
- `type` ∈ `percentage`, `fixed`;
- `value` numeric, `>= 0`; additionally `<= 100` when `type = percentage`;
- `priority` integer `>= 0`;
- `status` ∈ `active`, `inactive`;
- no active duplicate at the same scope + priority (REQ-057-002) — **422** with the conflicting rule id.

`tenant_id` is injected from context, never read from the body.

### `GET /commissions/preview`

Query: `vendor_id` (required), `product_id?`, `category_id?`, `amount`
(required, the line gross), `currency_id` (required), `tax_amount?`,
`quantity?`, `shipping_amount?`, `discount_amount?`.

```json
{
  "data": {
    "binding": false,
    "notice": "Preview only. Actual commission is calculated from the frozen order-item snapshot at payment capture.",
    "resolution": {
      "source": "category_rule",
      "rule_id": 42,
      "priority": 100,
      "specificity": 3,
      "type": "percentage",
      "value": "12.50",
      "trace": [
        {"tier": "product_rule", "matched": false, "reason": "no active product rule"},
        {"tier": "category_rule", "matched": true, "rule_id": 42, "priority": 100, "winner": true}
      ]
    },
    "base": {
      "line_gross": "115.00",
      "line_tax": "15.00",
      "line_net": "100.00",
      "shipping_share": "0.00",
      "tax_treatment": "exclusive",
      "include_shipping": false,
      "commission_base": "100.00"
    },
    "commission_amount": "12.50",
    "currency_id": 1
  }
}
```

Served by the **same** resolver/builder/calculator as capture (REQ-057-008).

### `POST /commission-adjustments`

```json
{
  "vendor_id": 7,
  "currency_id": 1,
  "amount": "-5.00",
  "type": "goodwill",
  "reason": "Post-settlement goodwill for late delivery",
  "order_id": null,
  "order_item_id": null,
  "metadata": null
}
```

- `type` ∈ `correction`, `goodwill`, `manual` (`refund`/`return` are system-only and rejected here);
- `reason` **required**;
- `amount` numeric, non-zero (positive or negative);
- `vendor_id` must have an `approved` `tenant_vendors` row for the acting tenant;
- `currency_id` must exist; when `order_item_commission_id` is supplied it must match that commission's currency;
- actor morph is taken from the authenticated principal — any `actor_id`/`actor_type` in the body is ignored;
- **201** on success; `CommissionAdjustmentCreated` after commit.

## Vendor surface — `api/vendor/v1`, guard `auth:vendor-api`

`ResolveVendorTenantMiddleware` is mounted one level up on the `api/vendor`
prefix in `RouteServiceProvider::mapVendorApiRoutes()`; it validates
`X-Tenant-ID` against an `approved` `tenant_vendors` row (404, not 403) and
merges the resolved `tenant_id` into the request. Controllers do not re-check
the link. **Read-only — no write routes exist on this surface.**

| Method | Route | Permission | Notes |
|---|---|---|---|
| GET | `/commissions` | `vendorPermission:commissions.show` | Own vendor × resolved tenant only. Filters: `date_from`, `date_to`, `order_id`, `status`, `currency_id`, `settlement_state` |
| GET | `/commissions/{commission}` | `vendorPermission:commissions.show` | 404 for another vendor's or tenant's id |
| GET | `/commissions/rate` | `vendorPermission:commissions.show` | Own currently effective rate + source (no rule management) |
| GET | `/commission-adjustments` | `vendorPermission:commissions.show` | Own adjustment ledger |
| GET | `/commissions/summary` | `vendorPermission:commissions.show` | Net after adjustments for a period/currency |
| POST | `/commissions/export` | `vendorPermission:commissions.export` | Vendor statement, queued, dual-scoped; 202 |

Vendor payload per commission: `gross_amount`, `commission_base_amount`,
`commission_amount`, effective rate (`commission_percentage`) **or** fixed
`commission_value`, `resolution_source`, the adjustments against it, net
commission after adjustments, `status` / settlement state, `currency`.
`resolution_trace` is **not** exposed on the vendor surface (it can name
other vendors' rule configuration); the source label is.

## Admin surface — `api/admin/v1`, guard `auth:admin-api`

Cross-tenant, read-only, except the explicitly permissioned adjustment.

| Method | Route | Permission | Notes |
|---|---|---|---|
| GET | `/commissions` | `permission:commissions.show` | Cross-tenant oversight; `tenant_id` is an optional **filter** here, which is legitimate for a platform actor |
| GET | `/commissions/{commission}` | `permission:commissions.show` | Full snapshot incl. trace |
| GET | `/commission-rules` | `permission:commission-rules.show` | Cross-tenant read-only |
| GET | `/commission-adjustments` | `permission:commission-adjustments.show` | Cross-tenant read-only |
| POST | `/commission-adjustments` | `permission:commission-adjustments.create` | Cross-tenant manual adjustment; same validation as the tenant route plus an explicit `tenant_id`; **audit-logged** |
| GET | `/reports/commission-by-vendor` | `permission:commissions.show` | Query service |
| GET | `/reports/commission-by-category` | `permission:commissions.show` | Query service |
| GET | `/reports/take-rate` | `permission:commissions.show` | Marketplace take rate |
| GET | `/reports/clawback-ratio` | `permission:commissions.show` | Clawback ratio |

**No platform-settings endpoint.** The platform default
(`default_commission_percentage`) is a Settings registry key managed through
Settings' existing admin surface — `prompt.md` explicitly forbids inventing a
parallel configuration system.

## User surface — REMOVED

`routes/user-api.php` is emptied and
`App/Http/Controllers/User/CommissionController.php` (a default Laravel
resource stub returning Blade views) is deleted. No actor table in the module
doc or `prompt.md` describes a customer-facing commission capability.

## Internal contracts (not HTTP)

| Contract | Consumer | Shape |
|---|---|---|
| `commission.refund-clawback` (container key) | `Modules\Refund\App\Services\RefundService::attemptCommissionClawback()` — **already shipped** | `handle(Refund $refund): void`. Called inside Refund's transaction from `markSucceeded()` and `settle()`; must not open an outer transaction, must defer events to after commit |
| `CommissionServiceInterface` | `SettlementPayout` (058), future `Reports`/`Invoice` | See data-model.md; `settlementTotals()` / `markSettled()` are the settlement entry points |
| `OrderConfirmed` listener | `Modules\Order\App\Events\OrderConfirmed` | Queued, `$afterCommit = true`, serializes the order id only |

## Error responses

| Condition | Status | Body |
|---|---|---|
| Validation failure (incl. invalid scope combination, out-of-range percentage, foreign-tenant reference, ambiguous rule, zero amount, missing reason) | 422 | `{errors, message, statusCode: 422}` via the mandatory `failedValidation()` override |
| Cross-tenant / cross-vendor resource | **404** | Never 403 — prevents existence enumeration |
| Missing permission | 403 | Standard middleware response |
| Deleting a referenced rule | 409 | `CommissionRuleInUseException` |
| Mutating a settled commission | 409 | `SettledCommissionMutationException` |
| Reversal exceeding the cap | 422 | `ReversalExceedsCommissionException` |
| No resolvable rate anywhere in the chain | 422 | `CommissionConfigurationMissingException` — never a silent `0.00` |

Domain exceptions surface as real error responses; none is swallowed into a
successful envelope.

## Response shapes

- `CommissionRuleResource` — `id`, `scope` (derived label), `vendor`/`product`/`category` (nullable minimal refs), `type` + `value` (+ `label()`), `priority`, `status`, timestamps.
- `BaseOrderItemCommissionResource` (nested/list) — `id`, `order_id`, `order_item_id`, `vendor_id`, `gross_amount`, `commission_base_amount`, `commission_amount`, `commission_percentage`, `commission_type`, `commission_value`, `resolution_source`, `currency`, `status`, `created_at`.
- `OrderItemCommissionResource` (detail) — the above plus `base_components`, `resolution_trace` (tenant/admin only), `commission_rule_id`, `settled_at`, and the related adjustments with the running net.
- `CommissionAdjustmentResource` — `id`, `type` (+ `label()`), `amount`, `reason`, `currency`, `order_id`/`order_item_id`/`refund_id`/`order_item_commission_id`, `actor` (polymorphic → display name), `metadata`, `created_at`.
- Collections: `CommissionRuleCollection`, `OrderItemCommissionCollection`, `CommissionAdjustmentCollection`.
