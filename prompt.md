# Implement `023-area-audit` (Area Module Compliance Audit)

## Goal

Implement the already-issued Area compliance audit at `specs/023-area-audit/` using
GitHub Spec Kit, merge the work into `master`, then sync `documentation/` and
`specs/SPEC-KIT-BACKLOG.md` so the rollout tracker reflects the merge.

This is a **human-authorized `/speckit.implement` run** for one module. Do **not**
re-run `/speckit.specify`, `/speckit.clarify`, `/speckit.plan`, `/speckit.tasks`, or
`/speckit.taskstoissues` — those stages are already complete (status: `issued`,
GitHub issues #28–#43).

## Precedence & memory (read first)

1. `.specify/memory/constitution.md` — non-negotiable; supersedes other docs on conflict
2. `.specify/memory/{tech-stack,project,product}.md`
3. `AGENTS.md` + `CLAUDE.md`
4. Spec pack (in order):
   - `specs/023-area-audit/spec.md`
   - `specs/023-area-audit/plan.md`
   - `specs/023-area-audit/research.md`
   - `specs/023-area-audit/data-model.md`
   - `specs/023-area-audit/contracts/api-contracts.md`
   - `specs/023-area-audit/tasks.md`
   - `specs/023-area-audit/quickstart.md`
5. Module docs: `documentation/modules/area.md`
6. Sibling precedent for a completed AUDIT implement+merge: `022-core-audit` row in
   `specs/SPEC-KIT-BACKLOG.md` and live `Modules/Core` patterns

## Scope (do exactly this — nothing more)

`Area` is already well-built. This audit closes **bugs/gaps only**:

| REQ | Work |
|-----|------|
| **REQ-023-001** (CRITICAL) | Fix Cities migration `down()` to target `cities`, not `countries` — edit the existing migration file in place (no new migration) |
| **REQ-023-002** | Add `Modules/Area/config/tenant_acl.php` and merge via `AreaServiceProvider::registerConfig()` |
| **REQ-023-003** | Add `Modules/Area/config/vendor_acl.php` and merge the same way |
| **REQ-023-004** | Register missing `countries.export` in `Modules/Area/config/acl.php` |
| **REQ-023-005** (optional, do it) | Add `Country`/`State`/`City` repository interfaces, bind in provider, type-hint services |

### Hard constraints (do not violate)

- **Zero behavior regression** on existing Country/State/City CRUD, filters, caching, exports
- **Do not** add permission middleware to existing Tenant/Vendor read-only routes
  (`tenant_acl` / `vendor_acl` are structural only for this audit)
- Area entities stay **platform-wide** (no `tenant_id`)
- Controllers never touch repositories/models directly — keep
  `Controller → ServiceInterface → Service → Repository → Model`
- Follow existing module conventions (`ApiResponseTrait`, Form Requests, API Resources,
  eloquentfilter, `declare(strict_types=1);`)
- Money/tenant rules elsewhere do not apply here; still respect Constitution Principles
  II, IV, V, VII

### Out of scope

- New Area features, entities, or endpoints
- Soft `created_by`/`updated_by` Admin FK tradeoff (documented intentional)
- Specifying other modules; changing ImportExport/Core beyond Area
- Force-push, rewriting unrelated history, or amending commits you did not create

---

## Phase A — Branch & active feature setup

1. Ensure a clean working tree for Area work (stash or finish unrelated WIP first if needed).
2. Check out / create branch `023-area-audit` from up-to-date `master`:
   ```bash
   git fetch origin
   git checkout master
   git pull origin master
   git checkout 023-area-audit 2>/dev/null || git checkout -b 023-area-audit
   # if branch exists but is behind master:
   git merge master   # prefer FF; resolve only if needed
   ```
3. Point the active feature at this spec:
   ```json
   // .specify/feature.json
   { "feature_directory": "specs/023-area-audit" }
   ```
4. Confirm prerequisites:
   ```bash
   bash .specify/scripts/bash/check-prerequisites.sh --json --require-tasks --include-tasks
   ```
   (On Windows Git Bash / WSL is fine; if the script is unavailable, manually confirm
   `tasks.md` exists and FEATURE_DIR = `specs/023-area-audit`.)

---

## Phase B — `/speckit.implement`

Execute `/speckit.implement` (follow `.claude/commands/speckit.implement.md`) against
`specs/023-area-audit/tasks.md`.

### Task execution order

Follow phases in `tasks.md`. Mark each task `[X]` as you finish it.

1. **T001** — Confirm branch `023-area-audit`, clean enough tree for Area commits
2. **US1 (CRITICAL)** — T002 → T003  
   Fix `Modules/Area/Database/migrations/2024_03_02_122413_create_cities_table.php`
   `down()`; add `Modules/Area/tests/Feature/CitiesMigrationRollbackTest.php`
3. **US2 (HIGH)** — T004–T009 (T004/T005/T006 may be parallel)  
   ACL files + `countries.export` + provider merge + feature tests
4. **US3 (optional — implement)** — T010–T012  
   Repository interfaces + bindings + service constructor type-hints
5. **Polish** — T013–T015 (and update T016 semantics in Phase D; do not leave Status at
   `issued` after merge)

### Validation gates (must pass before merge)

```bash
./vendor/bin/pint --dirty          # or pint on Modules/Area
php artisan test Modules/Area/tests
# Prefer also:
php artisan test --filter=CitiesMigrationRollback
php artisan test --filter=CountriesExportPermission
php artisan test --filter=AreaAclRegression
```

Walk `specs/023-area-audit/quickstart.md` scenarios 1–5 mentally/against tests.
All required REQs must be satisfied; REQ-023-005 should be done in this pass.

### Commit style on the feature branch

Use conventional commits focused on why, e.g.:

- `fix(area): correct cities migration down() to drop cities not countries`
- `fix(area): register countries.export and add tenant/vendor ACL configs`
- `refactor(area): bind country/state/city repositories behind interfaces`
- `test(area): add migration rollback and countries.export permission coverage`

Do **not** commit secrets (`.env`, credentials). Prefer small focused commits over one
giant dump.

---

## Phase C — Merge into `master`

After tests are green and tasks for US1–US3 + polish (except backlog status) are done:

1. Push the feature branch (if remote is used):
   ```bash
   git push -u origin 023-area-audit
   ```
2. Merge into `master` with a **fast-forward preferred** workflow (match `022-core-audit`):
   ```bash
   git checkout master
   git pull origin master
   git merge --ff-only 023-area-audit
   # If FF-only fails because master moved, rebase the feature branch onto master,
   # re-run Area tests, then FF-merge. Do NOT force-push master.
   git push origin master
   ```
3. Optionally delete the remote feature branch after a successful merge:
   ```bash
   git branch -d 023-area-audit
   git push origin --delete 023-area-audit   # only if you pushed it and merge is on master
   ```

If a PR workflow is preferred over a local FF merge, open a PR with `gh pr create`
targeting `master`, wait for checks, then `gh pr merge --ff-only` (or squash only if
the repo’s convention for audit merges requires it — prefer FF to match Core).

---

## Phase D — Update `documentation/` and backlog (on `master`)

Do this **after** the code merge lands on `master` (same commit or an immediate
follow-up commit on `master`).

### 1. `documentation/modules/area.md`

Update to reflect the audit outcome (T015). At minimum:

- Note the Cities migration `down()` correction (REQ-023-001)
- Document that Area now ships `acl.php` **and** `tenant_acl.php` / `vendor_acl.php`
  (read-only Tenant/Vendor surfaces unchanged)
- Document that `countries.export` is a real admin ACL key (alongside states/cities export)
- If REQ-023-005 landed: list `CountryRepositoryInterface` / `StateRepositoryInterface` /
  `CityRepositoryInterface` in the Key Classes / Architecture section
- Bump the “code-verified” / status note to the implement date and mention
  `023-area-audit` compliance

### 2. Other `documentation/` touchpoints (only if stale)

- `documentation/README.md` — Area row already **Active**; only adjust notes if they
  contradict the audit (e.g. missing ACL files, broken rollback)
- Cross-refs in `documentation/api-reference.md` / `documentation/database.md` only if
  they claim missing `countries.export` or wrong migration behavior
- Do **not** invent new features in docs

### 3. `specs/SPEC-KIT-BACKLOG.md`

Update the Area row from `issued` → **`merged`**, mirroring the Core row style:

- Status column: `merged`
- Notes: summarize what closed (Cities `down()`, tenant/vendor ACL files,
  `countries.export`, repository interfaces if done), test counts, branch name
  `023-area-audit`, merge style (FF), and short commit SHA once known
- Keep Issues #28–#43 referenced for history
- Do **not** renumber other specs

Example note shape (fill in real SHA / test counts after merge):

```text
Implemented & merged to `master` (commit `<sha>`). Closes: Cities migration
`down()` targets `cities`; adds `tenant_acl.php`/`vendor_acl.php` (structural,
no new Tenant/Vendor middleware); registers `countries.export`; binds
Country/State/City repositories behind interfaces. N feature tests. Branch
`023-area-audit`, FF-merged.
```

### 4. Active feature pointer (optional cleanup)

After merge, either leave `.specify/feature.json` pointing at `023-area-audit` until
the next human-run implement, or restore the previous active feature if the team
expects that — do not invent a new pipeline run.

### 5. Mark tasks complete

In `specs/023-area-audit/tasks.md`, ensure T001–T015 are `[X]`. Treat T016 as satisfied
by the backlog Status → `merged` update (issues already exist; do not recreate them).

---

## Definition of Done

- [ ] All required tasks in `tasks.md` completed and checked off
- [ ] REQ-023-001…004 satisfied; REQ-023-005 implemented
- [ ] `php artisan test Modules/Area/tests` passes
- [ ] Pint clean on touched PHP
- [ ] Branch `023-area-audit` merged into `master` (FF preferred) and pushed
- [ ] `documentation/modules/area.md` (and any other stale docs) updated
- [ ] `specs/SPEC-KIT-BACKLOG.md` Area row Status = `merged` with accurate notes
- [ ] No unrelated module/docs churn; no secrets committed

## Stop conditions

Halt and ask the human if:

- Constitution Principles I / II / IV would be violated by a proposed change
- FF merge is blocked by unrelated dirty work on `master` you should not overwrite
- Existing Area tests fail for reasons outside this audit’s scope
- GitHub auth / push permissions are missing

## Start now

Begin at **Phase A**. Report progress phase-by-phase. When Done, reply with:
merge commit SHA, files changed summary, test results, and the updated backlog note.
