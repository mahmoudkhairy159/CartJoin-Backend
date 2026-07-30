# Implement `033-category-audit` (Category Module Compliance Audit)

## Goal

Implement the already-issued Category compliance audit at
`specs/033-category-audit/` using GitHub Spec Kit, merge the work into
`master`, then sync `documentation/` and `specs/SPEC-KIT-BACKLOG.md` so the
rollout tracker reflects the merge.

This is a **human-authorized `/speckit.implement` run** for one module. Do
**not** re-run `/speckit.specify`, `/speckit.clarify`, `/speckit.plan`,
`/speckit.tasks`, or `/speckit.taskstoissues` — those stages are already complete
(status: `issued`, GitHub issues #253–#280).

## Hard overrides (non-negotiable — supersede the spec/tasks where they conflict)

1. **NEVER run tests.** Do not execute `php artisan test`, `vendor/bin/phpunit`,
   `composer test`, or any filtered/single-file test command. Do not treat a
   failing or missing test run as a merge blocker. You may still **write** the
   feature test files listed in `tasks.md` (so the suite exists for a later
   human run) and register `Modules/Category/tests` in `phpunit.xml`, but
   **do not execute them**. Skip any task whose only purpose is “run tests and
   confirm they pass” (e.g. treat T027 / quickstart Scenario 5 step 1 as a
   mental / code walkthrough, not a test run).
2. **NEVER implement interfaces for repositories.** Do not create
   `*RepositoryInterface` contracts, do not bind repository interfaces in the
   ServiceProvider, and do not refactor services to type-hint repository
   interfaces. Concrete repositories stay as they are today (service interfaces
   only). This matches the post-`024` codebase reality and the Area (`023`)
   skip of optional repository-interface hardening. If a task or issue implies
   repository interfaces, **skip it** and note the skip in the backlog note.

Extending the existing concrete `CategoryRepository` (e.g. adding
`findOneByIdForTenant()`, tenant-scoping `toggleIsActive()`, fixing
`listForDropdown()`) is **required** — that is not a repository interface.

## Precedence & memory (read first)

1. `.specify/memory/constitution.md` — non-negotiable; supersedes other docs on conflict
   (Principle I Tenant Isolation Mandate + Principle III Convention Over Invention
   are the primary drivers here; no Principle IV RBAC gap was found)
2. `.specify/memory/{tech-stack,project,product}.md`
3. `AGENTS.md` + `CLAUDE.md`
4. Spec pack (in order):
   - `specs/033-category-audit/spec.md`
   - `specs/033-category-audit/plan.md`
   - `specs/033-category-audit/research.md`
   - `specs/033-category-audit/data-model.md`
   - `specs/033-category-audit/contracts/api-contracts.md`
   - `specs/033-category-audit/tasks.md`
   - `specs/033-category-audit/quickstart.md`
5. Module docs: `documentation/modules/category.md`
6. Sibling precedents (reuse — do not reinvent):
   - `specs/027-tenant-audit` — `requireTenantOwnership()` / 404-not-403 contract
     (Category’s Tenant controller already uses this pattern; REQ-033-001
     centralizes the same guarantee in the Repository)
   - `specs/023-area-audit` — closest sibling for hierarchical / adjacency-like
     data; check for any depth-limit enforcement precedent
   - `Modules/Faqs` — cited in `documentation/modules/category.md` as a layering
     mirror; confirm `Base{Entity}Resource` pattern if present
   - Completed AUDIT merge rows in `specs/SPEC-KIT-BACKLOG.md` (`025`–`032`)

Confirm pinned PHP / Laravel / package versions from `composer.json` /
`composer.lock` before changing behavior. Use Context7 with those versions if
framework behavior needs verification. If Context7 fails, stop and report —
do not guess.

## Scope (do exactly this — nothing more)

Category CRUD, tree, translations, slug uniqueness per `(tenant_id, locale, slug)`,
ACL registries, Vendor/User read-only surfaces, and cross-tenant 404 behavior via
per-controller checks are already correct. This audit closes repository-level
tenant scoping centralization, admin cross-tenant `parent_id` validation, the
unenforced 5-level nesting rule, `BaseCategoryResource` consolidation, dead
`listForDropdown()` cleanup, and baseline coverage.

| REQ | Work |
|-----|------|
| **REQ-033-001** (HIGH) | Add `CategoryRepository::findOneByIdForTenant(int $id, int $tenantId)`; tenant-scope `toggleIsActive()` when invoked from scoped guards; Tenant/Vendor/User controllers use the repository method instead of duplicated manual checks. Cross-tenant → **404** |
| **REQ-033-002** (HIGH) | Admin `StoreCategoryRequest` / `UpdateCategoryRequest`: `parent_id` `exists` rule must include `->where('tenant_id', $tenantId)` (same tenant as create payload / category being updated). Cross-tenant parent → **422** |
| **REQ-033-003** (MEDIUM) | Enforce max nesting depth **5** in `CategoryService` create/update: reject if `new_parent_depth + subtree_max_depth > 5` (use `childrenRecursive()` for subtree max). 6th-level create or over-limit move → validation error |
| **REQ-033-004** (MEDIUM) | Introduce `BaseCategoryResource` with shared fields; Admin/Tenant/Vendor/User `CategoryResource` extend/compose it. Response shape **unchanged** |
| **REQ-033-005** (LOW) | Fix `listForDropdown()` to eager-load `translations`; wire Admin/Tenant `list-dropdown` actions to call it instead of `getAll()` (do **not** remove the method) |
| **REQ-033-006** (MEDIUM) | Write Feature tests + register `Modules/Category/tests` in `phpunit.xml` — **write only, never run** |

### Clarifications already resolved (do not reopen)

- Nesting check on move considers the **deepest descendant** under the moved
  node: `new_parent_depth + subtree_max_depth > 5` → reject (not only the moved
  node’s own depth).
- `listForDropdown()` is **fixed and adopted**, not removed.
- No new migration; no adjacency-list → closure-table rewrite.
- Vendor/User remain read-only / guard-only (no ACL keys) — confirmed correct.
- Slug uniqueness already correct — do not change.

### Hard constraints (do not violate)

- **Zero behavior regression** for already-correct CRUD, tree, translation,
  export, and toggle-active across Admin/Tenant/Vendor/User
- `tenant_id` never from the request body for Tenant/Vendor/User — resolved
  context only
- Cross-tenant category access → **404, not 403**
- Cross-tenant admin `parent_id` → **422**, not silent accept
- Keep layering: `Controller → ServiceInterface → Service → Repository → Model`
  (concrete repositories; **no** repository interfaces)
- Follow module conventions (`ApiResponseTrait`, Form Requests with
  `failedValidation()`, API Resources, eloquentfilter, strict types)
- Do **not** redesign the hierarchy model (adjacency list stays)
- Do **not** invent ACL keys for Vendor/User surfaces
- Do not modify unrelated modules; do not overwrite unrelated WIP
- Do not commit secrets, force-push `master`, or rewrite unrelated history

### Out of scope

- Closure table / nested set migration
- Changing Vendor/User read-only guard-only design
- Changing slug-uniqueness rules
- Creating or binding any `*RepositoryInterface`
- Brand / Product module work (034 / 035) — only leave Category’s lookup pattern
  clean for them to reuse later

---

## Phase A — Branch & active feature setup

1. Inspect `git status`. Preserve unrelated WIP — stash, leave untouched, or stop
   for human guidance if it cannot be isolated safely. Do **not** discard or
   reset unrelated work.
2. Check out / create branch `033-category-audit` from up-to-date `master`:

   ```bash
   git fetch origin
   git checkout master
   git pull origin master
   git checkout 033-category-audit 2>/dev/null || git checkout -b 033-category-audit
   # if branch exists but is behind master:
   git merge master   # prefer FF into the feature branch; resolve carefully
   ```

3. Point the active feature at this spec:

   ```json
   // .specify/feature.json
   { "feature_directory": "specs/033-category-audit" }
   ```

4. Confirm prerequisites:

   ```bash
   bash .specify/scripts/bash/check-prerequisites.sh --json --require-tasks --include-tasks
   ```

   (On Windows, Git Bash / WSL is fine. If the script is unavailable, manually
   confirm `tasks.md` exists and FEATURE_DIR = `specs/033-category-audit`.)

5. Check feature checklists under `specs/033-category-audit/checklists/`.
   If incomplete, ask whether to proceed; do not invent checklist completions.

---

## Phase B — `/speckit.implement`

Execute `/speckit.implement` (follow `.cursor/commands/speckit.implement.md` /
`.claude/commands/speckit.implement.md`) against
`specs/033-category-audit/tasks.md`.

### Task execution order

Follow phases in `tasks.md`. Mark each task `[X]` as you finish it.
**Skip repository-interface work** if any issue suggests it. **Never run tests.**

1. **Setup** — T001 (branch/tree); T002 (register `Modules/Category/tests` in
   `phpunit.xml` only — do not run the suite)
2. **US1 HIGH** — T003–T007 (`findOneByIdForTenant`, tenant-scoped
   `toggleIsActive`, Tenant/Vendor/User controllers). **Write** T008
   `CategoryTenantScopingTest.php`; do not execute.
   US1 can run in parallel with US2 once Setup is done.
3. **US2 HIGH** — T009–T010 (Admin store/update `parent_id` tenant constraint).
   **Write** T011 cross-tenant parent rejection cases; do not execute.
4. **US3 MEDIUM** — T012–T013 (depth helper + wire into create/update). Prefer
   after US1 to avoid `CategoryService` merge friction. **Write** T014
   `CategoryTreeTest.php` depth cases; do not execute.
5. **US4 MEDIUM** — T015–T019 (`BaseCategoryResource` + four surface resources).
   T020 snapshot/response-shape confirmation via code inspection / fixture
   comparison — **do not** run the test suite to “prove” it.
6. **US5 LOW** — T021–T022 (eager-load + adopt `listForDropdown` on Admin/Tenant
   dropdown endpoints)
7. **US6 MEDIUM** — T023–T025 **write** CRUD/tree/toggle/read-only coverage; do
   not execute
8. **Polish** — T026 Pint on touched Category files; T027 walk `quickstart.md`
   scenarios 1–5 against the code (no test runner); T028 is already satisfied
   for issue creation (`issued`, #253–#280) — Phase D sets backlog to `merged`
   (do **not** recreate GitHub issues)

### Key implementation notes

- Repository: new `findOneByIdForTenant` is additive; controllers still go
  Service → Repository; wrong tenant → 404
- `toggleIsActive`: accept/apply tenant scope from scoped-guard callers; Admin
  platform-wide toggle may remain unscoped if that is current correct behavior —
  do not invent a cross-tenant break for Admin
- Parent validation: compute `tenant_id` already available in Admin Form Requests;
  add `where('tenant_id', …)` to `parent_id` exists rules on both Store and Update
- Depth: reuse `childrenRecursive()` for subtree max depth; reject with a
  validation-style error (422 path), not a raw 500
- Resources: shared fields only in `BaseCategoryResource`; surface resources keep
  any surface-specific extras; JSON for existing fields must stay equivalent
- Dropdown: fix + adopt — Admin/Tenant `list-dropdown` must call
  `listForDropdown()`, not `getAll()`
- Do not invent Admin ACL / Vendor ACL changes

### Validation gates (must pass before merge — tests excluded)

```bash
./vendor/bin/pint --dirty
# or: ./vendor/bin/pint Modules/Category
```

- Mentally / by code inspection, confirm `quickstart.md` scenarios 1–4
  (Scenario 5 without running tests: review CRUD/tree/export/toggle paths for no
  regression).
- Confirm Tenant/Vendor/User single-record paths use `findOneByIdForTenant`.
- Confirm Admin `parent_id` rules are tenant-constrained.
- Confirm depth math uses `new_parent_depth + subtree_max_depth`.
- Confirm `listForDropdown()` eager-loads `translations` and is wired.
- Confirm four surfaces compose/extend `BaseCategoryResource`.
- **Do not** run `php artisan test` or PHPUnit in any form.

### Commit style on the feature branch

Use conventional commits focused on why. Prefer small focused commits. Examples:

- `fix(category): centralize tenant-scoped category lookup in repository`
- `fix(category): reject cross-tenant parent_id on admin create/update`
- `fix(category): enforce 5-level nesting depth on create/update`
- `refactor(category): extract BaseCategoryResource for four surfaces`
- `fix(category): eager-load translations in listForDropdown and adopt it`
- `test(category): add tenant scoping, parent, tree, and CRUD coverage`
- `docs(category): document repository scoping and nesting enforcement`

Do **not** commit secrets (`.env`, credentials). Obtain human approval before
creating commits if repository workflow rules require it; otherwise commit only
files belonging to this audit.

---

## Phase C — Merge into `master`

After Pint is clean and High/Medium/Low implementation tasks are done
(tests written but **not** run):

1. Push the feature branch if a remote is used:

   ```bash
   git push -u origin 033-category-audit
   ```

2. Merge into `master` (FF preferred when possible; `--no-ff` is acceptable to
   match recent Tier 2/3 audits):

   ```bash
   git checkout master
   git pull origin master
   git merge --ff-only 033-category-audit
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

### 1. `documentation/modules/category.md`

At minimum, document:

- Single-record reads/toggle for Tenant/Vendor/User are **repository-scoped** via
  `findOneByIdForTenant` (not duplicated per-controller)
- Admin `parent_id` must belong to the same tenant (422 on cross-tenant)
- Nesting depth max **5**, including deepest-descendant math on subtree moves
- `BaseCategoryResource` shared by four surfaces
- `listForDropdown()` eager-loads translations and backs Admin/Tenant dropdowns
- Note spec `033-category-audit` implemented & merged; bump code-verified date

### 2. Other `documentation/` touchpoints (only if stale)

Inspect and fix **only real contradictions** introduced or left false by this audit:

- `documentation/business-rules.md` — nesting-depth rule now enforced in code
- `documentation/multitenancy.md` — parent same-tenant / repository scoping if stale
- `documentation/README.md` / matrix — only if Category notes contradict
- `documentation/api-reference.md` — only if parent/depth validation contradicts
  the live surface
- Prefer not to churn planning docs unless they actively mislead implementers

### 3. `specs/SPEC-KIT-BACKLOG.md`

Change the `033-category-audit` row from `issued` to `merged`. Preserve
issues #253–#280. Add an accurate note containing:

- merge commit SHA and merge method (FF / `--no-ff`)
- High: repository-level tenant scoping (`findOneByIdForTenant` + toggle)
- High: Admin cross-tenant `parent_id` → 422
- Medium: 5-level nesting enforcement (deepest-descendant math)
- Medium: `BaseCategoryResource` consolidation
- Medium: Feature tests written + `phpunit.xml` suite registered
- Low: `listForDropdown` fixed + adopted
- Explicit: **tests were written/registered but not executed** (per human direction)
- Explicit: **no repository interfaces added** (per human direction)
- Branch `033-category-audit`

Also append a short **Implementation milestone** entry to the Tier checkpoint log
(same shape as prior catalog/audit milestones).

Use this shape, replacing placeholders with verified facts:

```text
Implemented & merged to `master` (commit `<sha>`, `<merge-method>`). Closes
REQ-033-001..006 with zero behavior regression for already-correct Category
CRUD / tree / translations / export / toggle. HIGH: Tenant/Vendor/User
single-record paths use `CategoryRepository::findOneByIdForTenant` (404
cross-tenant); `toggleIsActive` tenant-scoped for scoped guards. HIGH: Admin
`parent_id` exists rule constrained by `tenant_id` (422 cross-tenant). MEDIUM:
5-level nesting enforced via `new_parent_depth + subtree_max_depth`; 
`BaseCategoryResource` shared across four surfaces; Feature tests written and
`phpunit.xml` suite registered but **not executed** (human override). LOW:
`listForDropdown` eager-loads translations and is adopted by Admin/Tenant
dropdown endpoints. No repository interfaces added (human override). Branch
`033-category-audit`. Issues #253–#280 retained for history.
```

Ensure relevant tasks are marked `[X]` once the backlog update is complete
(T028’s intent is satisfied by the existing `issued` issues; Phase D’s `merged`
status completes the audit tracker).

---

## Definition of done

- [ ] REQ-033-001 through REQ-033-006 implemented (tests written, not run)
- [ ] No repository interfaces created or bound
- [ ] No test runner invoked at any point
- [ ] Pint clean on touched PHP files
- [ ] Repository tenant scoping + parent validation + nesting depth +
      BaseCategoryResource + listForDropdown adoption landed
- [ ] `033-category-audit` merged and pushed to `master`
- [ ] `documentation/modules/category.md` (+ related stale docs) updated
- [ ] `SPEC-KIT-BACKLOG.md` status `merged` with real SHA + overrides noted
- [ ] No unrelated work or secrets included

## Stop conditions

Stop and ask the human if:

- unrelated dirty work cannot be isolated safely;
- a proposed change would violate Constitution Principles I, II, or IV;
- GitHub authentication or push permission is unavailable;
- the merge would require destructive Git operations;
- any task appears to require creating a repository interface (skip + confirm);
- Admin toggle-active tenant semantics are ambiguous and changing them would
  alter platform-wide Admin behavior beyond the audit;
- response-shape equivalence after `BaseCategoryResource` cannot be preserved
  without inventing a new public contract.

## Final report

Return:

1. merge commit SHA and merge method;
2. concise files/behavior summary (repository scoping + parent validation first);
3. Pint result only (state explicitly that tests were **not** run);
4. documentation files updated;
5. final `SPEC-KIT-BACKLOG.md` note;
6. list of skipped items (repository interfaces; any test-execution tasks);
7. any remaining risks or blockers.
