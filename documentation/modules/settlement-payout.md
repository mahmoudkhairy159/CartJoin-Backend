# Settlement Payout Module

> **Status:** Implemented (manual MVP) by [Feature 058](../../specs/058-settlement-payout/spec.md) — settings, transactional generation, persisted approval, manual payout lifecycle, dual-scoped vendor reads, queued jobs/exports, and tests. Provider adapters/webhooks, partial payouts, reserves, FX, and reconciliation imports remain out of scope.

**Namespace:** `Modules\SettlementPayout`

**Guards:** `admin-api`, `tenant-api`, `vendor-api`

**Priority:** P1 — marketplace finance

**Business baseline:** [Settlement Payout business requirements and delivery plan](../Feature%20Business%20Requirements/settlement-payout-business-requirements-and-plan.md)

## Responsibility

Create immutable, currency-specific settlement statements for one tenant-vendor relationship, approve payable statements, and record manual vendor payouts against verified per-relationship payout accounts. The module owns settlement periods, signed statement lines, settlement/payout lifecycle, manual transfer evidence, and finance-facing reconciliation exceptions.

It does not own payment capture, refund execution, commission calculation, payout-account credential management, or automatic provider transfers. Payment/Refund feed Commission; SettlementPayout consumes Commission's public contract. Vendor owns payout accounts.

## Current Implementation

Present (manual MVP):

- **Schema:** `tenant_vendor_settlement_settings` (new) plus the finalized definitions in the original `settlements`, `settlement_lines`, `payouts`, and `payout_events` create migrations (currency, lifecycle/audit/snapshot/hash columns, deterministic `source_event_key`, destination snapshots, idempotency, period/payout uniqueness). Existing money stays `decimal(12,2)`; all migrations are reversible.
- **Domain:** six backed enums; five models (+ `TenantVendorSettlementSetting`) with factories; DTOs and stable-code exceptions; `SettlementMath`, `SourceEventKeyBuilder` support.
- **Repositories:** scoped Prettus repositories centralising tenant/vendor scope, locking, period-overlap, source-key/payout/reference lookups.
- **Services:** `SettlementSettingService` (US1 upsert/due-period), `SettlementGenerationService` (US2 idempotent close via `CommissionServiceInterface`), `SettlementPayoutService` (US3–US6 review/approval/lifecycle/admin ops). Cross-module access is contract-only — Commission's public contract was extended with `settlementSources()` for line-level enumeration.
- **HTTP:** Tenant (settings/settlements/payouts), Admin (cross-tenant reads + hold/release), Vendor (read-only, dual-scoped) controllers, form requests, resources, routes. ACL catalogs merged into `acl`/`tenant-acl`/`vendor-acl`. The out-of-scope User surface was removed.
- **Jobs:** `DiscoverDueSettlementPeriodsJob` (`maintenance`), `GenerateSettlementJob` (`default`), `ExportSettlementStatementJob` (`exports`) — all scalar-scoped and retry-safe.
- **Tests:** period resolver (cadence/DST/closing-day), generation (reproducibility/idempotency/no-activity/hash/immutability), approval (eligibility/masking/idempotency), payout lifecycle (transitions/duplicate-reference/terminal-regression), vendor isolation (404 cross-scope).

Still out of scope (deferred): automatic payout-provider adapters/webhooks, partial payouts, rolling reserves, vendor receivables, FX conversion, automated reconciliation imports, dedicated finance dashboard UI, Customer/User APIs.

## Actors and Isolation

| Actor | Capabilities | Scope |
|---|---|---|
| Platform Finance Admin | Cross-tenant reads, exception review, payout hold/release | Permission-gated |
| Tenant Finance Admin | Settings, generation, review, approval, dispute, adjustment, manual payout | Resolved tenant |
| Vendor Admin | Read/export own statements and payouts | Auth vendor + resolved tenant + approved relationship |
| System | Scheduled generation, exports, notifications | Explicit tenant/vendor IDs |

`tenant_id` is never accepted from request data. Repository lookups apply tenant scope before returning a record. Vendor reads additionally apply vendor scope and approved membership. Wrong-scope access returns 404. There is no Customer/User surface.

## Business Rules

1. A settlement is unique by tenant, vendor, currency, and half-open period `[start, end)`.
2. One currency is allowed per settlement; no currency conversion occurs in MVP.
3. Vendor credits are positive lines; commission/refund/return/fee deductions are negative.
4. `net_amount` equals the bcmath sum of immutable lines.
5. Each source financial effect has a deterministic tenant-unique `source_event_key` and can be included once.
6. Closed and later settlements cannot be edited. Corrections enter a future settlement.
7. A negative or below-minimum balance carries forward and creates no payout.
8. Approval is a persisted `closed → approved` transition with actor, timestamp, note, and calculation hash.
9. Approval requires a verified payout account matching both tenant and vendor.
10. A settlement has at most one payout in MVP. Partial payouts are not supported.
11. A payout snapshots masked destination details so later account changes cannot redirect it.
12. Manual payout completion requires a unique external reference and transfer timestamp. Proof is optional until attachment support is available.
13. Paid and cancelled payouts are terminal; duplicate payout events are no-ops.

## Lifecycle

```text
Settlement: generating → closed → approved → payout_pending → paid
                            ↘ disputed → closed
            generating → failed

Payout: pending → processing → paid
                          ↘ failed → pending (retry)
        pending → held → pending
        pending|processing → cancelled
```

Approval and payout creation occur atomically. Recording a paid payout and marking its settlement paid also occur atomically.

## Data Model Direction

Feature 058 finalizes the four existing create-table migrations in place and adds `tenant_vendor_settlement_settings`. All enums are integer-backed/unsigned-tinyint columns. Stored flags are unsigned tiny integers (`0|1`), not database booleans.

| Table | Purpose | Required identity/idempotency |
|---|---|---|
| `tenant_vendor_settlement_settings` | Cadence, timezone, closing rule, payout delay, minimum, currency | unique `(tenant_id, vendor_id)` |
| `settlements` | Period statement and approval snapshot | unique `(tenant_id, vendor_id, currency_id, period_start, period_end)` |
| `settlement_lines` | Signed, traceable ledger | unique `(tenant_id, source_event_key)` |
| `payouts` | Manual transfer and destination snapshot | unique tenant settlement; unique idempotency key/reference scopes |
| `payout_events` | Append-only transition evidence | global unique idempotency key |

Money follows the project's fixed-decimal/bcmath policy. Migrations are reversible and compatible with MySQL and SQLite tests.

## Integrations

- **Commission (hard):** `CommissionServiceInterface::settlementTotals()` and `markSettled()`; manual corrections are Commission adjustments. SettlementPayout never imports Commission Eloquent models into controllers.
- **Vendor (hard):** `VendorPayoutAccountServiceInterface`; account must match tenant/vendor and be verified.
- **Currency (hard):** currency identity/precision.
- **Notification, AuditLog, Reports (optional):** integrate when bound; core finance transitions do not fail if an optional module is unavailable.

Automatic provider transfers/webhooks, reserves, partial payouts, FX, vendor receivables, and imported reconciliation cases are deferred.

## Planned API

### Tenant

- settlement settings: show/upsert;
- settlements: list, show, generate, approve, dispute, resolve dispute, create future adjustment;
- payouts: list, show, process, record paid, retry;
- queued statement export.

### Vendor

Read-only settlement and payout list/detail plus queued export, dual-scoped to the selected workspace.

### Admin

Cross-tenant read/reconciliation filters and explicit payout hold/release actions.

Routes use project prefixes/names, `ApiResponseTrait`, ACL middleware, Form Requests with the custom 422 envelope, API Resources, and eloquentfilter.

## Operations and Testing

Due-period discovery, settlement generation, exports, and notifications are queued. Jobs carry scalar tenant/vendor IDs and are safe to retry. Feature 058 must register its test directory in `phpunit.xml` and cover authentication, permissions, wrong-scope 404s, validation, generation/approval/payout state machines, immutable lines, verified-account enforcement, concurrency, carry-forward, and idempotency.

## Dependencies

Hard: `Commission`, `Vendor`, `Currency`, `Tenant`, `VendorAdmin`.

Upstream data flow: `Order → Payment/Refund → Commission → SettlementPayout`.

Optional consumers/integrations: `Notification`, `AuditLog`, `media`, `Reports`, `Dashboard`.

## Delivery Reference

The authoritative requirements, scope decisions, phases, and definition of done are in [settlement-payout-business-requirements-and-plan.md](../Feature%20Business%20Requirements/settlement-payout-business-requirements-and-plan.md). The executable spec-kit artifacts are under [specs/058-settlement-payout](../../specs/058-settlement-payout/).

## Tenancy Ownership (Feature 077)

Settlements, lines, payouts, events, and tenant-vendor settlement settings are immutable `T-FIN`.


### Platform admin statement detail and lines

Both endpoints require `auth:admin-api` and `permission:settlements.show-all`.
They are central, cross-tenant, read-only endpoints; `{settlement}` is numeric.
Unknown parents return the standard 404 response (including the lines endpoint).
Missing authentication returns 401; missing permission returns 403.

| Method | Path | Route name | Query |
|---|---|---|---|
| GET | `/api/admin/v1/settlements/{settlement}` | `admin-api.settlements.show` | None |
| GET | `/api/admin/v1/settlements/{settlement}/lines` | `admin-api.settlements.lines.index` | `lineType`, `search`, `per_page`, `page` |

Show returns `{data: Settlement, success: true, statusCode: 200, message: string}`.
Settlement fields: `id`, `tenant_id`, `vendor_id`, `vendor_name`, `currency_id`,
`currency_code`, `settlement_number`, `period_start`, `period_end`, `gross_amount`,
`commission_amount`, `net_amount`, `carry_forward_amount`, `status`, `status_label`,
`lines_count`, `lines_summary`, `calculation_hash`, `closed_at`, `approved_at`,
`disputed_at`, `paid_at`, `approval_note`, `dispute_reason`, `failure_reason`,
`created_at`, `updated_at`.

`lines_summary` is an array of `{line_type: integer, line_type_label: string, amount: string}`,
with all eight enum values in order: 1 sale, 2 commission, 3 refund, 4 return,
5 chargeback, 6 fee, 7 manual adjustment, 8 carry forward. Missing types total
`"0.00"`. These are signed line sums, computed using bcmath, independent of pagination.
All money fields are decimal strings. Show does not embed the line rows.

Lines return `{data: {data: Line[], pagination: {total, per_page, current_page,
last_page, from, to}}, success: true, statusCode: 200, message: string}`.
Line fields: `id`, `settlement_id`, `currency_id`, `currency: {id, code, symbol}`
(or null if missing), `source_type`, `source_id`, `source_label`, `amount`,
`line_type`, `line_type_label`, `description`, `effective_at`, `created_at`.
Currency is eager-loaded; `source_label` uses the morph type's short readable name
and source ID (e.g. `Order #123`), or null without a source type. Raw `source_type`
is preserved. Timestamps use the standard model date serialization.

Rows sort by `effective_at ASC, id ASC`. `per_page` defaults to 15 and is clamped
to 1?100; `page` uses Laravel pagination. `lineType` filters the integer enum;
`search` retains SettlementLineFilter semantics: description, settlement number,
or tenant name/code. Other line filters are not accepted by this endpoint.
An empty statement returns `data: []`, total 0, and null `from`/`to`.
