# Implementation Plan: SettlementPayout Module — Manual Settlement and Payout MVP

**Branch:** `058-settlement-payout` | **Replanned:** 2026-08-05 | **Spec:** [spec.md](spec.md)

## Summary

Correct the partially scaffolded SettlementPayout module into a tenant-safe, auditable manual-payout workflow. Finalize the four original finance create migrations in place and add one relationship-settings create migration; build the mandatory service/repository/contracts stack; integrate directly with the real Commission and Vendor service contracts; implement transactional settlement generation, persisted approval, disputes, carry-forward, payout destination snapshots, manual transfer state transitions, scoped APIs, queued jobs/exports, and PHPUnit coverage.

Automatic payout providers/webhooks, partial payouts, reserves, FX, and advanced reconciliation are excluded.

## Technical Context

**Language/runtime:** PHP ^8.2, Laravel 12, strict types.

**Architecture:** `Controller → ServiceInterface → Service → Repository → Model`; Prettus repositories; eloquentfilter.

**Storage:** shared MySQL; SQLite in-memory tests; reversible module create migrations finalized in place because the project is pre-production.

**Money:** fixed decimal strings and bcmath; no floats. Existing 12,2 columns remain to avoid a destructive narrowing; new money columns match the existing finance-table precision.

**Auth:** `admin-api`, `tenant-api`, `vendor-api`; custom ACL catalogs.

**Queues:** generation/notifications on `default`, exports on `exports`, scheduled discovery on `maintenance`.

**Hard integrations:** `CommissionServiceInterface`, `VendorPayoutAccountServiceInterface`, Currency identity, tenant/vendor context.

**Optional integrations:** Notification, AuditLog, Reports; guarded resolution and after-commit dispatch.

**Testing:** PHPUnit; register `Modules/SettlementPayout/tests` in `phpunit.xml`; no tests are run by this planning change.

## Constitution Check

- **I Tenant Isolation — PASS:** all tenant/vendor constraints live in repositories; body tenant IDs are ignored/rejected; wrong scope is 404; jobs carry scalar scope.
- **II Module-First — PASS:** all business code remains in SettlementPayout; sibling modules are consumed only through public contracts.
- **III Conventions — PASS:** Form Requests, resources/collections, filters, enums with helper set, ApiResponseTrait, strict types.
- **IV Guards/RBAC — PASS:** every external route has the correct guard and exactly one surface ACL middleware; Vendor routes are read-only and dual-scoped.
- **V Migration Discipline — PASS:** the four original create migrations hold the final schema, one new settings create migration is reversible, and no obsolete amendment migrations remain. Existing money precision is not narrowed.
- **VI API Consistency — PASS:** `/api/{admin,tenant,vendor}/v1` routes and `<surface>-api.*` names; no User surface.
- **VII Observability/Testability — PASS:** append-only payout events, sanitized failure context, queued long work, unit/feature/concurrency/idempotency tests.

The post-design check also passes. No constitutional exception is required.

## Architecture Decisions

1. **Relationship settings are SettlementPayout-owned.** A global config default cannot model independent vendor calendars across tenants.
2. **Approval is persisted.** `closed → approved` carries actor/time/hash and is distinct from payout execution.
3. **Commission is the finance source boundary.** SettlementPayout calls its public query/settle methods and does not query Order/Payment/Refund models.
4. **Database constraints are the primary idempotency control.** Job uniqueness/locks supplement, not replace, period/source/payout/reference uniqueness.
5. **Manual payout is the MVP.** PayoutEvent records internal transitions now; provider webhook fields/attempt tables wait for a later amendment.
6. **Existing decimal(12,2) is preserved.** Narrowing live financial columns to 10,2 is destructive; bcmath and consistent decimal casts meet the no-float invariant.

## Project Structure

```text
Modules/SettlementPayout/
├── App/
│   ├── Contracts/
│   │   ├── SettlementPayoutServiceInterface.php
│   │   ├── SettlementGenerationServiceInterface.php
│   │   └── repositories for settings, settlements, lines, payouts, events
│   ├── DTOs/ (period, generation result, approval, manual transfer)
│   ├── Enums/ (cadence, settlement/line/payout/event status/type)
│   ├── Exceptions/ (invalid transition, duplicate period, ineligible payout)
│   ├── Repositories/ (all scope and locking queries)
│   ├── Services/ (period resolver, generation, lifecycle façade)
│   ├── Jobs/ (discover due periods, generate, export, notify)
│   ├── Http/Controllers/{Admin,Tenant,Vendor}/
│   ├── Http/Requests/{Tenant,Admin}/
│   ├── Http/Resources/{Admin,Tenant,Vendor}/
│   ├── Models/ (+ TenantVendorSettlementSetting)
│   ├── Observers/ or model guards for immutable settlement lines
│   └── Providers/SettlementPayoutServiceProvider.php
├── Database/migrations/ (five final create-table migrations; no amendment migrations)
├── Database/Factories/
├── config/{config,acl,tenant_acl,vendor_acl}.php
├── routes/{admin-api,tenant-api,vendor-api}.php
└── tests/{Feature,Unit}/
```

Remove the out-of-scope User controller and stop registering `user-api.php` for this module. Keep no business logic in root `app/`.

## Implementation Phases

### Phase 1 — Schema and domain foundation

Finalize the four original finance create migrations, add the settings create migration, and implement integer-backed enums, integer `0|1` flags, casts, relationships, DTOs, exceptions, factories, scoped repositories, bindings, and immutable-line enforcement. Completion: migrations are reversible and uniqueness/foreign-key design matches `data-model.md`.

### Phase 2 — Settings and period resolution

Implement resolved-tenant settings upsert/read, cadence validation, timezone-aware half-open periods, due-period discovery, overlap rejection, and schedule snapshots. Completion: weekly/biweekly/monthly/manual and DST unit cases pass.

### Phase 3 — Transactional settlement generation

Integrate Commission totals/source records through its public boundary, create deterministic line keys, calculate/hash totals, coordinate `markSettled()`, close atomically, and implement due/ad-hoc empty-period behavior. Add generation job and concurrency/idempotency tests. Completion: repeat/race generation produces one reproducible statement.

### Phase 4 — Review, adjustments, disputes, and approval

Implement tenant reads, future Commission adjustments, dispute/resolution, approval eligibility, verified same-scope payout account selection, persisted approval, and atomic unique payout creation/destination snapshot. Completion: invalid states return 422 and concurrent approval creates one payout.

### Phase 5 — Manual payout lifecycle

Implement process, paid, failed, retry, hold/release, cancel transitions; scoped reference/idempotency uniqueness; append-only events; atomic settlement paid transition; stale/failed/evidence exception filters. Completion: paid/cancelled states never regress and duplicates are no-ops.

### Phase 6 — API surfaces, exports, notifications

Build ACL configs, requests, resources, controllers, routes, filters, queued CSV exports, optional after-commit notifications/audit calls, and remove User surface. Completion: complete 401/403/404/422/success matrix and masked responses.

### Phase 7 — Verification and operational documentation

Register PHPUnit suite, finish feature/unit/concurrency tests, add logs/metrics/runbook guidance, update module docs and Postman regeneration/verification tasks. Completion: all artifacts agree and quickstart scenarios are executable after human implementation.

## Dependencies and Ordering

`057 Commission` and Vendor payout-account contracts must be implemented/bound before Phase 3/4 integration tests. Phase 1 → 2 → 3 → 4 → 5 is sequential. Within each phase, resources/requests/tests may run in parallel after the underlying contract is stable. Phase 6 depends on service methods; Phase 7 depends on all MVP phases.

## Risks and Controls

| Risk | Control |
|---|---|
| Duplicate settlement/payout under concurrency | composite unique indexes, lock/atomic insert, idempotent service return |
| Commission marked settled but statement not closed | one coordinated transaction; after-failure rollback test |
| Cross-tenant finance leak | repository scope, dual-scope vendor membership, 404 tests |
| Account changed after approval | payout account ID + masked immutable snapshot |
| Duplicate manual transfer | scoped unique external reference + transition idempotency key |
| Optional module unavailable | guarded contract resolution after commit; core write succeeds |
| SQLite/MySQL divergence | avoid unsupported CHECK reliance; feature tests plus migration review |
| Stale processing payout | reconciliation filters and explicit human resolution; no automatic failure |

## Files Affected

- All existing `Modules/SettlementPayout` models, filters, provider, routes, config, and migrations as enumerated in tasks.
- New module contracts/DTOs/enums/exceptions/repositories/services/jobs/requests/resources/controllers/factories/tests.
- `phpunit.xml` test-suite registration.
- `documentation/modules/settlement-payout.md` and all `specs/058-settlement-payout` artifacts.
- Postman collection files only during the later human implementation/regeneration task.

## Validation

Planning validation is document-only. Human implementation shall run targeted SettlementPayout PHPUnit tests, route/Postman verification, Pint, migration fresh/rollback verification, and the quickstart. The agent does not run `/speckit.implement`, `/speckit.converge`, or tests as part of this replan.

## Complexity Tracking

No constitution violations. The settings table and consolidated finance columns are required domain state, not speculative abstraction. Provider-specific tables are intentionally deferred.

## Admin statement drill-down amendment (2026-11-05)

Reuse the admin controller and resource, add service and repository contracts/bindings for central detail and scoped line reads. Resolve the parent through the settlement repository; constrain line queries to its tenant and settlement IDs. Aggregate decimal-cast amounts using streamed rows and bcmath (bounded memory, no SQL/SQLite floating SUM). Return summary through conditional resource attributes so index shape is preserved. Add an admin line resource/collection; reuse existing line filters and ACL.

Constitution check: PASS ? central admin reads are explicitly authorized; tenant/vendor APIs unchanged; module-local controller/service/interface/repository layering, guard/ACL, resources, translations and PHPUnit coverage. No migrations. Validate with PHP lint/Pint and optional route listing only; tests are written but not run per user constraint.

Tasks: add contracts/repository reads; service summary and parent existence check; routes/controller/resources/translations; feature tests; API/module docs and Postman requests; permitted static validation.
