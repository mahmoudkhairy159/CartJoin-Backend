# Implement `031-vendor-admin-audit` (VendorAdmin Module Compliance Audit)

## Goal

Implement the already-issued VendorAdmin compliance audit at
`specs/031-vendor-admin-audit/` using GitHub Spec Kit, merge the work into
`master`, then sync `documentation/` and `specs/SPEC-KIT-BACKLOG.md` so the
rollout tracker reflects the merge.

This is a **human-authorized `/speckit.implement` run** for one module. Do
**not** re-run `/speckit.specify`, `/speckit.clarify`, `/speckit.plan`,
`/speckit.tasks`, or `/speckit.taskstoissues` — those stages are already complete
(status: `issued`, GitHub issues #199–#218).

## Hard overrides (non-negotiable — supersede the spec/tasks where they conflict)

1. **NEVER run tests.** Do not execute `php artisan test`, `vendor/bin/phpunit`,
   `composer test`, or any filtered/single-file test command. Do not treat a
   failing or missing test run as a merge blocker. You may still **write** the
   feature test files listed in `tasks.md` (so the suite exists for a later
   human run) and register `Modules/VendorAdmin/tests` in `phpunit.xml`, but
   **do not execute them**. Skip any task whose only purpose is “run tests and
   confirm they pass” (e.g. treat T019 / quickstart Scenario 4 step 2 as a
   mental / code walkthrough, not a test run).
2. **NEVER implement interfaces for repositories.** Do not create
   `*RepositoryInterface` contracts, do not bind repository interfaces in the
   ServiceProvider, and do not refactor services to type-hint repository
   interfaces. Concrete repositories stay as they are today (service interfaces
   only). This matches the post-`024` codebase reality and the Area (`023`)
   skip of optional repository-interface hardening. If a task or issue implies
   repository interfaces, **skip it** and note the skip in the backlog note.

Extending existing concrete repositories (e.g. routing destroy/restore through
`VendorAdminRepository::deleteAccount()` / `restoreAccount()`) is **required** —
that is not a repository interface.

## Precedence & memory (read first)

1. `.specify/memory/constitution.md` — non-negotiable; supersedes other docs on conflict
   (Principle I role isolation + Principle IV dual-scoping are NON-NEGOTIABLE here)
2. `.specify/memory/{tech-stack,project,product}.md`
3. `AGENTS.md` + `CLAUDE.md`
4. Spec pack (in order):
   - `specs/031-vendor-admin-audit/spec.md`
   - `specs/031-vendor-admin-audit/plan.md`
   - `specs/031-vendor-admin-audit/research.md`
   - `specs/031-vendor-admin-audit/data-model.md`
   - `specs/031-vendor-admin-audit/contracts/api-contracts.md`
   - `specs/031-vendor-admin-audit/tasks.md`
   - `specs/031-vendor-admin-audit/quickstart.md`
5. Module docs: `documentation/modules/vendor-admin.md`
6. Sibling precedents (reuse — do not reinvent):
   - `specs/030-vendor-audit` — `ResolveVendorTenantMiddleware` (consume/share;
     do **not** duplicate). Confirm it exists under
     `Modules/Vendor/App/Http/Middleware/` before US1; if missing, stop and ask
     (cross-spec dependency — 030 must land first or already be present in tree)
   - `specs/028-tenant-admin-audit` — exact `tenant_roles` → `vendor_roles`
     duplicate-per-referencing-entity backfill strategy
   - `specs/025-admin-audit` — `CheckPermission` 401→403 + `strict_types` fix
   - Completed AUDIT merge rows in `specs/SPEC-KIT-BACKLOG.md` (`025`–`030`)

Confirm pinned PHP / Laravel / package versions from `composer.json` /
`composer.lock` before changing behavior. Use Context7 with those versions if
framework behavior needs verification. If Context7 fails, stop and report —
do not guess.

## Scope (do exactly this — nothing more)

VendorAdmin account CRUD, Form Requests, vendor-identity scoping (never trust
`vendor_id` from the body), and Admin-surface global role authority are already
correct. This audit closes dual-scoping on the VendorAdmin `vendor-api` surface,
partitions `vendor_roles` by vendor, fixes middleware/delete inconsistencies,
coordinates ACL keys with Vendor, and adds coverage.

| REQ | Work |
|-----|------|
| **REQ-031-001** (CRITICAL / NON-NEGOTIABLE) | Apply existing `Modules\Vendor\App\Http\Middleware\ResolveVendorTenantMiddleware` to the VendorAdmin `vendor-api` route group; vendor-portal controllers consume middleware-resolved tenant context. Missing/invalid/non-approved `X-Tenant-ID` → **404** before controllers |
| **REQ-031-002** (CRITICAL) | Migration: add `vendor_id` to `vendor_roles` (FK → `vendors`, cascade); backfill by duplicating each referenced role once per distinct referencing vendor; repoint every `VendorAdmin.role_id`; then make `vendor_id` non-nullable; working `down()` |
| **REQ-031-003** (CRITICAL) | Vendor-portal role list/dropdown/show scoped to acting vendor (`vendorId()` filter + show ownership → **404** for foreign roles); model fillable + `vendor()` relation |
| **REQ-031-004** (MEDIUM) | `CheckPermission` returns HTTP **403** with matching `statusCode: 403` body |
| **REQ-031-005** (MEDIUM) | Admin/vendor-portal `destroy` routes through `VendorAdminRepository::deleteAccount()` soft-removal (`deleted_by_user_at`), not hard delete |
| **REQ-031-006** (MEDIUM) | `restoreVendorAdminAccount()` calls `VendorAdminRepository::restoreAccount()` (clears `deleted_by_user_at` + reactivates) |
| **REQ-031-007** (LOW) | ACL coordination with `030`: if `vendor-documents.*` / `vendor-payout-accounts.*` already live in `Modules/Vendor/config/vendor_acl.php`, do **not** duplicate into VendorAdmin; otherwise add them in Vendor’s file (ownership stays with Vendor). Confirm every `vendorPermission:` key appears in exactly one registry |
| **REQ-031-008** (HIGH) | Write Feature tests + register `Modules/VendorAdmin/tests` in `phpunit.xml` — **write only, never run** |
| **REQ-031-009** (LOW) | `CheckPermission.php` declares `strict_types=1` |

### Clarifications already resolved (do not reopen)

- **Share** `ResolveVendorTenantMiddleware` from Vendor (`030`) — do not build a
  second copy in VendorAdmin.
- Backfill = **duplicate role per distinct referencing vendor**, then repoint
  `VendorAdmin.role_id` (identical to `028` `tenant_roles`).
- Vendor-portal role controller stays **read-only** (no new create/update/destroy
  on vendor-api roles).
- Auth-module self-service delete path stays untouched (already correct).

### Hard constraints (do not violate)

- **Zero behavior regression** for already-correct VendorAdmin CRUD, profile,
  address, import/export, and vendor-identity scoping on Admin/vendor surfaces
- `vendor_id` / `tenant_id` never from the request body — JWT + `X-Tenant-ID` only
- Unapproved / wrong / missing workspace → **404, not 403**
- Cross-vendor role access on vendor-portal → **404, not 403**
- Keep layering: `Controller → ServiceInterface → Service → Repository → Model`
  (concrete repositories; **no** repository interfaces)
- Follow module conventions (`ApiResponseTrait`, Form Requests with
  `failedValidation()`, API Resources, eloquentfilter, strict types)
- Role migration must have a correct working `down()` and must not silently
  drop any vendor’s ability to use existing role definitions
- Do **not** redesign the RBAC permission-array model — only add the vendor
  partition
- Do **not** add vendor-portal role mutation APIs
- Do not modify unrelated modules beyond applying/consuming the shared Vendor
  middleware and the coordinated ACL check; do not overwrite unrelated WIP
- Do not commit secrets, force-push `master`, or rewrite unrelated history

### Out of scope

- Redesigning RBAC permission arrays / inventing new permission models
- Changing `Modules/Auth` self-service account deletion
- Vendor-portal role create/update/destroy
- Re-implementing `ResolveVendorTenantMiddleware` inside VendorAdmin
- Creating or binding any `*RepositoryInterface`
- Vendor module entity/address/document/payout work already owned by `030`

---

## Phase A — Branch & active feature setup

1. Inspect `git status`. Preserve unrelated WIP — stash, leave untouched, or stop
   for human guidance if it cannot be isolated safely. Do **not** discard or
   reset unrelated work. In particular, if `030-vendor-audit` WIP is present and
   unfinished, isolate carefully: US1 needs the middleware file to exist; US2–US5
   can proceed independently of a full 030 merge.
2. Check out / create branch `031-vendor-admin-audit` from up-to-date `master`
   (or from a base that already includes `ResolveVendorTenantMiddleware` if 030
   is not yet on `master` — ask the human which base to use if unclear):

   ```bash
   git fetch origin
   git checkout master
   git pull origin master
   git checkout 031-vendor-admin-audit 2>/dev/null || git checkout -b 031-vendor-admin-audit
   # if branch exists but is behind master:
   git merge master   # prefer FF into the feature branch; resolve carefully
   ```

3. Point the active feature at this spec:

   ```json
   // .specify/feature.json
   { "feature_directory": "specs/031-vendor-admin-audit" }
   ```

4. Confirm prerequisites:

   ```bash
   bash .specify/scripts/bash/check-prerequisites.sh --json --require-tasks --include-tasks
   ```

   (On Windows, Git Bash / WSL is fine. If the script is unavailable, manually
   confirm `tasks.md` exists and FEATURE_DIR = `specs/031-vendor-admin-audit`.)

5. Confirm `Modules/Vendor/App/Http/Middleware/ResolveVendorTenantMiddleware.php`
   exists before starting US1 (T003). If absent, **stop** and ask — do not
   duplicate the middleware.

6. Check feature checklists under `specs/031-vendor-admin-audit/checklists/`.
   If incomplete, ask whether to proceed; do not invent checklist completions.

---

## Phase B — `/speckit.implement`

Execute `/speckit.implement` (follow `.cursor/commands/speckit.implement.md` /
`.claude/commands/speckit.implement.md`) against
`specs/031-vendor-admin-audit/tasks.md`.

### Task execution order

Follow phases in `tasks.md`. Mark each task `[X]` as you finish it.
**Skip repository-interface work** if any issue suggests it. **Never run tests.**

1. **Setup** — T001 (branch/tree); T002 (register `Modules/VendorAdmin/tests` in
   `phpunit.xml` only — do not run the suite)
2. **US1 CRITICAL** — T003–T004 (apply shared `ResolveVendorTenantMiddleware` to
   VendorAdmin `vendor-api` routes; controllers use resolved tenant context).
   **Write** T005 dual-scoping test file; do not execute. If middleware missing,
   stop (see Phase A).
3. **US2 CRITICAL** — T006–T010 (`vendor_id` on `vendor_roles` + backfill +
   non-null + model/filter/controller ownership). Mirror `028` exactly.
   **Write** T011 role isolation / backfill test file; do not execute.
   US2 can run in parallel with US1 once Setup is done.
4. **US3 MEDIUM** — T012 CheckPermission 403 + `strict_types`; T013–T014 soft
   delete/restore via repository methods. **Write** T015 delete/restore test;
   do not execute
5. **US4 LOW** — T016 ACL coordination only (confirm Vendor owns
   `vendor-documents.*` / `vendor-payout-accounts.*`; no duplicate keys in
   VendorAdmin)
6. **US5 HIGH** — T017 **write** full CRUD coverage across both guards; do not
   execute
7. **Polish** — T018 Pint on touched VendorAdmin files; T019 walk `quickstart.md`
   scenarios 1–4 against the code (no test runner); T020 is already satisfied
   for issue creation (`issued`, #199–#218) — Phase D sets backlog to `merged`
   (do **not** recreate GitHub issues)

### Key implementation notes

- Middleware: register/apply the **Vendor-owned** class on VendorAdmin’s
  `vendor-api` group — same `X-Tenant-ID` + approved `tenant_vendors` → 404
  contract as 030
- Role backfill: (1) nullable `vendor_id`, (2) for each `role_id` referenced by
  ≥1 `VendorAdmin`, duplicate once per distinct vendor, (3) repoint
  `VendorAdmin.role_id`, (4) non-nullable + FK, (5) correct `down()`
- Vendor-portal roles remain index/listDropdown/show only; force `vendorId`
  filter; show foreign role → 404
- Soft delete: use existing `deleteAccount()` / `restoreAccount()` — do not
  invent a new SoftDeletes trait on the model
- ACL: Vendor module owns document/payout keys; VendorAdmin must not redefine them
- Do not invent Admin-surface role mutation changes beyond what tasks require

### Validation gates (must pass before merge — tests excluded)

```bash
./vendor/bin/pint --dirty
# or: ./vendor/bin/pint Modules/VendorAdmin
```

- Mentally / by code inspection, confirm `quickstart.md` scenarios 1–3
  (Scenario 4 without running tests: review CRUD/permission paths for no
  regression; confirm CheckPermission returns HTTP 403).
- Confirm VendorAdmin `vendor-api` routes run the shared middleware.
- Confirm `vendor_roles.vendor_id` is non-null post-migration design and every
  `VendorAdmin.role_id` would still resolve after backfill.
- Confirm ACL keys are not duplicated across Vendor / VendorAdmin.
- **Do not** run `php artisan test` or PHPUnit in any form.

### Commit style on the feature branch

Use conventional commits focused on why. Prefer small focused commits. Examples:

- `fix(vendor-admin): enforce approved X-Tenant-ID dual-scope on vendor-api`
- `fix(vendor-admin): scope vendor_roles by vendor_id with backfill`
- `fix(vendor-admin): return HTTP 403 from CheckPermission`
- `fix(vendor-admin): soft-delete and restore via deleteAccount/restoreAccount`
- `test(vendor-admin): add dual-scoping, role isolation, and CRUD coverage`
- `docs(vendor-admin): document dual-scope and vendor-scoped roles`

Do **not** commit secrets (`.env`, credentials). Obtain human approval before
creating commits if repository workflow rules require it; otherwise commit only
files belonging to this audit.

---

## Phase C — Merge into `master`

After Pint is clean and Critical/High/Medium/Low implementation tasks are done
(tests written but **not** run):

1. Push the feature branch if a remote is used:

   ```bash
   git push -u origin 031-vendor-admin-audit
   ```

2. Merge into `master` (FF preferred when possible; `--no-ff` is acceptable to
   match recent Tier 2 audits):

   ```bash
   git checkout master
   git pull origin master
   git merge --ff-only 031-vendor-admin-audit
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

### 1. `documentation/modules/vendor-admin.md`

At minimum, document:

- Dual-scoping is **implemented** on VendorAdmin `vendor-api` via shared
  `ResolveVendorTenantMiddleware` (owned by Vendor / 030)
- Required `X-Tenant-ID`; missing/invalid/non-approved → 404
- `vendor_roles` now vendor-scoped (`vendor_id`); vendor-portal list/show
  isolated; Admin surface remains platform-wide by design
- Soft-removal via `deleted_by_user_at` for admin/vendor-portal destroy;
  restore clears the marker
- `CheckPermission` returns matching HTTP 403
- ACL: document/payout keys owned by Vendor’s `vendor_acl.php` (no duplicate)
- Note spec `031-vendor-admin-audit` implemented & merged; bump code-verified date

### 2. Other `documentation/` touchpoints (only if stale)

Inspect and fix **only real contradictions** introduced or left false by this audit:

- `documentation/business-requirements/vendor-admin.md` — workspace selection /
  dual-scope wording if still describing a gap
- `documentation/multitenancy.md` — vendor dual-scope / role isolation if stale
- `documentation/README.md` / matrix — only if VendorAdmin notes contradict
- `documentation/api-reference.md` — only if `X-Tenant-ID` or role scoping
  contradicts the live surface
- Prefer not to churn planning docs unless they actively mislead implementers

### 3. `specs/SPEC-KIT-BACKLOG.md`

Change the `031-vendor-admin-audit` row from `issued` to `merged`. Preserve
issues #199–#218. Add an accurate note containing:

- merge commit SHA and merge method (FF / `--no-ff`)
- Critical: shared dual-scope middleware on VendorAdmin vendor-api
- Critical: `vendor_roles.vendor_id` + duplicate-per-vendor backfill + portal
  isolation
- Medium: CheckPermission 403; soft delete/restore consistency
- Low: ACL coordination (no duplicate keys)
- Explicit: **tests were written/registered but not executed** (per human direction)
- Explicit: **no repository interfaces added** (per human direction)
- Branch `031-vendor-admin-audit`

Also append a short **Implementation milestone** entry to the Tier checkpoint log
(same shape as the `025`–`030` milestones).

Use this shape, replacing placeholders with verified facts:

```text
Implemented & merged to `master` (commit `<sha>`, `<merge-method>`). Closes
REQ-031-001..009 with zero behavior regression for already-correct VendorAdmin
CRUD / vendor-identity scoping. CRITICAL (Principle IV): VendorAdmin vendor-api
applies shared `ResolveVendorTenantMiddleware` (from 030); missing/invalid/
non-approved X-Tenant-ID → 404. CRITICAL (Principle I): `vendor_roles.vendor_id`
added with duplicate-per-referencing-vendor backfill (mirrors 028); vendor-portal
role list/show isolated (404 cross-vendor). MEDIUM: CheckPermission HTTP 403 +
strict_types; destroy/restore via deleteAccount/restoreAccount. LOW: ACL keys
coordinated with Vendor (no duplicates). Feature tests written and `phpunit.xml`
suite registered but **not executed** (human override). No repository interfaces
added (human override). Branch `031-vendor-admin-audit`. Issues #199–#218 retained
for history.
```

Ensure relevant tasks are marked `[X]` once the backlog update is complete
(T020’s intent is satisfied by the existing `issued` issues; Phase D’s `merged`
status completes the audit tracker).

---

## Definition of done

- [ ] REQ-031-001 through REQ-031-009 implemented (tests written, not run)
- [ ] No repository interfaces created or bound
- [ ] No test runner invoked at any point
- [ ] Pint clean on touched PHP files
- [ ] Dual-scoping middleware applied + vendor_roles partitioned + delete/restore
      + CheckPermission + ACL coordination landed
- [ ] `031-vendor-admin-audit` merged and pushed to `master`
- [ ] `documentation/modules/vendor-admin.md` (+ related stale docs) updated
- [ ] `SPEC-KIT-BACKLOG.md` status `merged` with real SHA + overrides noted
- [ ] No unrelated work or secrets included

## Stop conditions

Stop and ask the human if:

- unrelated dirty work cannot be isolated safely;
- `ResolveVendorTenantMiddleware` is missing and US1 cannot proceed without
  inventing a duplicate;
- the merge base is unclear because `030-vendor-audit` is unmerged WIP;
- a proposed change would violate Constitution Principles I, II, or IV;
- GitHub authentication or push permission is unavailable;
- the merge would require destructive Git operations;
- any task appears to require creating a repository interface (skip + confirm);
- the role backfill would silently drop vendor capability and needs an explicit
  human decision beyond the clarified duplicate-per-vendor strategy.

## Final report

Return:

1. merge commit SHA and merge method;
2. concise files/behavior summary (dual-scoping + role isolation first);
3. Pint result only (state explicitly that tests were **not** run);
4. documentation files updated;
5. final `SPEC-KIT-BACKLOG.md` note;
6. list of skipped items (repository interfaces; any test-execution tasks);
7. any remaining risks or blockers (especially 030 middleware dependency).
