# SettlementPayout Module — Implementation

> **Status:** Revised draft
>
> **Spec Type:** IMPLEMENT
>
> **Feature ID:** 058
>
> **Module:** `Modules/SettlementPayout/`
>
> **Last revised:** 2026-08-05

## Revision History

| Date | Change |
|---|---|
| 2026-07-10 | Initial scaffold-completion specification |
| 2026-08-05 | Rewritten from the reviewed business baseline; replaces the no-migration/config-default/manual-approval assumptions with auditable approval, per-relationship settings, deterministic ledger idempotency, destination snapshots, and a bounded manual-transfer MVP |

## Overview

SettlementPayout closes the marketplace finance loop. It turns eligible Commission activity into an immutable, currency-specific statement for one tenant-vendor relationship, records explicit finance approval, and records a manual bank transfer to a verified payout account. Vendor and tenant workspaces remain strictly isolated and every historical amount remains reproducible.

## Current State and Gaps

The module contains four models, migrations, and filters, plus empty route/controller/request directories and a User-facing view stub that is outside the business scope. It has no service/repository/contracts stack, ACL catalogs, real API, jobs, resources, exports, or tests.

The existing schema cannot safely implement the required lifecycle: no currency or period uniqueness on settlements; no approval audit; no deterministic source-event identity; no destination snapshot or payout-account link; no duplicate payout constraint; and no per-tenant/vendor schedule source. The earlier plan's conclusion that no migration was needed is therefore invalid.

Commission and Vendor are now real hard dependencies. `CommissionServiceInterface` exposes `settlementTotals()` and `markSettled()`. `VendorPayoutAccountServiceInterface` exposes tenant/vendor-scoped reads, but selecting a verified account must be implemented through its public scoped list contract or a small producer-owned method—SettlementPayout must not query Vendor models directly.

## Outcomes

- A due accounting period closes once and produces one immutable line per eligible financial effect.
- A finance admin can explain, dispute, approve, and pay the exact statement amount.
- A vendor sees only its own statements and payouts in its active approved tenant workspace.
- Negative/below-minimum balances carry forward once; late corrections never rewrite history.
- Manual payout completion is idempotent, audited, and bound to a destination snapshot.

## Actors and User Stories

### US1 — Configure settlement terms

As a Tenant Finance Admin, I can configure a vendor's cadence, timezone, currency, delay, and minimum payout for my tenant so each relationship settles independently.

### US2 — Generate a reproducible statement

As a Tenant Finance Admin or scheduler, I can close a due period so every eligible source is included exactly once and totals reproduce from the statement lines.

### US3 — Review, dispute, and approve

As a Tenant Finance Admin, I can dispute or approve a closed statement with an audit trail, and approval fails if payment eligibility is not satisfied.

### US4 — Record a manual payout

As a Tenant Finance Admin, I can record processing, failure/retry, and successful bank transfer using unique evidence without duplicate payment.

### US5 — View statements safely

As a Vendor Admin, I can read/export my vendor's statements and payouts for the selected tenant and no others.

### US6 — Investigate exceptions

As a Platform Finance Admin, I can filter held, failed, stale, or evidence-missing payouts across tenants and place/release explicit holds.

## Functional Requirements

### Settings and period identity

**REQ-058-001:** The module shall persist one `tenant_vendor_settlement_settings` record per `(tenant_id, vendor_id)` with cadence (`weekly|biweekly|monthly|manual`), IANA timezone, optional closing day, payout delay days, minimum payout amount, currency ID, and enabled state. Tenant/vendor identity is derived from resolved context and route ownership, never request `tenant_id`.

**REQ-058-002:** Period resolution shall use the configured timezone and produce half-open UTC boundaries `[period_start, period_end)`. A settlement is unique by tenant, vendor, currency, start, and end. Overlapping periods for the same tuple are rejected.

### Generation and ledger

**REQ-058-003:** Generation shall consume Commission's public settlement contract for the exact tenant/vendor/currency/window and create one signed `SettlementLine` per eligible commission or adjustment source. Each line shall have a deterministic `source_event_key` unique within the tenant.

**REQ-058-004:** Generation shall be transactional and concurrency-safe: create a `generating` statement, write lines and derived totals, snapshot settings, compute a calculation hash, mark Commission sources settled, and transition to `closed` only if all steps succeed. Failure shall not leave a closed partial statement.

**REQ-058-005:** Line signs shall use positive vendor credits and negative deductions. `net_amount` shall equal the bcmath sum of all lines using fixed-decimal strings; APIs shall not accept calculated totals.

**REQ-058-006:** A scheduled due period with no activity may create a zero-value closed audit statement. An ad-hoc empty generation request shall return a no-activity result without creating a statement.

**REQ-058-007:** Lines on `closed`, `approved`, `payout_pending`, or `paid` settlements shall be immutable. Post-close corrections shall be append-only Commission adjustments included once in a future settlement.

**REQ-058-008:** A negative or below-minimum balance shall create no payout. Its signed amount shall carry forward exactly once into the next eligible settlement for the same tenant/vendor/currency.

### Review and approval

**REQ-058-009:** Only a `closed` statement can transition to `disputed` or `approved`. Dispute/resolution require a reason and actor/timestamp; resolution returns to `closed`.

**REQ-058-010:** Approval shall require an approved active tenant-vendor link, positive amount meeting the minimum, matching supported currency, no dispute/hold, unchanged calculation hash, and a verified payout account belonging to the same tenant/vendor. It shall persist approver morph, `approved_at`, and optional note.

**REQ-058-011:** Approval and payout creation shall be one idempotent transaction. Repeating the same request returns the existing payout; concurrent requests create no more than one payout for the settlement.

### Manual payout

**REQ-058-012:** A payout shall equal the approved settlement amount/currency, reference the selected verified payout account, and store only a masked non-secret destination snapshot. Later account changes shall not redirect the payout.

**REQ-058-013:** Tenant Finance may transition `pending → processing`, `processing → paid|failed`, and `failed → pending` by explicit retry. `pending → held → pending` and cancellation are permission-gated. Paid/cancelled payouts are terminal.

**REQ-058-014:** Recording payment shall require a provider/channel, external reference, and transfer timestamp; proof reference and note are optional. The reference shall be unique in its tenant/provider scope. The payout and settlement shall become paid atomically.

**REQ-058-015:** Every payout transition shall append an idempotency-keyed `PayoutEvent`. Duplicate keys shall return the prior result without repeating a transition. Events shall contain sanitized metadata only.

### Surfaces and operations

**REQ-058-016:** Tenant routes shall provide settings, settlement list/detail/generate/approve/dispute/resolve/adjust, payout list/detail/process/record-paid/retry, and queued export. Every route requires `auth:tenant-api` plus one `tenantPermission` key.

**REQ-058-017:** Vendor routes shall be read-only list/detail/export routes. Every query shall enforce authenticated vendor, resolved tenant, and approved `tenant_vendors` membership. Wrong-scope IDs return 404.

**REQ-058-018:** Admin routes shall provide permission-gated cross-tenant reads, reconciliation-exception filters, and payout hold/release. Admin access shall be explicit and auditable.

**REQ-058-019:** Controllers shall depend only on service interfaces and use `ApiResponseTrait`; requests shall use the required custom 422 response; responses shall use resources, decimal strings, and masked destinations; lists shall use eloquentfilter and pagination.

**REQ-058-020:** Due-period discovery, generation, exports, and notifications shall use named queues and scalar tenant/vendor identifiers. Jobs shall be retry-safe and dispatch notifications/exports after commit.

**REQ-058-021:** AuditLog, Notification, and Reports integrations shall be optional and degrade safely. Core settlement/payout writes must remain available when optional interfaces are unbound.

## Acceptance Scenarios

1. **Concurrent generation:** Given two workers close the same tuple/window, when both execute, then one statement exists, each source key exists once, and Commission is marked settled once.
2. **Reproduction:** Given a closed statement, when its lines are summed with bcmath, then the result equals `net_amount` and the stored hash validates.
3. **Late refund:** Given a settled commission later receives a clawback, when the next period closes, then one negative adjustment line appears there and the old statement is unchanged.
4. **Approval eligibility:** Given no verified same-scope payout account, when approval is attempted, then 422 is returned and no payout/approval write occurs.
5. **Approval concurrency:** Given an eligible closed statement, when two approvals race, then one approved state and one payout exist.
6. **Destination stability:** Given an approved payout, when the live account changes, then its masked snapshot and destination selection remain unchanged.
7. **Manual idempotency:** Given a transfer reference already used in its scope, when completion is retried, then the original paid result is returned and no second transition occurs.
8. **Carry-forward:** Given a negative or below-minimum settlement, when the next period closes, then the carry line appears exactly once and no original-period payout exists.
9. **Vendor isolation:** Given the same vendor operates in two tenants, when its admin selects tenant A, then tenant B records return 404 and balances are never combined.
10. **Authorization:** Each route produces 401 unauthenticated, 403 missing permission, 404 wrong scope, 422 invalid state/input, and the documented success response.

## Success Criteria

- Zero duplicate settlement periods, source lines, payouts, or completed transfer references under retry/concurrency tests.
- Every closed statement reproduces exactly from its lines.
- Every paid payout has approval metadata, a destination snapshot, a transfer reference, and an event trail.
- Historical statement totals are unchanged by all late-adjustment tests.
- All Vendor feature tests prove dual scope and approved membership.
- No request or response exposes unmasked payout credentials.

## Tenant Isolation and Architecture Constraints

- Manual tenant scoping is centralized in repositories until a global scope exists.
- Vendor operations use vendor + tenant + approved relationship; IDs are never trusted from bodies.
- Cross-module integration uses public contracts; controllers never touch sibling models/repositories.
- Services own financial transactions/state machines; repositories own scoped persistence.
- All PHP files use strict types; money uses fixed decimals and bcmath; no floats.
- The project is pre-production, so the final schema is consolidated into the original create migrations; migrations remain reversible/module-scoped and test on MySQL semantics plus SQLite. Enum columns and stored binary flags use unsigned tiny integers.

## Key Entities

| Entity | Purpose |
|---|---|
| `TenantVendorSettlementSetting` | Relationship schedule and payout threshold |
| `Settlement` | Period statement, lifecycle, settings/approval snapshot |
| `SettlementLine` | Immutable signed source/carry/manual effect |
| `Payout` | One manual transfer for one approved statement |
| `PayoutEvent` | Idempotent append-only transition evidence |

## Dependencies

**Hard:** Commission, Vendor, Currency, Tenant, VendorAdmin.

**Data flow:** Order/Payment/Refund → Commission → SettlementPayout.

**Optional:** Notification, AuditLog, Reports/Dashboard.

## Out of Scope

- Automatic payout-provider adapters and webhooks.
- Partial payouts, rolling reserves, vendor receivables, FX conversion.
- Automated bank-statement/provider-report imports and reconciliation-case workflow.
- Dedicated finance dashboard UI.
- Customer/User APIs.
- Retrofitting optional modules or implementing upstream module requirements.

## Edge Cases

- DST boundaries use the configured timezone but persist UTC boundaries.
- A disabled or unapproved tenant-vendor relationship cannot generate or approve.
- A payout account unverified after approval does not rewrite the snapshot; if payment has not started, processing is blocked and finance must select/reapprove according to the transition service.
- A stale `processing` payout is surfaced for reconciliation; it is not automatically failed.
- Cross-currency corrections remain pending until a same-currency settlement exists; implicit conversion is forbidden.
- A manual adjustment cannot target a closed statement directly; it creates a Commission adjustment for future inclusion.

## Clarifications

### Session 2026-08-05

- Approval is a persisted lifecycle state because finance approval and fund transfer are separate auditable actions. The schema shall be amended rather than treating “payout exists” as approval evidence.
- The MVP records manual bank transfers. Provider execution/webhooks are deferred but the payout/event data model retains stable idempotency and destination snapshots.
- Settlement cadence is persisted per tenant-vendor relationship; a module-global period default is insufficient for a multitenant marketplace.
- Negative and below-minimum balances carry forward; partial payouts, reserves, and vendor invoicing are deferred.
- Proof attachment is optional in MVP because attachment support is not a hard dependency; external reference and transfer timestamp are mandatory.
- Commission and Vendor are real hard dependencies as of this revision; lazy container resolution is no longer appropriate.

## References

- [Business requirements baseline](../../settlement-payout-business-requirements-and-plan.md)
- [Module documentation](../../documentation/modules/settlement-payout.md)
- `.specify/memory/constitution.md`
- `specs/057-commission/`
- `Modules/Vendor/App/Contracts/VendorPayoutAccountServiceInterface.php`
- `documentation/business-requirements/finance-admin.md`

## Admin statement drill-down amendment (2026-11-05)

User-authorized extension of REQ-058-018: expose GET /api/admin/v1/settlements/{settlement} and GET /api/admin/v1/settlements/{settlement}/lines, numeric IDs, admin-api and settlements.show-all. Show includes existing totals, vendor name, currency code, lines_count and lines_summary (one entry per enum type, including zero totals). Lines use the existing filter's lineType/search, ascending effective_at/id, pagination default 15 capped at 100, decimal strings, and readable morph source labels. Unknown parents return 404 even when they have no lines. No schema or tenant/vendor behavior changes.

Clarification: the user's detailed contract is unambiguous; no additional clarification required. Summary entries contain line_type, line_type_label and amount; all eight types appear in enum order. Search retains the existing filter semantics (description, settlement number, tenant name/code).

Quality gate: scope, actors, success/error contracts, pagination, money precision and acceptance tests are specified. Implementation is explicitly requested for SettlementPayout; no automatic rollout or issue publication is required by this bounded request.
