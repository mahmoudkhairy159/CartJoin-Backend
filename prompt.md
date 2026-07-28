# Implement `029-user-audit` (User Module Compliance Audit)

## Goal

Implement the already-issued User compliance audit at `specs/029-user-audit/`
using GitHub Spec Kit, merge the work into `master`, then sync `documentation/`
and `specs/SPEC-KIT-BACKLOG.md` so the rollout tracker reflects the merge.

This is a **human-authorized `/speckit.implement` run** for one module. Do
**not** re-run `/speckit.specify`, `/speckit.clarify`, `/speckit.plan`,
`/speckit.tasks`, or `/speckit.taskstoissues` — those stages are already complete
(status: `issued`, GitHub issues #157–#175).

## Hard overrides (non-negotiable — supersede the spec/tasks where they conflict)

1. **NEVER run tests.** Do not execute `php artisan test`, `vendor/bin/phpunit`,
   `composer test`, or any filtered/single-file test command. Do not treat a
   failing or missing test run as a merge blocker. You may still **write** the
   feature test files listed in `tasks.md` (so the suite exists for a later
   human run) and register `Modules/User/tests` in `phpunit.xml`, but
   **do not execute them**. Skip any task whose only purpose is “run tests and
   confirm they pass” (e.g. treat T018 / quickstart Scenario 4 as a mental /
   code walkthrough, not a test run).
2. **NEVER implement interfaces for repositories.** Do not create
   `*RepositoryInterface` contracts, do not bind repository interfaces in the
   ServiceProvider, and do not refactor services to type-hint repository
   interfaces. Concrete repositories stay as they are today (service interfaces
   only). This matches the post-`024` codebase reality and the Area (`023`)
   skip of optional repository-interface hardening. If a task or issue implies
   repository interfaces, **skip it** and note the skip in the backlog note.

`UserAddressServiceInterface` (REQ-029-001 / T003) is a **service** interface —
keep it. `UserAddressRepository` extending `CustomBaseRepository` (T004) is
**not** a repository interface — keep that concrete class with **no** matching
`UserAddressRepositoryInterface`.

## Precedence & memory (read first)

1. `.specify/memory/constitution.md` — non-negotiable; supersedes other docs on conflict
2. `.specify/memory/{tech-stack,project,product}.md`
3. `AGENTS.md` + `CLAUDE.md`
4. Spec pack (in order):
   - `specs/029-user-audit/spec.md`
   - `specs/029-user-audit/plan.md`
   - `specs/029-user-audit/research.md`
   - `specs/029-user-audit/data-model.md`
   - `specs/029-user-audit/contracts/api-contracts.md`
   - `specs/029-user-audit/tasks.md`
   - `specs/029-user-audit/quickstart.md`
5. Module docs: `documentation/modules/user.md`
6. Sibling precedents:
   - Owner-scoped `user-api` CRUD: Wishlist / Cart patterns; `BranchAddress` for
     Request/Resource layout reference (`027-tenant-audit`)
   - Completed AUDIT merge rows in `specs/SPEC-KIT-BACKLOG.md` (`025`–`028`)

Confirm pinned PHP / Laravel / package versions from `composer.json` /
`composer.lock` before changing behavior. Use Context7 with those versions if
framework behavior needs verification. If Context7 fails, stop and report —
do not guess.

## Scope (do exactly this — nothing more)

User account CRUD and tenant scoping are already exemplary (best in Tier 2 —
no isolation gaps). This audit closes **functional gaps**: missing address API,
dead FCM code, coverage, and `strict_types`. No change to existing User CRUD
tenant-scoping behavior.

| REQ | Work |
|-----|------|
| **REQ-029-001** (HIGH) | Full `user-api` address CRUD under `/me/addresses` — dedicated `UserAddressService` (+ service interface), concrete `UserAddressRepository` (`CustomBaseRepository`), filter, Form Requests, Resources, controller; owner-scoped; foreign address ID → **404** |
| **REQ-029-002** (HIGH) | `POST /me/addresses/{id}/set-default-shipping` and `…/set-default-billing` using existing `UserAddress::setAsDefaultShipping()` / `setAsDefaultBilling()` |
| **REQ-029-003** (MEDIUM) | **Remove** dead `setFcmToken()` (controller + `UpdateFcmTokenRequest` + unused service/repo methods) — FCM stays Auth-owned; do **not** wire a competing User route |
| **REQ-029-004** (HIGH) | Write Feature tests + register suite in `phpunit.xml` — **write only, never run** |
| **REQ-029-005** (LOW) | Add `declare(strict_types=1);` to the 21 missing files |

### Clarifications already resolved (do not reopen)

- Delete of a default address → clear `default_shipping_address_id` /
  `default_billing_address_id` to `null` in the same delete transaction
  (do not block delete; do not leave dangling pointers).
- Address management is **self-service only** (`user-api`) — no Admin/Tenant
  address surface in this spec.
- `setFcmToken` → **remove**, do not add a route (Auth owns FCM per
  `documentation/modules/user.md` and `research.md`).

### Hard constraints (do not violate)

- **Zero behavior regression** for existing User CRUD, profile, image, language,
  preferences, export/import, and tenant-scoping/ownership 404s across all three
  guards
- `tenant_id` always from resolved guard/context — **never** from the request body
- Cross-tenant / cross-owner resource access returns **404, not 403**
- Keep layering: `Controller → ServiceInterface → Service → Repository → Model`
  (concrete repositories; **no** repository interfaces)
- Follow module conventions (`ApiResponseTrait`, Form Requests with
  `failedValidation()`, API Resources, eloquentfilter, strict types)
- **No new migration** — `user_addresses` + default pointer columns already exist
- Do **not** change intentional **global** email/phone/username uniqueness
- Do not modify unrelated modules or overwrite unrelated WIP
- Do not commit secrets, force-push `master`, or rewrite unrelated history

### Out of scope

- Admin or Tenant-surface address management
- Changing Auth-owned OTP / social-login / password-reset / FCM flows
- Redesigning default-address pointers (reuse single-column pointers on `User`)
- Per-tenant uniqueness for customer identity fields (documented intentional global)
- Creating or binding any `*RepositoryInterface`

---

## Phase A — Branch & active feature setup

1. Inspect `git status`. Preserve unrelated WIP — stash, leave untouched, or stop
   for human guidance if it cannot be isolated safely. Do **not** discard or
   reset unrelated work.
2. Check out / create branch `029-user-audit` from up-to-date `master`:

   ```bash
   git fetch origin
   git checkout master
   git pull origin master
   git checkout 029-user-audit 2>/dev/null || git checkout -b 029-user-audit
   # if branch exists but is behind master:
   git merge master   # prefer FF into the feature branch; resolve carefully
   ```

3. Point the active feature at this spec:

   ```json
   // .specify/feature.json
   { "feature_directory": "specs/029-user-audit" }
   ```

4. Confirm prerequisites:

   ```bash
   bash .specify/scripts/bash/check-prerequisites.sh --json --require-tasks --include-tasks
   ```

   (On Windows, Git Bash / WSL is fine. If the script is unavailable, manually
   confirm `tasks.md` exists and FEATURE_DIR = `specs/029-user-audit`.)

5. Check feature checklists under `specs/029-user-audit/checklists/`.
   If incomplete, ask whether to proceed; do not invent checklist completions.

---

## Phase B — `/speckit.implement`

Execute `/speckit.implement` (follow `.cursor/commands/speckit.implement.md` /
`.claude/commands/speckit.implement.md`) against `specs/029-user-audit/tasks.md`.

### Task execution order

Follow phases in `tasks.md`. Mark each task `[X]` as you finish it.
**Skip repository-interface work** if any issue suggests it. **Never run tests.**

1. **Setup** — T001 (branch/tree); T002 (register `Modules/User/tests` in
   `phpunit.xml` only — do not run the suite)
2. **US1 HIGH** — T003–T010 (Address service/repo/filter/requests/resources/
   controller/routes/provider binding). T004: concrete
   `UserAddressRepository` only — **no** `UserAddressRepositoryInterface`.
   **Write** T011 test file; do not execute
3. **US2 MEDIUM** — T012 remove dead `setFcmToken` path; T013 docs FCM ownership
   (may finish remaining docs in Phase D)
4. **US3 HIGH** — T014–T015 **write** User + Address feature tests; do not execute
5. **US4 LOW** — T016 `declare(strict_types=1)` on the 21 files
6. **Polish** — T017 Pint on touched User files; T018 walk `quickstart.md`
   scenarios 1–4 against the code (no test runner); T019 satisfied in Phase D
   by setting backlog status to `merged` (do **not** recreate GitHub issues)

### Key implementation notes

- Route names: `user-api.me.addresses.*` (and set-default-* actions) under
  `Modules/User/routes/user-api.php`
- All Address queries scoped by authenticated `user_id`; foreign ID → 404
  (mirror `Tenant/UserController::requireTenantOwnership()` shape, keyed on owner)
- Delete: clear default pointers on `User` in the same transaction when the
  deleted address was default shipping and/or billing
- Reuse existing model methods for set-default; do not invent a new defaulting model
- Bind only `UserAddressServiceInterface` → `UserAddressService` in the provider
- Do **not** bolt address methods onto `UserService` — dedicated service/repo/filter
  (per `research.md`)

### Validation gates (must pass before merge — tests excluded)

```bash
./vendor/bin/pint --dirty
# or: ./vendor/bin/pint Modules/User
```

- Mentally / by code inspection, confirm `quickstart.md` scenarios 1–3
  (Scenario 4 without running tests: review CRUD paths for no accidental regression).
- Confirm no remaining reference to `setFcmToken` in User routes/controllers.
- **Do not** run `php artisan test` or PHPUnit in any form.

### Commit style on the feature branch

Use conventional commits focused on why. Prefer small focused commits. Examples:

- `feat(user): expose owner-scoped /me/addresses CRUD and set-default actions`
- `refactor(user): remove unreachable setFcmToken path; Auth owns FCM`
- `test(user): add feature coverage for user CRUD and address book`
- `chore(user): add declare(strict_types=1) across audited files`
- `docs(user): document address self-service API and Auth FCM ownership`

Do **not** commit secrets (`.env`, credentials). Obtain human approval before
creating commits if repository workflow rules require it; otherwise commit only
files belonging to this audit.

---

## Phase C — Merge into `master`

After Pint is clean and implementation tasks are done (tests written but **not**
run):

1. Push the feature branch if a remote is used:

   ```bash
   git push -u origin 029-user-audit
   ```

2. Merge into `master` (FF preferred when possible; `--no-ff` is acceptable to
   match recent Tier 2 audits like `025`/`026`/`027`/`028`):

   ```bash
   git checkout master
   git pull origin master
   git merge --ff-only 029-user-audit
   # If FF-only fails: merge/rebase feature onto updated master carefully,
   # re-run Pint only (still no tests), then merge. Do NOT force-push master.
   git push origin master
   ```

3. Optionally delete the remote feature branch after a successful merge.

If a PR workflow is preferred, open a PR with `gh pr create` targeting `master`.
Do not block on inventing a local test run. Prefer FF or the repo’s established
audit-merge style. Return the PR URL if used.

---

## Phase D — Update `documentation/` and backlog (on `master`)

Do this **after** the code merge lands on `master` (same commit or an immediate
follow-up commit on `master`).

### 1. `documentation/modules/user.md` (T013 + address surface)

At minimum, document:

- New `user-api` `/me/addresses` CRUD + set-default-shipping/billing endpoints
- Owner scoping (foreign address → 404); delete clears default pointers
- Self-service only — no Admin/Tenant address management in this audit
- FCM-token registration owned by Auth; User’s dead `setFcmToken` removed
- Note spec `029-user-audit` implemented & merged; bump code-verified date
- Confirm intentional global uniqueness for username/email/phone remains unchanged

### 2. Other `documentation/` touchpoints (only if stale)

Inspect and fix **only real contradictions** introduced or left false by this audit:

- `documentation/README.md` — User row / matrix if it still implies no address API
- `documentation/api-reference.md` — add `/me/addresses*` if the user surface
  listing is present and incomplete
- `documentation/workflows/customer-management.md` /
  `documentation/business-requirements/customer.md` — only if they claim
  addresses are unmanageable or contradict the new surface
- Prefer not to churn planning docs unless they actively mislead implementers

### 3. `specs/SPEC-KIT-BACKLOG.md`

Change the `029-user-audit` row from `issued` to `merged`. Preserve issues
#157–#175. Add an accurate note containing:

- merge commit SHA and merge method (FF / `--no-ff`)
- Address self-service API (CRUD + set-default + delete clears pointers)
- Dead `setFcmToken` removal; Auth owns FCM
- strict_types sweep; `phpunit.xml` suite registered
- Explicit: **tests were written/registered but not executed** (per human direction)
- Explicit: **no repository interfaces added** (per human direction)
- Branch `029-user-audit`

Also append a short **Implementation milestone** entry to the Tier checkpoint log
(same shape as the `025`–`028` milestones).

Use this shape, replacing placeholders with verified facts:

```text
Implemented & merged to `master` (commit `<sha>`, `<merge-method>`). Closes
REQ-029-001..005 with zero behavior regression for already-excellent User CRUD
and tenant scoping. HIGH: owner-scoped `user-api` `/me/addresses` CRUD +
set-default shipping/billing (delete clears default pointers in-transaction);
Feature tests written and `phpunit.xml` suite registered but **not executed**
(human override). MEDIUM: removed unreachable `setFcmToken` path; FCM remains
Auth-owned. LOW: `declare(strict_types=1)` on previously missing files. No
repository interfaces added (human override); concrete `UserAddressRepository`
extends `CustomBaseRepository`. Branch `029-user-audit`. Issues #157–#175
retained for history.
```

Ensure relevant tasks are marked `[X]` once the backlog update is complete
(including T019 via the `merged` status).

---

## Definition of done

- [ ] REQ-029-001 through REQ-029-005 implemented (tests written, not run)
- [ ] No repository interfaces created or bound
- [ ] No test runner invoked at any point
- [ ] Pint clean on touched PHP files
- [ ] Address self-service surface complete; `setFcmToken` removed
- [ ] `029-user-audit` merged and pushed to `master`
- [ ] `documentation/modules/user.md` (+ related stale docs) updated
- [ ] `SPEC-KIT-BACKLOG.md` status `merged` with real SHA + overrides noted
- [ ] No unrelated work or secrets included

## Stop conditions

Stop and ask the human if:

- unrelated dirty work cannot be isolated safely;
- a proposed change would violate Constitution Principles I, II, or IV;
- evidence appears that Auth does **not** actually own FCM and removal would
  leave customers with no FCM registration path;
- GitHub authentication or push permission is unavailable;
- the merge would require destructive Git operations;
- any task appears to require creating a repository interface (skip + confirm).

## Final report

Return:

1. merge commit SHA and merge method;
2. concise files/behavior summary (Address API first);
3. Pint result only (state explicitly that tests were **not** run);
4. documentation files updated;
5. final `SPEC-KIT-BACKLOG.md` note;
6. list of skipped items (repository interfaces; any test-execution tasks);
7. any remaining risks or blockers.
