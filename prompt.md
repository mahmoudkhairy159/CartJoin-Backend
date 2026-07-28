# Implement `030-vendor-audit` (Vendor Module Compliance Audit)

## Goal

Implement the already-issued Vendor compliance audit at `specs/030-vendor-audit/`
using GitHub Spec Kit, merge the work into `master`, then sync `documentation/`
and `specs/SPEC-KIT-BACKLOG.md` so the rollout tracker reflects the merge.

This is a **human-authorized `/speckit.implement` run** for one module. Do
**not** re-run `/speckit.specify`, `/speckit.clarify`, `/speckit.plan`,
`/speckit.tasks`, or `/speckit.taskstoissues` — those stages are already complete
(status: `issued`, GitHub issues #176–#198).

## Hard overrides (non-negotiable — supersede the spec/tasks where they conflict)

1. **NEVER run tests.** Do not execute `php artisan test`, `vendor/bin/phpunit`,
   `composer test`, or any filtered/single-file test command. Do not treat a
   failing or missing test run as a merge blocker. You may still **write** the
   feature test files listed in `tasks.md` (so the suite exists for a later
   human run) and register `Modules/Vendor/tests` in `phpunit.xml`, but
   **do not execute them**. Skip any task whose only purpose is “run tests and
   confirm they pass” (e.g. treat T022 / quickstart Scenario 5 as a mental /
   code walkthrough, not a test run).
2. **NEVER implement interfaces for repositories.** Do not create
   `*RepositoryInterface` contracts, do not bind repository interfaces in the
   ServiceProvider, and do not refactor services to type-hint repository
   interfaces. Concrete repositories stay as they are today (service interfaces
   only). This matches the post-`024` codebase reality and the Area (`023`)
   skip of optional repository-interface hardening. If a task or issue implies
   repository interfaces, **skip it** and note the skip in the backlog note.

Extending existing concrete repositories (e.g. `VendorAddressRepository`,
`VendorPayoutAccountRepository`) with a `tenant_id` scoping dimension is
**required** — that is not a repository interface. Do **not** add matching
`*RepositoryInterface` types for them.

## Precedence & memory (read first)

1. `.specify/memory/constitution.md` — non-negotiable; supersedes other docs on conflict
   (Principle IV dual-scoping is explicitly NON-NEGOTIABLE for this audit)
2. `.specify/memory/{tech-stack,project,product}.md`
3. `AGENTS.md` + `CLAUDE.md`
4. Spec pack (in order):
   - `specs/030-vendor-audit/spec.md`
   - `specs/030-vendor-audit/plan.md`
   - `specs/030-vendor-audit/research.md`
   - `specs/030-vendor-audit/data-model.md`
   - `specs/030-vendor-audit/contracts/api-contracts.md`
   - `specs/030-vendor-audit/tasks.md`
   - `specs/030-vendor-audit/quickstart.md`
5. Module docs: `documentation/modules/vendor.md` (candidly documents the dual-
   scoping gap as “not yet implemented”)
6. Sibling precedents:
   - `app/Traits/ResolvesTenantContext.php` + `027-tenant-audit` — request-merge
     tenant resolution shape for the new middleware
   - ACL completeness: `028-tenant-admin-audit` / other modules’ `tenant_acl.php`
     + `vendor_acl.php` ownership pattern
   - Completed AUDIT merge rows in `specs/SPEC-KIT-BACKLOG.md` (`025`–`029`)

Confirm pinned PHP / Laravel / package versions from `composer.json` /
`composer.lock` before changing behavior. Use Context7 with those versions if
framework behavior needs verification. If Context7 fails, stop and report —
do not guess.

## Scope (do exactly this — nothing more)

Admin/Tenant Vendor surfaces and the `TenantVendor` state machine are already
correct. This audit closes the **Critical dual-scoping gap** on `vendor-api`,
ships missing ACL configs, drops a dead column, fixes an N+1, and adds coverage.

| REQ | Work |
|-----|------|
| **REQ-030-001** (CRITICAL / NON-NEGOTIABLE) | New `ResolveVendorTenantMiddleware`: read `X-Tenant-ID`, validate `tenant_vendors` for `(auth.vendor_id, tenant_id)` with `status=approved`, **404** if missing/invalid/non-approved, merge resolved `tenant_id` into the request once per request |
| **REQ-030-002** (CRITICAL / NON-NEGOTIABLE) | Every vendor-portal controller (`VendorController`, `VendorAddressController`, `VendorDocumentController`, `VendorPayoutAccountController`) + relevant repository finders scope by **both** `vendor_id` (JWT) and resolved `tenant_id` |
| **REQ-030-003** (HIGH) | Create `Modules/Vendor/config/tenant_acl.php` with every `tenantPermission:` key the module gates on; merge in `VendorServiceProvider::registerConfig()` |
| **REQ-030-004** (HIGH) | Create `Modules/Vendor/config/vendor_acl.php` (owned by Vendor, **not** VendorAdmin) registering `vendor-documents.*` / `vendor-payout-accounts.*`; merge in provider |
| **REQ-030-005** (MEDIUM) | Migration `drop_name_from_vendors_table` — drop unused `vendors.name`; `down()` re-adds nullable |
| **REQ-030-006** (MEDIUM) | Eager-load `'vendor.translations'` (not just `'vendor'`) on Admin/Tenant list/show paths that display `vendor.name` |
| **REQ-030-007** (HIGH) | Write Feature tests + register suite in `phpunit.xml` — **write only, never run** |

### Clarifications already resolved (do not reopen)

- Middleware resolves + caches approval **once per request** via request-merge
  (same pattern as `ResolvesTenantContext`); do not re-query per controller call.
- Missing vendor ACL keys live in **new** `Modules/Vendor/config/vendor_acl.php`,
  not in `Modules/VendorAdmin/config/vendor_acl.php`.
- No relationship / non-approved / wrong tenant → same **404** shape (anti-enumeration).

### Hard constraints (do not violate)

- **Zero behavior regression** for already-correct Admin/Tenant Vendor /
  TenantVendor CRUD, state-machine transitions, and address/document/payout
  management on those surfaces
- Vendor entity stays **global** (no `tenant_id` on `vendors`) — dual-scope is
  enforced via `tenant_vendors`, not by tenant-owning the Vendor row
- `tenant_id` / `vendor_id` never from the request body — JWT + `X-Tenant-ID` only
- Unapproved / wrong / missing workspace → **404, not 403**
- Keep layering: `Controller → ServiceInterface → Service → Repository → Model`
  (concrete repositories; **no** repository interfaces)
- Follow module conventions (`ApiResponseTrait`, Form Requests with
  `failedValidation()`, API Resources, eloquentfilter, strict types)
- Drop-column migration must have a correct working `down()`
- Do **not** redesign the `TenantVendor` state machine
- Do **not** remediate low-severity defense-in-depth notes (`VendorDocumentService`
  bare-`$id`, “vendor approving itself”) — out of scope
- Do not modify unrelated modules or overwrite unrelated WIP
- Do not commit secrets, force-push `master`, or rewrite unrelated history

### Out of scope

- Redesigning `TenantVendor` status transitions
- Changing Admin/Tenant surface scoping (already correct)
- VendorAdmin dual-scoping / staff RBAC (that is `031-vendor-admin-audit`)
- Fixing shared `ResolvesTenantContext` / `VendorAdmin.tenant_id` bugs tracked
  for Brand/Product/etc. — only Vendor’s own middleware + controllers here
- Creating or binding any `*RepositoryInterface`

---

## Phase A — Branch & active feature setup

1. Inspect `git status`. Preserve unrelated WIP — stash, leave untouched, or stop
   for human guidance if it cannot be isolated safely. Do **not** discard or
   reset unrelated work.
2. Check out / create branch `030-vendor-audit` from up-to-date `master`:

   ```bash
   git fetch origin
   git checkout master
   git pull origin master
   git checkout 030-vendor-audit 2>/dev/null || git checkout -b 030-vendor-audit
   # if branch exists but is behind master:
   git merge master   # prefer FF into the feature branch; resolve carefully
   ```

3. Point the active feature at this spec:

   ```json
   // .specify/feature.json
   { "feature_directory": "specs/030-vendor-audit" }
   ```

4. Confirm prerequisites:

   ```bash
   bash .specify/scripts/bash/check-prerequisites.sh --json --require-tasks --include-tasks
   ```

   (On Windows, Git Bash / WSL is fine. If the script is unavailable, manually
   confirm `tasks.md` exists and FEATURE_DIR = `specs/030-vendor-audit`.)

5. Check feature checklists under `specs/030-vendor-audit/checklists/`.
   If incomplete, ask whether to proceed; do not invent checklist completions.

---

## Phase B — `/speckit.implement`

Execute `/speckit.implement` (follow `.cursor/commands/speckit.implement.md` /
`.claude/commands/speckit.implement.md`) against `specs/030-vendor-audit/tasks.md`.

### Task execution order

Follow phases in `tasks.md`. Mark each task `[X]` as you finish it.
**Skip repository-interface work** if any issue suggests it. **Never run tests.**

1. **Setup** — T001 (branch/tree); T002 (register `Modules/Vendor/tests` in
   `phpunit.xml` only — do not run the suite)
2. **US1 CRITICAL** — T003–T008 (`ResolveVendorTenantMiddleware` + register on
   `vendor-api` group + dual-scope all four Vendor/* controllers and relevant
   repository finders). **Write** T009 dual-scoping test file; do not execute
3. **US2 HIGH** — T010–T011 (`tenant_acl.php` + `vendor_acl.php` + provider
   merge). T012 = static/code check that every `tenantPermission:` /
   `vendorPermission:` key in `Modules/Vendor` appears in one of the new configs
   (no test runner)
4. **US3 MEDIUM** — T013 drop `vendors.name`; T014–T016 eager-load
   `vendor.translations`. **Write** T017 N+1 test file; do not execute
5. **US4 HIGH** — T018–T020 **write** Admin CRUD, state-machine, and
   address/document/payout coverage; do not execute
6. **Polish** — T021 Pint on touched Vendor files; T022 walk `quickstart.md`
   scenarios 1–5 against the code (no test runner); T023 satisfied in Phase D
   by setting backlog status to `merged` (do **not** recreate GitHub issues)

### Key implementation notes

- Middleware: `X-Tenant-ID` + `Auth::guard('vendor-api')->user()->vendor_id` →
  approved `tenant_vendors` row → merge `tenant_id` into request; else 404
- Controllers/repos must use the resolved tenant for sub-resources so Tenant A
  data is invisible when workspace is Tenant B (even with same `vendor_id`)
- ACL: Vendor module owns both new config files; register merges once (avoid
  the redundant multi-merge loop bug fixed in sibling audits)
- Drop `vendors.name` only — translatable name via `vendor_translations` unchanged
- Do not invent a new approval API or change state-machine rules

### Validation gates (must pass before merge — tests excluded)

```bash
./vendor/bin/pint --dirty
# or: ./vendor/bin/pint Modules/Vendor
```

- Mentally / by code inspection, confirm `quickstart.md` scenarios 1–4
  (Scenario 5 without running tests: review Admin/Tenant paths for no regression).
- Confirm every vendor-portal route group runs the new middleware.
- Confirm every gated permission key appears in `tenant_acl.php` or `vendor_acl.php`.
- **Do not** run `php artisan test` or PHPUnit in any form.

### Commit style on the feature branch

Use conventional commits focused on why. Prefer small focused commits. Examples:

- `fix(vendor): enforce approved X-Tenant-ID dual-scope on vendor-api`
- `feat(vendor): add tenant_acl and vendor_acl permission registries`
- `refactor(vendor): drop unused vendors.name column`
- `perf(vendor): eager-load vendor.translations to stop name N+1`
- `test(vendor): add dual-scoping, state-machine, and CRUD coverage`
- `docs(vendor): document dual-scope middleware and ACL configs`

Do **not** commit secrets (`.env`, credentials). Obtain human approval before
creating commits if repository workflow rules require it; otherwise commit only
files belonging to this audit.

---

## Phase C — Merge into `master`

After Pint is clean and Critical/High/Medium implementation tasks are done
(tests written but **not** run):

1. Push the feature branch if a remote is used:

   ```bash
   git push -u origin 030-vendor-audit
   ```

2. Merge into `master` (FF preferred when possible; `--no-ff` is acceptable to
   match recent Tier 2 audits):

   ```bash
   git checkout master
   git pull origin master
   git merge --ff-only 030-vendor-audit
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

### 1. `documentation/modules/vendor.md`

At minimum, document:

- Dual-scoping is **implemented**: `ResolveVendorTenantMiddleware` + approved
  `tenant_vendors` check; remove / rewrite the “Roadmap — not yet implemented”
  dual-scope claim
- Required `X-Tenant-ID` on vendor-portal requests; missing/invalid/non-approved → 404
- New `tenant_acl.php` / `vendor_acl.php` owned by Vendor
- `vendors.name` removed; name is translation-only
- Eager-load of `vendor.translations` for list/show name display
- Note spec `030-vendor-audit` implemented & merged; bump code-verified date

### 2. Other `documentation/` touchpoints (only if stale)

Inspect and fix **only real contradictions** introduced or left false by this audit:

- `documentation/multitenancy.md` — Vendor Multi-Tenancy Special Case / dual-scope
  rule should describe the live middleware, not a future gap
- `documentation/README.md` / matrix — only if Vendor notes still claim the gap
- `documentation/api-reference.md` / `documentation/business-requirements/vendor-admin.md`
  — only if they omit `X-Tenant-ID` or contradict approved-workspace enforcement
- Prefer not to churn planning docs unless they actively mislead implementers

### 3. `specs/SPEC-KIT-BACKLOG.md`

Change the `030-vendor-audit` row from `issued` to `merged`. Preserve issues
#176–#198. Add an accurate note containing:

- merge commit SHA and merge method (FF / `--no-ff`)
- Critical dual-scope middleware + controller/repo tenant dimension
- ACL configs; drop `vendors.name`; translations eager-load
- Explicit: **tests were written/registered but not executed** (per human direction)
- Explicit: **no repository interfaces added** (per human direction)
- Branch `030-vendor-audit`

Also append a short **Implementation milestone** entry to the Tier checkpoint log
(same shape as the `025`–`029` milestones).

Use this shape, replacing placeholders with verified facts:

```text
Implemented & merged to `master` (commit `<sha>`, `<merge-method>`). Closes
REQ-030-001..007 with zero behavior regression for already-correct Admin/Tenant
Vendor/TenantVendor surfaces. CRITICAL (Principle IV): new
`ResolveVendorTenantMiddleware` enforces `X-Tenant-ID` + approved
`tenant_vendors` (404 otherwise); vendor-portal controllers/repos dual-scope by
`vendor_id` + resolved `tenant_id`. HIGH: `tenant_acl.php` + `vendor_acl.php`
owned by Vendor; Feature tests written and `phpunit.xml` suite registered but
**not executed** (human override). MEDIUM: dropped dead `vendors.name`;
eager-load `vendor.translations` to close name N+1. No repository interfaces
added (human override). Branch `030-vendor-audit`. Issues #176–#198 retained
for history.
```

Ensure relevant tasks are marked `[X]` once the backlog update is complete
(including T023 via the `merged` status).

---

## Definition of done

- [ ] REQ-030-001 through REQ-030-007 implemented (tests written, not run)
- [ ] No repository interfaces created or bound
- [ ] No test runner invoked at any point
- [ ] Pint clean on touched PHP files
- [ ] Dual-scoping middleware + ACL configs + drop-name + N+1 fix landed
- [ ] `030-vendor-audit` merged and pushed to `master`
- [ ] `documentation/modules/vendor.md` (+ related stale docs) updated — dual-scope
      no longer documented as unimplemented
- [ ] `SPEC-KIT-BACKLOG.md` status `merged` with real SHA + overrides noted
- [ ] No unrelated work or secrets included

## Stop conditions

Stop and ask the human if:

- unrelated dirty work cannot be isolated safely;
- a proposed change would violate Constitution Principles I, II, or IV;
- registering the middleware would break a documented vendor-portal flow that
  cannot supply `X-Tenant-ID` and needs an explicit exception (do not invent one);
- GitHub authentication or push permission is unavailable;
- the merge would require destructive Git operations;
- any task appears to require creating a repository interface (skip + confirm).

## Final report

Return:

1. merge commit SHA and merge method;
2. concise files/behavior summary (dual-scoping first);
3. Pint result only (state explicitly that tests were **not** run);
4. documentation files updated;
5. final `SPEC-KIT-BACKLOG.md` note;
6. list of skipped items (repository interfaces; any test-execution tasks);
7. any remaining risks or blockers.
