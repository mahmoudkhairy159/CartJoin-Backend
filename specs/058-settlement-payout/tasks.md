# Tasks: SettlementPayout Manual Settlement and Payout MVP

**Replanned:** 2026-08-05

**Input:** all artifacts in `specs/058-settlement-payout/`

**Execution:** Human-run `/speckit.implement` only. Tests are specified but must not be run without repository-owner approval.

Format: `[ID] [P?] [Story] exact deliverable`.

## Phase 1 — Schema and setup

- [ ] T001 Confirm feature branch/worktree and preserve unrelated user changes.
- [ ] T002 Register `Modules/SettlementPayout/tests` in `phpunit.xml`.
- [ ] T003 Add the `tenant_vendor_settlement_settings` create migration exactly as `data-model.md` §1, including integer cadence/`is_enabled`, unique/indexes, and reversible `down()`.
- [ ] T004 Consolidate the final `settlements` schema into `2026_06_20_292000_create_settlements_table.php`, including integer status, currency, lifecycle/audit/snapshot/hash columns, and unique period/number indexes.
- [ ] T005 Consolidate the final `settlement_lines` schema into `2026_06_20_292100_create_settlement_lines_table.php`, including integer line type, deterministic source key, and tenant/vendor/currency indexes.
- [ ] T006 Consolidate the final `payouts` and `payout_events` schemas into their original create migrations, using integer statuses/event types/processing status; remove superseded amendment migrations.
- [ ] T007 [P] Create standard-helper enums `SettlementCadence`, `SettlementStatus`, `SettlementLineType`, `PayoutStatus`, `PayoutEventType`, `PayoutEventProcessingStatus`.
- [ ] T008 Update all four models and add `TenantVendorSettlementSetting`: strict types, fillables/casts/filter relationships, model filters, factories.
- [ ] T009 Add DTOs/exceptions from `data-model.md` §§7–8, with stable exception/error codes.
- [ ] T010 Create repository contracts and Prettus repositories for settings, settlements, lines, payouts, events; centralize resolved tenant/vendor scope, locks, list filters, period overlap, source/payout/reference lookups.
- [ ] T011 Bind all service/repository interfaces and merge `config.php`, `acl.php`, `tenant_acl.php`, `vendor_acl.php` in `SettlementPayoutServiceProvider`.
- [ ] T012 Add immutable-line enforcement at the service/model boundary; test that update/delete fails after parent `closed`.

## Phase 2 — US1 settings and periods

- [ ] T013 [US1] Implement `SettlementSettingServiceInterface` get/list/upsert using resolved tenant and route vendor; validate approved relationship, currency, cadence, timezone, closing-day semantics, delay, minimum.
- [ ] T014 [US1] Implement `SettlementPeriodResolver` for weekly/biweekly/monthly/manual half-open UTC windows and DST-safe configured-timezone boundaries.
- [ ] T015 [US1] Implement `DiscoverDueSettlementPeriodsJob` on `maintenance`, carrying scalar scope and dispatching generation jobs after commit/idempotently.
- [ ] T016 [US1] Add Tenant settings requests/controller/resources/routes and `settlement-settings.show|update` ACL entries.
- [ ] T017 [US1] Unit/feature tests for cadence boundaries, DST, invalid timezone/day, tenant derivation, relationship scope, unique upsert, 401/403/404/422/success.

## Phase 3 — US2 generation

- [ ] T018 [US2] Define `SettlementGenerationServiceInterface` and Commission adapter using real `CommissionServiceInterface`; extend Commission's public contract only if source-row enumeration is not currently exposed—no direct sibling-model query.
- [ ] T019 [US2] Implement deterministic source-event key and canonical calculation-hash builders using decimal strings/bcmath.
- [ ] T020 [US2] Implement transactional `generate`: lock/create period, collect eligible sources, create signed lines, derive totals/snapshot/hash, call `markSettled()`, close; rollback all effects on failure.
- [ ] T021 [US2] Implement scheduled-zero vs ad-hoc-no-activity behavior and overlap rejection.
- [ ] T022 [US2] Implement negative/below-minimum carry-forward source keys and exactly-once future consumption.
- [ ] T023 [US2] Add `GenerateSettlementJob` on `default` with explicit IDs, safe retry/backoff, structured sanitized reporting.
- [ ] T024 [US2] Add Tenant settlement list/show/generate requests/controller/resources/routes and `settlements.show|create` ACL entries.
- [ ] T025 [US2] Tests for reproducibility, sign/currency rules, zero activity modes, rollback, repeat/race generation, duplicate source keys, carry-forward, immutable prior statements.

## Phase 4 — US3 review and approval

- [ ] T026 [US3] Implement settlement dispute and resolution state transitions with actor/reason/timestamps and invalid-transition protection.
- [ ] T027 [US3] Implement future manual adjustment by calling Commission's public `recordAdjustment()` contract; never insert into a closed statement.
- [ ] T028 [US3] Add/extend Vendor-owned service contract method to fetch a verified payout account by tenant/vendor/id (or validate via existing scoped public list/find methods); implement in Vendor module and retain masking.
- [ ] T029 [US3] Implement approval eligibility and checksum revalidation; persist approval actor/time/note and atomically create one payout with verified account ID, masked destination snapshot, amount/currency, stable idempotency key.
- [ ] T030 [US3] Add approve/dispute/resolve/adjust requests/routes and `settlements.approve|dispute|resolve-dispute|adjust` ACL entries.
- [ ] T031 [US3] Tests for each eligibility failure, wrong-scope account, snapshot masking/stability, repeat/race approval, dispute/resolution, manual adjustment future inclusion.

## Phase 5 — US4 manual payout and US6 operations

- [ ] T032 [US4] Implement payout process/paid/fail/retry/cancel transition service with row locks and stable state rules.
- [ ] T033 [US4] Implement append-only idempotent `PayoutEvent` recording; sanitize metadata; prevent terminal regression.
- [ ] T034 [US4] Implement manual completion reference uniqueness and atomic payout+settlement paid transition.
- [ ] T035 [US6] Implement Admin/Tenant payout hold/release and reconciliation filters for held, failed, stale processing, and paid missing evidence.
- [ ] T036 [US4] Add Tenant payout requests/controllers/resources/routes and `payouts.show|update|retry` ACL entries.
- [ ] T037 [US6] Add Admin list/reconciliation/hold routes/controllers/resources and `settlements.show-all`, `payouts.show-all|reconcile|hold` ACL entries.
- [ ] T038 [US4] Tests for every transition, duplicate event/completion, duplicate reference, terminal regression, stale filter, hold authorization, masked destination, atomic paid update.

## Phase 6 — US5 vendor reads, exports, optional integrations

- [ ] T039 [US5] Implement Vendor scoped settlement/payout list/find service paths enforcing vendor + resolved tenant + approved link in repositories.
- [ ] T040 [US5] Add Vendor read-only controllers/resources/routes and `settlements.show|export`, `payouts.show` vendor ACL entries; prove no mutation routes.
- [ ] T041 Implement queued CSV statement export on `exports`; re-check scope/permission at artifact access; audit request without exposing credentials.
- [ ] T042 Implement optional after-commit Notification/AuditLog hooks using guarded contracts; core transactions succeed if unbound.
- [ ] T043 Remove `App/Http/Controllers/User/SettlementPayoutController.php`; stop registering User routes and remove unused view-route behavior.
- [ ] T044 Tests for vendor cross-tenant/cross-vendor/unapproved-link 404s, export authorization at request/download, optional dependency absence, 401/403 matrix.

## Phase 7 — Documentation and verification

- [ ] T045 Add English/Arabic labels/messages for enums, validation, ACL, stable domain errors.
- [ ] T046 Review all filters/indexes/resources for list performance and sensitive-field redaction; add pagination defaults.
- [ ] T047 Add operational documentation for schedules, retries, failed/stale payouts, disputes, carry-forward, and manual evidence.
- [ ] T048 Regenerate all affected Postman collections from live routes and run route verifier during human implementation.
- [ ] T049 With owner approval, run targeted SettlementPayout tests, approved migration up/down verification, and Pint; record results.
- [ ] T050 Execute every `quickstart.md` scenario in the approved environment and reconcile any artifact drift.

## Dependency Order

T003–T012 → T013–T017 → T018–T025 → T026–T031 → T032–T038. T039–T044 depend on stable read/lifecycle services. Documentation/resources/tests marked `[P]` may proceed in parallel only where they do not change a shared contract. T028 is cross-module but producer-owned and must land before approval integration.

## MVP Completion Gate

All T001–T050 are required for the manual MVP. Provider adapters/webhooks, payout attempts, reserves, partial payouts, FX, and reconciliation imports are excluded and must not be silently added during implementation.

## Admin statement drill-down (2026-11-05, explicitly requested)

- [x] Add and bind settlement/line repository contracts and parent-scoped reads.
- [x] Add central admin service detail/line methods; exact bcmath summary.
- [x] Add numeric routes, controller actions, admin resources and en/ar messages.
- [x] Write AdminSettlementLinesTest covering data, permissions, pagination and missing IDs.
- [x] Confirm existing Modules/SettlementPayout/Tests registration in phpunit.xml.
- [x] Update API/module docs and Postman collection plus its maintained builder.
- [x] Format changed PHP with Pint; all 15 PHP files pass php -l.
- [ ] Execute feature tests: prohibited by the user's task constraints.
- [ ] Verify runtime route listing: attempted allowed command; boot fails because cartjoin_db is missing (core_configs query). No database setup or further runtime validation performed.
