# Scheduled Task: Docs Sync from Implementation — Module: `{MODULE}`

## Goal

**Scheduled / automated docs job.** On each run: pull latest `master`, sync
`documentation/` to match live code under `Modules/{MODULE}/`, commit the
doc changes, then push back to `master` (or the configured target branch).

Bring docs into **implementation-accurate** detail for one module by auditing
`Modules/{MODULE}/` and rewriting matching docs so they describe what exists
today — not the roadmap, not the scaffold brief, not stale planned endpoints.

This is a **documentation-only** session. Do not implement features, do not
run migrations/tests, do not change application behavior.

**Fill before starting:**
- `{MODULE}` = e.g. `Inventory` (folder under `Modules/`)
- `{DOC_SLUG}` = e.g. `inventory` (file under `documentation/modules/`)
- `{SPEC}` = optional, e.g. `specs/049-inventory-audit/` (if present)
- `{TARGET_BRANCH}` = default `master` (pull from + push to)
- `{REMOTE}` = default `origin`

---

## Scheduled run pipeline (mandatory order)

Execute **exactly** in this order. Do not edit docs before step 1 succeeds.
Do not push before step 4 succeeds.

### 1. Sync from `{TARGET_BRANCH}` (before any edit)

```bash
git fetch {REMOTE}
git checkout {TARGET_BRANCH}
git pull --ff-only {REMOTE} {TARGET_BRANCH}
git status
```

**Stop and report (do not continue) if:**
- Working tree is dirty with unrelated changes you did not create this run
- Fast-forward pull fails (diverged history / merge needed)
- Checkout fails or you are not on `{TARGET_BRANCH}` after pull
- `prompt.md` / `plan.md` are the only local dirties — stash or leave them
  untracked/uncommitted; never include them in the docs commit

Optional (preferred for safety on shared `master`): create a short-lived
docs branch from updated master, do the work there, then merge/push — only
if the human configured `{DOCS_BRANCH}` (e.g. `docs/sync-{DOC_SLUG}`).
Default scheduled mode works **directly on `{TARGET_BRANCH}`** after a
clean ff-only pull.

### 2. Apply this task (inventory → drift → edit)

Follow all sections below (Hard overrides → Inventory → Write targets →
Depth bar → Drift report). Edit only documentation write targets.

### 3. Commit docs only

```bash
git status
git diff --stat
git add documentation/
# Never stage: plan.md, prompt.md, .env, vendor/, composer.lock (unless
# human explicitly required — default: do NOT touch composer files)
git commit -m "$(cat <<'EOF'
📝 docs({DOC_SLUG}): sync module docs from implementation

Align documentation/modules/{DOC_SLUG}.md (and owned secondary docs) with
live Modules/{MODULE}/ routes, ACL, models, enums, and services.
EOF
)"
```

Use a HEREDOC (or PowerShell here-string equivalent on Windows). One focused
docs commit per module run. If there is **nothing to commit** (docs already
match code), skip commit + push and report "no drift".

### 4. Push again

```bash
git pull --ff-only {REMOTE} {TARGET_BRANCH}   # re-sync in case of race
git push {REMOTE} HEAD
git status
```

**Stop and report (do not force-push) if:**
- Push is rejected (non-ff) — pull --ff-only again or stop for human
- Pre-commit / pre-push hook fails — fix docs-only issues and create a
  **new** commit; never `--no-verify` unless human explicitly allows
- You would need `git push --force` — **never**; ask the human

### 5. Report

Short summary: module, drift table highlights, files committed, commit SHA,
push result, remaining Planned/Deferred items.

---

## Hard overrides (non-negotiable)

1. **Code is ground truth.** If docs and code disagree, update the docs.
   Never "fix" code to match docs in this session.
2. **Never invent endpoints, ACL keys, enums, tables, events, or service
   methods.** Every listed item must be verified against a file path you
   read. If something is planned only, mark it `> Planned:` and keep it
   out of Active endpoint/ACL tables.
3. **Never run tests, migrations, seeders, queue workers, or composer
   install/update.** Inventory tooling only (`git`, `rg`/`grep`, `Read`).
4. **Git safety for this scheduled task:**
   - Always **pull `--ff-only` from `{TARGET_BRANCH}` before edits**
   - Always **push after a successful docs commit** (or report no-op)
   - Never `push --force`, never rewrite published history
   - Never update `git config`
   - Never commit `plan.md` or `prompt.md`
   - Never stage secrets (`.env`, credentials)
5. **Do not expand into other modules' business logic** except to document
   real cross-module contracts this module calls/exposes (FQCN + method
   signatures verified in code).
6. **Tenant isolation claims must match constitution:** `tenant_id` from
   context never body; wrong-tenant → **404 not 403**; vendor dual-scope +
   approved `tenant_vendors` when a vendor surface exists.
7. **Status labels** must use the README matrix vocabulary only:
   `Active` | `Implemented` | `Scaffolded` | `Planned` | `Deferred` —
   and must match what the folder actually contains (verify, don't copy
   stale matrix blindly).

---

## Precedence (read in this order)

1. `.specify/memory/constitution.md`
2. `AGENTS.md` / `CLAUDE.md` (conventions only — code still wins on facts)
3. `documentation/modules/_MODULE-TEMPLATE.md` — **required section order**
4. Current `documentation/modules/{DOC_SLUG}.md`
5. Related platform docs only if this module touches them:
   - `documentation/api-reference.md` (endpoint tables for this module)
   - `documentation/business-rules.md` (rules this module owns)
   - `documentation/database.md` (tables this module owns)
   - `documentation/dependency-map.md` (imports)
   - `documentation/multitenancy.md` (scoping claims)
   - `documentation/README.md` Module Status Matrix (status sync)
6. Spec pack if present: `specs/{SPEC}/spec.md` Clarifications first,
   then `data-model.md`, `contracts/`, `tasks.md` — treat Clarifications
   as authoritative over stale Outcome paragraphs; still verify against
   code.
7. Sibling gold-standard docs for depth/tone (do not copy content):
   - A recently audited Active module doc (e.g. `inventory.md`,
     `shipping.md`, `product.md`, `cart.md` — pick the closest domain)

---

## Inventory checklist (must complete before writing)

Walk `Modules/{MODULE}/` and produce a short audit notes block (keep in
the run report / chat; optional `documentation/modules/{DOC_SLUG}-AUDIT-NOTES.md`
only if human asks). Verify each item by reading files:

### A. Surfaces & routing
- [ ] `RouteServiceProvider` prefixes + middleware (`auth:*`,
      `permission:*` / `tenantPermission:*`,
      `ResolveVendorTenantMiddleware` if vendor)
- [ ] Every route file that exists: `admin-api.php`, `tenant-api.php`,
      `vendor-api.php` / `api.php` (user), expand `apiResource` /
      `Route::` into Method | Path | Name | Middleware | Controller@action
- [ ] Controllers present per surface; note stubs vs real logic

### B. Data layer
- [ ] Migrations: table names, FKs (`tenant_id`, `vendor_id`), uniques,
      indexes, money `DECIMAL`, soft-removal pattern vs SoftDeletes
- [ ] Models: fillable/casts/relations/filters/`modelFilter()`
- [ ] Factories / seeders (document existence, not every factory field)

### C. Domain layer
- [ ] Enums: backing type, cases + values, helper set presence,
      state machines / who may transition
- [ ] Contracts + ServiceProvider bindings (interface → concrete)
- [ ] Service public methods with purpose + important throws
- [ ] Repositories: concrete vs interface pattern as actually used
- [ ] Exceptions unique to this module
- [ ] Events / Listeners / Jobs / Notifications / Observers / Commands
- [ ] Scheduled tasks registered for this module

### D. HTTP layer
- [ ] Form Requests per surface; confirm `failedValidation()` override
- [ ] API Resources / Collections per surface; note PII redaction if any
- [ ] Filters (`Filters/*Filter.php`) and documented query params

### E. AuthZ
- [ ] `config/acl.php`, `tenant_acl.php`, `vendor_acl.php` — list keys
      exactly as in files
- [ ] Confirm middleware keys on routes match ACL keys (flag mismatches)

### F. Cross-module contracts
- [ ] Interfaces this module **implements for others** (consumer ports)
- [ ] Interfaces / services this module **calls** (with degrade/lazy
      patterns if present — e.g. `FeatureUnavailableException`)
- [ ] Important invariants recent audits hardened (idempotency, locks,
      signed quantities, etc.)

### G. Tests & ops (document existence only)
- [ ] Feature/Unit test files and what behavior they cover (do not run)
- [ ] Whether `phpunit.xml` registers `Modules/{MODULE}/tests`
- [ ] Postman: note if regeneration is needed; do **not** regenerate
      unless human asks

---

## Write targets (edit these)

### Primary (always)
1. `documentation/modules/{DOC_SLUG}.md`
   - Follow `_MODULE-TEMPLATE.md` section order (1–16).
   - Expand depth: do not leave sections as one-liners when code has
     rich behavior (state machines, reservation algorithms, PII rules,
     immutability, idempotency, degrade paths).
   - Prefer tables + short prose + mermaid for state machines.
   - Include a **"Implementation notes / deviations"** subsection when
     code differs from older specs (what shipped vs what was deferred).

### Secondary (only if this module owns the content — verify then patch)
2. `documentation/README.md` — Module Status Matrix row + short blurb
3. `documentation/api-reference.md` — this module's endpoint groups only
4. `documentation/business-rules.md` — rules this module enforces
5. `documentation/database.md` — tables/indexes this module owns
6. `documentation/dependency-map.md` — only if imports changed in reality
7. `documentation/ai-context.md` — only if this module is mislisted
8. Spec Clarifications / backlog note: if `{SPEC}` exists and docs now
   supersede a stale Outcome line, add a one-line pointer in the module
   doc's Related Docs / Implementation Status — do **not** rewrite the
   whole spec unless human asks

### Explicitly out of scope unless human asks
- `documentation/planning/**` (historical plans — do not rewrite to
  pretend they are current)
- `documentation/postman/**` regeneration
- `AGENTS.md` / constitution amendments
- Other modules' `documentation/modules/*.md`
- Application code under `Modules/`, `app/`, `routes/`, etc.

---

## Depth bar (what "more details" means)

For each **Active/Implemented** surface, the module doc must answer:

| Question | Source |
|---|---|
| Who can call what, with which permission key? | routes + ACL configs |
| How is tenant/vendor scoping applied? | middleware + service/repo queries |
| What tables/columns matter, including uniques & money? | migrations + models |
| What are the real enum values (int/string)? | `Enums/*.php` |
| What are the critical service methods and failure modes? | Services + Exceptions |
| What side effects fire (events/jobs)? | EventServiceProvider / Jobs |
| What must callers honor (idempotency, locks, 404 rules)? | service code + tests as documentation of intent |
| What is still stubbed / degraded / deferred? | empty route files, missing bindings, FeatureUnavailable paths |

If a section has nothing in code, write **"None in this module"** — do not
delete the section.

---

## Drift report (required output before/with the doc edit)

Produce a compact table:

| Area | Doc said | Code is | Action |
|---|---|---|---|
| Status banner | … | … | update / keep |
| Endpoints | … | … | add/remove/fix |
| ACL keys | … | … | … |
| Enums | … | … | … |
| Services | … | … | … |
| Events/Jobs | … | … | … |
| Cross-module contracts | … | … | … |

Then apply the doc edits. One focused docs commit + push per successful run
(see Scheduled run pipeline).

---

## Stop conditions (ask the human — do not guess)

- Module folder missing or name/`{DOC_SLUG}` mapping unclear
  (`return.md` ↔ `OrderReturn`, Branch inside Tenant, etc.)
- Two docs claim ownership of the same table/endpoint
- ACL keys on routes do not exist in ACL config (report; don't invent)
- Constitution/docs conflict on guards or tenant rules and you would need
  a constitution amendment
- Updating `api-reference.md` / `business-rules.md` would require guessing
  counts or rules owned by another module
- Dirty unrelated working tree, failed `pull --ff-only`, or push rejected
  without a safe ff recovery
- Any need for force-push or merging non-docs code changes

---

## Done criteria

- [ ] Pulled latest `{TARGET_BRANCH}` with `--ff-only` **before** edits
- [ ] `documentation/modules/{DOC_SLUG}.md` follows template order and
      reflects live routes, ACL, models, enums, services, events
- [ ] No invented endpoints/keys; planned items clearly marked
- [ ] Status banner + README matrix row agree with code reality
- [ ] Drift report produced; secondary docs patched only where this
      module owns the facts
- [ ] Cross-module contracts documented with verified FQCNs/methods
- [ ] Docs committed (or clean no-op reported); `plan.md` / `prompt.md`
      not in the commit; no tests/migrations/composer changes
- [ ] Pushed to `{REMOTE}/{TARGET_BRANCH}` (or stopped safely with reason)
- [ ] Short summary: what deepened, what was wrong, SHA, push status,
      what remains Planned/Deferred

---

## Suggested first actions

1. Confirm `{MODULE}` / `{DOC_SLUG}` / optional `{SPEC}` /
   `{TARGET_BRANCH}`=`master` / `{REMOTE}`=`origin`
2. Run pipeline step 1 (fetch → checkout → pull --ff-only → status)
3. Read constitution + `_MODULE-TEMPLATE.md` + current module doc
4. Inventory routes → ACL → migrations → enums → services → events
5. Write drift table; rewrite module doc; sync owned secondary docs
6. Commit docs only → pull --ff-only again → push → report

---

## Batch mode (optional — multi-module)

If human / scheduler says "sync all Active modules", process **one module
per run** (separate pull → edit → commit → push cycles). Order suggestion:

1. Foundation: Auth, Admin, Tenant, TenantAdmin, User, Vendor, VendorAdmin
2. Catalog: Category, Brand, Product, Tax, Currency, …
3. Commerce: Cart, Inventory, Shipping, Order, Payment, …
4. Support/content last

Never partially update 10 modules in one commit without a per-module drift
report — accuracy collapses. Prefer one commit (and one push) per module.

Scheduler tip: queue modules nightly/weekly; each job fills one
`{MODULE}`+`{DOC_SLUG}` and runs this full pipeline independently.

---

## How to run

### Manual (agent chat)
1. Fill `{MODULE}`, `{DOC_SLUG}`, optional `{SPEC}` at the top.
2. Point the agent at `@plan.md` and authorize: pull → docs sync →
   commit → push on `{TARGET_BRANCH}`.
3. For a full tree sync, use Batch mode — one module per run.

### Scheduled (automation)
1. Cron / CI / Cursor Automations / GitHub Action triggers this prompt
   with one module's placeholders filled.
2. Agent must complete the **Scheduled run pipeline** end-to-end.
3. On stop conditions or push failure: fail the job loudly; do not
   force-push or leave unpushed commits without reporting.
