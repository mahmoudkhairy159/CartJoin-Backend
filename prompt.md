# Implement `054-tax-audit` (Tax Module — Audit Fixes)

## Goal

Implement the issued Tax **AUDIT** spec at `specs/054-tax-audit/` using
GitHub Spec Kit, then sync `documentation/modules/tax.md` and
`specs/SPEC-KIT-BACKLOG.md` so the rollout tracker reflects the work.

This is a **human-authorized `/speckit.implement` run** for one module audit.
Do **not** re-run `/speckit.specify`, `/speckit.clarify`, `/speckit.plan`,
`/speckit.tasks`, or `/speckit.taskstoissues`. Issues #803–#820 are already
cut; do not re-issue.

Tax's own CRUD stack (Model/Translation, Service/Repository, Filter,
Resources, four-guard controllers, ACL) is **mature and out of scope** —
do not refactor or "improve" it. This audit closes exactly two confirmed
defects at the Tax ↔ Pricing boundary, plus the documentation drift that
hid them:

1. **`taxes.code` global unique** → per-tenant `unique(['tenant_id', 'code'])`
2. **`Pricing\TaxStage` reaches into `Tax` model + queries nonexistent
   `taxes.tax_class_id`** → redirect rate lookup through Tax-owned
   `TaxResolverInterface`, and delete the dead class-specific path

**Before any code:** set `.specify/feature.json` to
`{"feature_directory":"specs/054-tax-audit"}` (it currently points at
`specs/052-refund`). Confirm / create branch `054-tax-audit`. The working
tree on `master` currently has **unrelated dirty files** (Order / Payment) —
see §Stop conditions; do not fold those into this branch.

**Read §Hard overrides, §Spec traps, and §Migration index trap before
writing any code.**

## Hard overrides (non-negotiable — supersede the spec/tasks where they conflict)

1. **NEVER run tests.** No `php artisan test`, `vendor/bin/phpunit`,
   `composer test`, or any filtered/single-file variant. A failing or missing
   test run is not a merge blocker. You **must still write** every test file
   in `tasks.md` (T004, T008, T010, T013) — but **do not execute them**.
   Quickstart scenarios and every "STOP and VALIDATE" / T015–T016 checkpoint
   become **code walkthroughs**, not test runs. Compensate by re-reading every
   assertion you write against the code it exercises.
2. **NEVER run migrations, queue workers, the scheduler, or any DB command.**
   No `php artisan migrate`, `module:migrate*`, `migrate:fresh`, `queue:work`,
   `schedule:run`, or seeders. You **may write** the uniqueness migration
   (T003); writing it is in scope, running it is not.
3. **NEVER implement repository interfaces.** No `TaxRepositoryInterface`,
   no new repository-interface bindings. `TaxResolverService` queries the
   `Tax` model directly (as `data-model.md` / T006 specify) — do not invent
   a repository layer for the resolver. Existing `TaxRepository` /
   `TaxServiceInterface` CRUD stack is untouched. `TaxResolverInterface`
   **is** required.
4. **Install no packages.** `composer.json` / `composer.lock` untouched.
5. **Do not commit `prompt.md`.** It is the instruction file for this session.
6. **Do not expand scope beyond Tax + one Pricing file.** The only authorized
   cross-module edit is
   `Modules/Pricing/App/Services/Stages/TaxStage.php` (+ its regression test
   under `Modules/Pricing/tests/Feature/`). Optionally annotate
   `products.tax_class_id` as dormant (T012 — product migration comment
   **or** `documentation/modules/product.md` / tax.md note). Do **not**:
   - Build `TaxClass` / tax zones / compound rates
   - Change Tax CRUD, ACL, routes, controllers, Form Requests, or Resources
   - Change `TaxStage`'s exclusive/inclusive tax-mode math — only rate
     *sourcing*
   - Touch `config('pricing.tenant_tax_mode')` sourcing
   - Re-fix `ResolvesTenantContext` (already fixed in `047-shipping-audit`)
   - Touch unrelated dirty Order / Payment work on the tree
7. **Hard-bind `TaxResolverInterface`, do not lazy-port it.** Tax is a real,
   stable producer. Pricing resolves the interface from the container
   directly (same pattern as Shipping's `CarrierInterface`). Do **not** wrap
   it in `FeatureUnavailableException` / try-catch degrade — that pattern is
   for unbuilt producers only (research.md R3).
8. **Resolver signature is tenant-only.**
   `resolveRate(int $tenantId): ?string` — **no** `$taxClassId` parameter,
   not even an ignored one (research.md R4 / Clarifications).
9. **Money / rates stay string/`bcmath`.** Return `(string) $tax->rate`
   exactly as `TaxStage` does today. Do **not** divide by 100, reformat, or
   cast through float. General-rate path must stay byte-identical for tenants
   with no `tax_class_id` products.
10. **No partial indexes. Ever.** Plain `unique()` / `dropUnique()` /
    `dropIndex()` / `index()` only. Every migration needs a working `down()`.
11. **Migration path casing.** Live Tax migrations live under
    `Modules/Tax/Database/migrations/` (capital `D`). Plan/tasks write
    `database/` lowercase — **use the live capital-`D` path**.
12. **If any spec artifact under §Precedence #4 is missing, STOP and ask.**
    Do not infer its contents or skip the gate silently.
13. **Commit policy.** Stage all in-scope changes on `054-tax-audit` but DO
    NOT commit `prompt.md`. Do not push or open a PR unless the human asks.

## Precedence & memory (read first)

1. `.specify/memory/constitution.md` — supersedes every other doc. Especially
   Principle I (per-tenant uniqueness — REQ-054-001), II (producer owns
   cross-module contracts — REQ-054-002/003), V (additive migration +
   working `down()`), VII (tests written from day one, not run here).
2. `.specify/memory/{tech-stack,project,product}.md`
3. `AGENTS.md` + `CLAUDE.md`
4. Spec pack, in order:
   - `specs/054-tax-audit/spec.md` (**Clarifications Session 2026-07-10** —
     choose (B): remove class-specific lookup; do not build TaxClass)
   - `specs/054-tax-audit/plan.md`
   - `specs/054-tax-audit/research.md` (R1–R5)
   - `specs/054-tax-audit/data-model.md`
   - `specs/054-tax-audit/contracts/api-contracts.md` (internal contract only —
     no HTTP surface change)
   - `specs/054-tax-audit/tasks.md` (execution order)
   - `specs/054-tax-audit/quickstart.md` (walkthrough, not executed)
   - `specs/054-tax-audit/checklists/requirements.md`
5. Module / platform docs:
   - `documentation/modules/tax.md` (stale "Future: TaxCalculationService"
     framing — T017)
   - `documentation/modules/product.md` (optional T012 note on dormant
     `tax_class_id`)
   - `documentation/multitenancy.md`, `documentation/business-rules.md`
6. Live precedents / ground truth (read before writing):
   - **`Modules/Pricing/App/Services/Stages/TaxStage.php`** — the defective
     consumer (direct `Tax` import, `tax_class_id` query, `taxClassIdFor()`).
     Keep exclusive/inclusive math; rewrite only rate sourcing.
   - **`Modules/Tax/Database/migrations/2026_06_20_290300_create_taxes_table.php`**
     — current indexes (see §Migration index trap).
   - **`Modules/Tax/App/Providers/TaxServiceProvider.php`** — bind the new
     interface next to existing `TaxServiceInterface` binding.
   - Shipping `CarrierInterface` (producer-owns-contract pattern to mirror).

Confirm pinned PHP / Laravel / package versions from `composer.json` /
`composer.lock` before relying on framework behavior.

## Spec traps (facts that are wrong or stale — do not follow blindly)

| Trap | Truth |
|---|---|
| Plan/tasks path `Modules/Tax/database/migrations/` | Live casing is `Modules/Tax/Database/migrations/` |
| `data-model.md` / T003 say only "drop global unique, add composite unique" | Live schema **also** has a non-unique `index(['tenant_id', 'code'])` — see §Migration index trap |
| Spec Overview wording "implemented by `TaxService` or a small dedicated resolver" | Plan + tasks mandate dedicated **`TaxResolverService`** — do not bolt this onto `TaxService` |
| Build a minimal `TaxClass` so the lookup works | Clarifications chose **(B) remove** the path; tax-class is a future feature |
| Lazy-resolve / `FeatureUnavailableException` for Tax | Wrong pattern — Tax is real; hard-bind the interface |
| Keep `$taxClassId` on the interface "for forward compat" | Rejected in research.md R4 — omit it |
| `tasks.md` T018 "update backlog to `issued`" | Already `issued` (#803–#820). After implementation, update the row to reflect **implemented** work + deviations — do not re-issue |
| `.specify/feature.json` points at `specs/052-refund` | Switch to `specs/054-tax-audit` at session start |
| `phpunit.xml` already has a Tax suite | **Absent.** T002 must add `<testsuite name="Tax"><directory>Modules/Tax/tests</directory></testsuite>` |
| Touch Tax CRUD / ACL / routes because "we're in the Tax module" | Out of scope — CRUD confirmed sound |
| Change exclusive/inclusive math while "in TaxStage anyway" | Out of scope — rate sourcing only |
| Run quickstart curls / `php artisan test` (T015–T016) | Walk through assertions in code instead (hard overrides #1/#2) |

## Migration index trap (resolve BEFORE writing T003)

Live `create_taxes_table` declares **both**:

```php
$table->string('code', 50)->unique();           // → taxes_code_unique
$table->index(['tenant_id', 'code']);           // → taxes_tenant_id_code_index
```

A naive `dropUnique(['code']); unique(['tenant_id', 'code']);` leaves a
redundant non-unique composite index and can collide with MySQL/SQLite
index naming when the unique composite shares the same column pair.

**Required `up()` shape:**

1. `dropUnique(['code'])` (or drop by the actual index name if driver needs it)
2. `dropIndex(['tenant_id', 'code'])` — drop the **non-unique** composite
3. `unique(['tenant_id', 'code'])` — the new constraint

**Required `down()` shape (reverse order):**

1. `dropUnique(['tenant_id', 'code'])`
2. `unique('code')` — restore global unique
3. `index(['tenant_id', 'code'])` — restore the non-unique composite

Do **not** use partial / filtered unique indexes. If `dropUnique` /
`dropIndex` fail on SQLite vs MySQL naming differences, name the indexes
explicitly in both `up()` and `down()` rather than guessing — but **do not
run** the migration to discover names; read Laravel's default naming from
the create migration and match sibling migrations in the repo. Laravel's
convention: `{table}_{cols_joined_by_underscore}_{type}`
(e.g. `taxes_tenant_id_code_unique`, `taxes_code_unique`,
`taxes_tenant_id_code_index`). Verify by reading the create migration's
column order, never by querying the DB.

## Requirement map → tasks

| REQ | Intent | Primary tasks |
|---|---|---|
| REQ-054-001 | Per-tenant `taxes.code` uniqueness | T003–T004 |
| REQ-054-002 | `TaxResolverInterface::resolveRate(int $tenantId): ?string` | T005–T008 |
| REQ-054-003 | `TaxStage` consumes the interface; no direct `Tax` model import | T009–T010 |
| REQ-054-004 | Delete `taxClassIdFor()` + class-specific query path; document dormant column | T011–T013 |

Execution order (matches `tasks.md` — US1 can parallel US2 early work):

1. **Setup** — T001 (branch / clean tree), T002 (`phpunit.xml` Tax suite)
2. **US1 uniqueness** — T003 migration (see index trap), T004 test (write only)
3. **US2 contract** — T005 interface → T006 `TaxResolverService` → T007
   provider bind → T008 test (write only)
4. **US3 consumer** — T009 rewrite `TaxStage` rate sourcing through the
   interface (still has class branch until next step) → T010 regression test
5. **US4 remove dead path** — T011 delete `taxClassIdFor()` + class branch
   entirely (and stop reading `products.tax_class_id` for `withSource`
   metadata — pass `null` or omit the key; do not keep the Product query
   just for telemetry) → T012 dormant-column note → T013 regression case
   (non-null `tax_class_id` no longer crashes)
6. **Polish** — T014 Pint on touched files; T015–T016 as **walkthroughs**
   (do not run); T017 fix `documentation/modules/tax.md`; T018 reinterpreted
   as backlog → implemented + deviations

Mark each task `[X]` in `specs/054-tax-audit/tasks.md` as you finish it.

## Architecture checklist (must match)

- Flow for rate resolution:
  `TaxStage → TaxResolverInterface → TaxResolverService → Tax model`
- Pricing depends on **`Modules\Tax\App\Contracts\TaxResolverInterface` only**
  — zero `use Modules\Tax\App\Models\Tax` left in `TaxStage.php`
- Bind in `TaxServiceProvider::registerServices()` next to the existing
  `TaxServiceInterface` bind
- Selection logic (preserve exactly):
  `Tax::query()->where('tenant_id', $tenantId)->where('is_active', true)
    ->orderByDesc('id')->first()` then `(string) $tax->rate` or `null`
- Zero-rate / null handling in `TaxStage` stays as-is (`bccomp($rate, '0', 4)`)
- No new routes, guards, ACL keys, Form Requests, or API Resources
- Register `Modules/Tax/tests` in `phpunit.xml` (T002)
- Strict types on every new PHP file

## `TaxStage` rewrite — required end state

After T009+T011, `TaxStage` should look conceptually like:

```
__invoke(quote, ctx):
  taxMode = config('pricing.tenant_tax_mode', 'exclusive')
  rate = app(TaxResolverInterface::class)->resolveRate(ctx->tenantId)
  // exclusive/inclusive math UNCHANGED
  // withSource metadata: no product tax_class_id lookup
```

Deleted entirely:
- `use Modules\Tax\App\Models\Tax;`
- private `resolveRate(PriceContext, ?int $taxClassId)` that queried `Tax`
- private `taxClassIdFor(int $variantId)` (and its `Product` /
  `ProductVariant` imports **if** nothing else in the file needs them)

Constructor injection of `TaxResolverInterface` is fine; so is
`app(TaxResolverInterface::class)` — match sibling Pricing stage style if
one already injects contracts.

## Stop conditions (ask the human — do not guess)

- Any file under §Precedence #4 (spec pack) or the live-precedent list is
  missing or unreadable when first opened — stop and ask; do not infer.
- Working tree has unrelated dirty files (currently Order / Payment on
  `master`) and you cannot create a clean `054-tax-audit` branch without
  mixing them — stop and ask how to isolate
- Dropping / renaming the live indexes for T003 is ambiguous across
  MySQL vs SQLite and no sibling migration precedent is clear
- `TaxStage` exclusive/inclusive math appears wrong for percentage-style
  rates (migration comment says "percentage e.g. 15.0000" while math
  multiplies `gross × rate` directly) — **report it; do not "fix" it**
  in this audit (hard override #6: math out of scope)
- Any task seems to require building `TaxClass`, changing Tax CRUD, or
  editing modules other than Tax / Pricing's `TaxStage` (+ its test)
- `checklists/requirements.md` shows incomplete items — stop and report

## Done criteria

- T001–T017 complete; T018 reinterpreted as backlog note (not re-issue);
  `tasks.md` boxes checked
- One new migration under `Modules/Tax/Database/migrations/` fixing code
  uniqueness per tenant (with correct drop of the redundant non-unique
  composite index + working `down()`)
- `TaxResolverInterface` + `TaxResolverService` bound in `TaxServiceProvider`
- `TaxStage` has **no** reference to `Modules\Tax\App\Models\Tax` and **no**
  query against `tax_class_id`; exclusive/inclusive math unchanged
- Written (unrun) tests: `TaxCodeUniquenessTest`, `TaxResolverTest`,
  `TaxStageRegressionTest` (no direct Tax model ref + non-null
  `tax_class_id` no longer errors + general-rate math byte-identical)
- `phpunit.xml` includes the Tax testsuite
- `documentation/modules/tax.md` no longer claims checkout tax calculation
  is unbuilt "Future" work — documents live `TaxStage` →
  `TaxResolverInterface` path
- `specs/SPEC-KIT-BACKLOG.md` Tax row updated with what shipped + deviations
  (index trap handling; Postman N/A; tests written not run; migration not run)
- `prompt.md` uncommitted
- No test runs, no migrate runs, no composer changes, no Tax CRUD edits

## Suggested first actions

1. Update `.specify/feature.json` → `specs/054-tax-audit`
2. `git status`; create branch `054-tax-audit` from a clean base — **stop if
   unrelated dirty files cannot be isolated**
3. Read live `TaxStage.php` end-to-end and the create-taxes migration indexes
4. Execute T001–T002, then T003 (migration index trap), then US2→US3→US4
5. Walk through quickstart scenarios in code; Pint touched files; update
   docs + backlog
