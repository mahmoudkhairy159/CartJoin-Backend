# Implementation Plan: SettlementPayout Manual Settlement & Payout MVP

Following spec-kit `/speckit.implement` for `specs/058-settlement-payout/`. All design decisions, schemas, enums, DTOs, contracts, invariants, and acceptance scenarios are already locked in `spec.md`, `data-model.md`, `plan.md`, and `tasks.md` (T001–T050). Sibling conventions verified against `Modules/Commission/` (service/repository/contract/ACL/route/resource patterns) and `Modules/Vendor/` (`VendorPayoutAccountServiceInterface`, `TenantVendor` approved-link, `ResolveVendorTenantMiddleware`).

Module alias confirmed: `settlementpayout`. `Modules/SettlementPayout/tests` is NOT yet in `phpunit.xml` (T002). Existing 4 models/migrations/filters are scaffold-only; no service/contract/ACL/route/resource/job/test layer exists yet.

I will execute tasks in dependency order. Tests will be **written** but **NOT run** (per AGENTS.md + the user's standing rule — owner approval required before running any test).

## Phase 1 — Schema & domain foundation (T001–T012)
- **Branch:** `058-settlement-payout` (off current `master`).
- **T002:** Register `<directory>Modules/SettlementPayout/tests</directory>` in `phpunit.xml`.
- **T003–T006:** One new create migration (`tenant_vendor_settlement_settings`) + 4 additive, reversible alter migrations (`settlements`, `settlement_lines`, `payouts`, `payout_events`) matching `data-model.md` §§1–5 exactly. Existing money stays `decimal(12,2)` (no destructive narrowing). Add composite uniques, indexes, lifecycle/audit/snapshot/hash columns, currency FKs, source-event-key, destination snapshot, idempotency columns. Each has a real `down()`.
- **T007:** Enums `SettlementCadence`, `SettlementStatus`, `SettlementLineType`, `PayoutStatus`, `PayoutEventType`, `PayoutEventProcessingStatus` in `App/Enums/`, each backed enum with the standard helper set (`getValues`/`getNames`/`toArray`/`isValidValue`/`isValidName`/`label()`/`values()`/`labels()`), labels via `settlementpayout::app.*`.
- **T008:** Update 4 models (fillables/casts/relationships/filters) + add `TenantVendorSettlementSetting` model + factories for all 5. Enum casts, morphs for approved-by/disputed-by/held-by, immutable-line guard.
- **T009:** DTOs (`SettlementPeriod`, `SettlementGenerationData`, `SettlementGenerationResult`, `SettlementApprovalData`, `ManualPayoutData`) as `final readonly`; exceptions with stable error codes.
- **T010:** Repository contracts + Prettus repositories (extend `CustomBaseRepository`) for settings, settlements, lines, payouts, events — centralize resolved `tenant_id`/`vendor_id` scope, `lockForUpdate`, period-overlap, source-key/payout/reference lookups.
- **T011:** Bind all interfaces + merge `config.php`, `acl.php`, `tenant_acl.php`, `vendor_acl.php` in `SettlementPayoutServiceProvider` (mirror Commission provider: `parent::registerConfig()` + three `mergeConfigFrom`).
- **T012:** Immutable-line enforcement (model/service guard rejects update/delete once parent `closed`).

## Phase 2 — Settings & periods (T013–T017)
- `SettlementSettingServiceInterface` get/list/upsert using resolved tenant + route vendor; validate approved `tenant_vendors` link, currency, cadence, IANA timezone, closing-day semantics, delay, minimum.
- `SettlementPeriodResolver` (weekly/biweekly/monthly/manual half-open UTC windows, DST-safe via configured timezone).
- `DiscoverDueSettlementPeriodsJob` on `maintenance` queue (scalar scope, post-commit dispatch).
- Tenant settings requests/controllers/resources/routes + `settlement-settings.show|update` ACL.
- Tests (written, not run): cadence boundaries, DST, invalid timezone/day, tenant derivation, relationship scope, unique upsert, 401/403/404/422/success.

## Phase 3 — Transactional generation (T018–T025)
- `SettlementGenerationServiceInterface` + Commission adapter calling **only** `CommissionServiceInterface::settlementTotals()` / `markSettled()` (no direct sibling-model queries). Source-row enumeration via Commission's public contract; if not exposed, extend Commission's public contract minimally (producer-owned) — but first attempt to derive source keys from `settlementTotals()` shape.
- Deterministic `source_event_key` builder + canonical `calculation_hash` builder (bcmath, 2-scale strings).
- Transactional `generate`: lock/create period → collect eligible sources → write signed lines → derive totals/snapshot/hash → `markSettled()` → close; full rollback on failure.
- Scheduled-zero vs ad-hoc-no-activity behavior; overlap rejection; negative/below-minimum carry-forward source keys (exactly-once future consumption).
- `GenerateSettlementJob` on `default` (explicit IDs, retry-safe).
- Tenant settlement list/show/generate + `settlements.show|create` ACL.
- Tests: reproducibility, sign/currency rules, zero-activity modes, rollback, repeat/race, duplicate source keys, carry-forward, immutability.

## Phase 4 — Review, approval (T026–T031)
- Dispute/resolution transitions (actor/reason/timestamps, invalid-transition guard).
- Future manual adjustment via `CommissionServiceInterface::recordAdjustment()` (never mutate closed statement).
- Verify payout account via existing scoped `VendorPayoutAccountServiceInterface::findOneByTenantId()` / dual-scope method (retains masking).
- Approval eligibility (approved active link, positive ≥ minimum, matching currency, no dispute/hold, checksum revalidation, verified same-scope account) → persist approval + atomic single payout creation with masked immutable destination snapshot + stable idempotency key.
- approve/dispute/resolve/adjust routes + ACL.
- Tests: each eligibility failure, wrong-scope account, snapshot masking/stability, repeat/race approval, dispute/resolution, future adjustment inclusion.

## Phase 5 — Manual payout lifecycle + ops (T032–T038)
- Payout process/paid/fail/retry/cancel transition service (row locks, stable state rules, terminal non-regression).
- Append-only idempotent `PayoutEvent` recording (sanitized metadata, terminal-regression guard).
- Manual completion reference uniqueness + atomic payout↔settlement `paid` transition.
- Admin/Tenant hold/release + reconciliation filters (held, failed, stale-processing, paid-missing-evidence).
- Tenant payout routes + `payouts.show|update|retry`; Admin routes + `settlements.show-all`, `payouts.show-all|reconcile|hold`.
- Tests: every transition, duplicate event/completion/reference, terminal regression, stale filter, hold authorization, masked destination, atomic paid update.

## Phase 6 — Vendor reads, exports, optional integrations (T039–T044)
- Vendor scoped settlement/payout list/find (vendor + resolved tenant + approved link in repositories).
- Vendor read-only controllers/resources/routes (`settlements.show|export`, `payouts.show`); prove no mutation routes.
- Queued CSV export on `exports` (re-check scope/permission at artifact access).
- Optional Notification/AuditLog after-commit hooks (guarded resolution; core writes succeed if unbound).
- **Remove** `App/Http/Controllers/User/SettlementPayoutController.php`, stop registering `user-api.php`, drop `mapApiRoutes()`.
- Tests: vendor cross-tenant/cross-vendor/unapproved-link 404s, export authorization, optional-dependency absence, 401/403 matrix.

## Phase 7 — Docs & verification (T045–T050)
- `lang/en/app.php` + `lang/ar/app.php` for enum/validation/ACL/error labels.
- Filter/index/resource redaction review + pagination defaults.
- Operational docs (schedules, retries, failed/stale payouts, disputes, carry-forward, manual evidence) in `documentation/modules/settlement-payout.md` + spec backlog update.
- Postman regeneration scripts noted (run during human verification, not by agent).
- T049 (run tests + migration up/down + Pint) and T050 (quickstart scenarios) are **owner-gated** — I'll prepare them but NOT execute without explicit approval.

## Files affected
- **New:** all `App/{Contracts,DTOs,Enums,Exceptions,Repositories,Services,Jobs,Actions,Http/Controllers,Http/Requests,Http/Resources,Models,Observers}` files + `TenantVendorSettlementSetting` model + 5 migrations + 5 factories + `lang/{en,ar}/app.php` + 4 ACL/config files + routes.
- **Modified:** 4 existing models + 4 existing filters + `SettlementPayoutServiceProvider` + `RouteServiceProvider` + `phpunit.xml` + `documentation/modules/settlement-payout.md`.
- **Removed:** `App/Http/Controllers/User/SettlementPayoutController.php`, `routes/user-api.php`, `mapApiRoutes()`, unused blade views.

## Cross-cutting guarantees
- Tenant isolation: `tenant_id` from resolved context only; all scope in repositories; wrong-scope → 404.
- Money: bcmath + decimal strings, no floats; `decimal(12,2)` preserved.
- Every route: correct guard + exactly one ACL middleware; Vendor routes read-only + dual-scoped.
- Strict types everywhere; Form Requests extend `BaseFormRequest`; Resources return masked destinations + `(string)` money.

I will commit per phase (or per logical batch) on the `058-settlement-payout` branch and leave all test execution, migration up/down, and Pint to the owner-gated T049/T050 unless you instruct otherwise.