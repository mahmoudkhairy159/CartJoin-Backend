# Tasks: Auth Module — Compliance Audit

**Input**: Design documents from `/specs/026-auth-audit/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/api-contracts.md, quickstart.md

**Tests**: Included — Constitution Principle VII (currently zero coverage; this audit establishes the baseline, and Auth is the platform's primary security surface).

**Organization**: US1 = Account Enumeration Prevention (CRITICAL), US2 = Brute-Force Protection Consistency (HIGH), US3 = Route-Level Rate Limiting (HIGH), US4 = Repository Layer Compliance (MEDIUM), US5 = OTP Comparison Security (MEDIUM), US6 = Test Coverage (HIGH).

## Format: `[ID] [P?] [Story] Description`

## Phase 1: Setup

- [ ] T001 Confirm current branch is `026-auth-audit` and working tree is clean (`git status`)
- [ ] T002 Add `Modules/Auth/tests` test suite entry to `phpunit.xml`

---

## Phase 2: US1 — Account Enumeration Prevention (CRITICAL)

**Goal**: Login and forgot-password responses are indistinguishable between "wrong credential" and "nonexistent identity" across all four guards.

**Independent Test**: Submitting a nonexistent identity and a valid identity with a wrong password to the same endpoint return identical status/shape/message.

- [ ] T003 [US1] Remove the `DB::table()->exists()` pre-check from `Modules/Auth/App/Http/Requests/Admin/AdminLoginRequest.php:16-27`
- [ ] T004 [US1] Remove the equivalent pre-check from `Modules/Auth/App/Http/Requests/Tenant/TenantAdminLoginRequest.php:14-22`
- [ ] T005 [US1] Remove the equivalent pre-check from `Modules/Auth/App/Http/Requests/Vendor/VendorAdminLoginRequest.php:14-22`
- [ ] T006 [US1] Verify each guard's `AuthService`/Repository login path already returns one generic failure response for both "wrong password" and "no such identity" once the pre-checks (T003-T005) are removed; adjust if any guard-specific special-casing remains
- [ ] T007 [US1] Update `Modules/Auth/App/Services/Admin/PasswordResetService.php:24-35` (and the Tenant/Vendor/User equivalents) to return the same generic "if this account exists..." response/status for both known and unknown identities
- [ ] T008 [US1] Feature test: for each of the 4 guards, login with nonexistent identity vs. valid identity + wrong password return identical response, in `Modules/Auth/tests/Feature/{Admin,Tenant,Vendor,User}AuthTest.php` (depends on T003-T006)
- [ ] T009 [US1] Feature test: for each of the 4 guards, forgot-password with nonexistent vs. valid identity return identical response, same test files (depends on T007)

**Checkpoint**: US1 complete — the Critical enumeration gap is closed across all four guards.

---

## Phase 3: US2 — Brute-Force Protection Consistency (HIGH)

**Goal**: All four guards lock after 3 consecutive failed login attempts.

**Independent Test**: 3 failed attempts on any guard produce an identical-shaped lockout response on the 4th attempt.

- [ ] T010 [US2] Change the lockout threshold from 5 to 3 in `Modules/Auth/App/Services/Admin/AuthService.php::handleFailedLogin()`
- [ ] T011 [US2] Change the lockout threshold from 5 to 3 in `Modules/Auth/App/Services/Vendor/AuthService.php::handleFailedLogin()`
- [ ] T012 [US2] Add lockout-at-3 logic to `Modules/Auth/App/Services/User/AuthService.php:171-178::handleFailedLogin()`, using the existing `login_attempts` column on `User` (`Modules/User/Database/migrations/2024_08_11_090034_create_users_table.php:39`), matching the response shape used by Admin/Vendor/Tenant
- [ ] T013 [US2] Feature test: 3 failed logins then a 4th attempt returns the lockout response for each of the 4 guards, in the per-guard test files from T008 (depends on T010-T012)

**Checkpoint**: US2 complete — lockout parity established.

---

## Phase 4: US3 — Route-Level Rate Limiting (HIGH)

**Goal**: Login, OTP-verify, forgot-password, and resend-OTP endpoints return 429 when a per-IP rate limit is exceeded.

**Independent Test**: Exceeding the configured request rate on any of these endpoints returns 429 regardless of account lockout state.

- [ ] T014 [US3] Add `throttle:<limit>,<minutes>` middleware to the login, OTP-verify, forgot-password, and resend-OTP route definitions in `Modules/Auth/routes/admin-api.php`
- [ ] T015 [P] [US3] Same for `Modules/Auth/routes/tenant-api.php`
- [ ] T016 [P] [US3] Same for `Modules/Auth/routes/vendor-api.php`
- [ ] T017 [P] [US3] Same for `Modules/Auth/routes/user-api.php`
- [ ] T018 [US3] Feature test: exceeding the rate limit on each throttled endpoint returns 429, in the per-guard test files (depends on T014-T017)

**Checkpoint**: US3 complete.

---

## Phase 5: US4 — Repository Layer Compliance (MEDIUM)

**Goal**: `SocialAuthController::callback()` and `Vendor/PasswordResetService::resetPassword()` route through their Repository.

**Independent Test**: Both code paths produce identical outcomes to today; no direct model access remains.

- [ ] T019 [P] [US4] Refactor `Modules/Auth/App/Http/Controllers/User/SocialAuthController.php:54-88` to resolve/create the `User` via `UserRepository` instead of querying the model directly
- [ ] T020 [P] [US4] Refactor `Modules/Auth/App/Services/Vendor/PasswordResetService.php:72-75` to update the password via the Vendor Repository instead of `forceFill()->save()`
- [ ] T021 [US4] Feature test: social login for a new user (creates account) and an existing user (logs in) produce identical outcomes to before, in `Modules/Auth/tests/Feature/UserAuthTest.php` (depends on T019)

**Checkpoint**: US4 complete.

---

## Phase 6: US5 — OTP Comparison Security (MEDIUM)

**Goal**: OTP comparison is constant-time.

**Independent Test**: Correct/incorrect OTP pass/fail outcomes unchanged; comparison uses `hash_equals()`.

- [ ] T022 [US5] Replace `==` with `hash_equals()` in `Modules/Auth/App/Traits/OtpDispatchTrait.php:90`
- [ ] T023 [US5] Feature test: correct OTP passes, incorrect OTP fails, for each guard's OTP-verify endpoint, in the per-guard test files (depends on T022)

**Checkpoint**: US5 complete.

---

## Phase 7: US6 — Test Coverage Baseline (HIGH)

**Goal**: `Modules/Auth/tests/Feature` exists, registered in `phpunit.xml`, covering all requirements above per guard.

**Independent Test**: `php artisan test Modules/Auth` runs and passes.

- [ ] T024 [US6] Consolidate and confirm the four per-guard test files (`AdminAuthTest`, `TenantAuthTest`, `VendorAuthTest`, `UserAuthTest`) created across T008/T009/T013/T018/T021/T023 collectively cover: successful login, enumeration parity (login + forgot-password), lockout at 3 attempts, 429 rate-limit, and (User only) social login + OTP comparison

**Checkpoint**: US6 complete — full baseline coverage established.

---

## Phase 8: Polish & Cross-Cutting Concerns

- [ ] T025 [P] Run `./vendor/bin/pint` against all modified `Modules/Auth` files
- [ ] T026 Run `specs/026-auth-audit/quickstart.md` scenarios 1–6 end-to-end
- [ ] T027 Remove dead code `SendOtpCodeJob`/`OtpMail` if confirmed still unreferenced at implementation time (separate low-risk cleanup, not required for compliance)
- [ ] T028 Update `specs/SPEC-KIT-BACKLOG.md` row for `026-auth-audit` to `issued` once GitHub issues are created

---

## Dependencies & Execution Order

- **Setup (Phase 1)**: No dependencies.
- **US1 (Phase 2)**: No dependency on other stories — the Critical fix, should land first.
- **US2 (Phase 3)**: Independent of US1, but shares the same per-guard test files (T008/T013) — sequence for file-conflict avoidance, not logical dependency.
- **US3 (Phase 4)**: Fully independent — route-only change.
- **US4 (Phase 5)**: Fully independent.
- **US5 (Phase 6)**: Fully independent.
- **US6 (Phase 7)**: Depends on all prior stories' test tasks being written (T008, T009, T013, T018, T021, T023).
- **Polish (Phase 8)**: Depends on all desired stories being complete.

## Implementation Strategy

### MVP First

1. Setup → US1 (the Critical enumeration fix) — this alone closes the rollout's highest-severity finding.
2. US2 (lockout parity) and US3 (rate limiting) — both High severity, independent, can run in parallel.
3. **STOP and VALIDATE** with quickstart.md scenarios 1–4.
4. US4/US5 (Medium) and US6 (coverage consolidation) — complete before Polish.
