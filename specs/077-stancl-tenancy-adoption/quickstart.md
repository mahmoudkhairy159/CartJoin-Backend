# Quickstart: Platform Tenancy Adoption

**Feature**: 077-stancl-tenancy-adoption · **Date**: 2026-08-08

Operational runbook. Read [research.md](./research.md) and [contracts/](./contracts/) first; the root artifact `stancl-tenancy-package-sage-plan.md` is the source-verified reference for package internals.

> **Repository policy**: tests are written but **never executed** without explicit human authorization. Every "verify" step below means *write and register the check*, then request authorization to run it.

---

## Phase 1 — Controlled installation (once)

Execute in order. Do **not** reorder; step 4 must precede any migration command.

```bash
# 1. Confirm none of the generated paths pre-exist
ls config/tenancy.php routes/tenant.php app/Providers/TenancyServiceProvider.php 2>/dev/null
ls database/migrations/2019_09_15_0000*_create_*_table.php 2>/dev/null
git status --short
```

```bash
# 2. Pin the constraint and refresh the lock hash
composer require "stancl/tenancy:^3.10" --no-update
composer update --lock
composer validate --no-check-publish
```

```bash
# 3. Run the supported installer exactly once
php artisan tenancy:install
```

```bash
# 4. Remove every multi-database artifact BEFORE any migration command
rm database/migrations/2019_09_15_000010_create_tenants_table.php
rm database/migrations/2019_09_15_000020_create_domains_table.php
rmdir database/migrations/tenant 2>/dev/null
rm routes/tenant.php
```

**5. Harden `config/tenancy.php`** — `bootstrappers => []` (empty, not merely database-free), `routes => false`, `id_generator => null`, `features => []`, `database.central_connection => env('DB_CONNECTION')`.

**6. Harden `app/Providers/TenancyServiceProvider.php`** — empty every database-lifecycle pipeline (`CreateDatabase`, `MigrateDatabase`, `SeedDatabase`, `DeleteDatabase`); keep only `BootstrapTenancy` and `RevertToCentralContext`; **delete `mapRoutes()` and `makeTenancyMiddlewareHighestPriority()`**.

**7. Register** the provider in `bootstrap/providers.php` after `AppServiceProvider`.

```bash
# 8. Verify the gate
php artisan optimize:clear
php artisan route:list --name=stancl          # must return nothing
php artisan tinker --execute="var_dump(config('tenancy.bootstrappers'), config('tenancy.routes'), config('tenancy.id_generator'));"
```

### Phase 1 exit gate

- [ ] `config('tenancy.bootstrappers') === []`
- [ ] `config('tenancy.routes') === false` and no `stancl.tenancy.asset` route
- [ ] `config('tenancy.id_generator') === null`
- [ ] Only `tenants` migration is the existing module-owned one; no `domains` migration
- [ ] No `routes/tenant.php`; provider has neither `mapRoutes()` nor the priority method
- [ ] `composer validate` passes
- [ ] **No migration command has been run**
- [ ] Live package surface measurably *smaller* than the Phase 0 snapshot

**Rollback**: remove the provider registration, delete `config/tenancy.php` and `app/Providers/TenancyServiceProvider.php`, restore `composer.json`/`composer.lock`, clear caches. Tenant data is never touched.

---

## Per-module adoption runbook

Repeat for each module, in dependency order. **One module per pull request.**

### Step 1 — Classify

Every model → `ROOT` / `T` / `T-FIN` / `T?` / `P→T` / `V` / `PIVOT` / `G` (see [data-model.md](./data-model.md) §3). Record the classification in the PR description. Only `T` and `T-FIN` get the trait.

### Step 2 — Pre-flight

- [ ] Constructors do no tenant-sensitive work (contract C-7)
- [ ] Vendor route group mounts workspace middleware, or is annotated intentional
- [ ] `tenant_id` is NOT NULL on every model about to receive the trait — if not, backfill first
- [ ] Raw-query paths inventoried

### Step 3 — Apply

- [ ] `BelongsToCurrentTenant` on `T`/`T-FIN` models
- [ ] Immutability guard on `T-FIN`
- [ ] Centralized repository predicate **retained**, reading `TenantContext::id()`
- [ ] Form Request `unique:` / `exists:` rules tenant-scoped
- [ ] Composite `(tenant_id, …)` indexes where the leading predicate now requires them
- [ ] Jobs classified and declaring their kind

### Step 4 — Verify (the fixed gate)

The ten checks in [contracts/model-scoping.md](./contracts/model-scoping.md) §7. Two are easy to get wrong:

- **Fixtures must be active-and-other-tenant.** An inactive fixture makes the test pass for the wrong reason (M-5).
- **Disable the global scope and re-run.** Cross-tenant reads must still be zero, proving the second layer is real (SC-016).

### Step 5 — Register and document

- [ ] New test paths added to `phpunit.xml` — suites are **not** auto-discovered (research F-06)
- [ ] `documentation/modules/<name>.md` updated
- [ ] Backlog row updated

**Rollback**: remove the trait from that module's models. The retained repository predicate means isolation degrades to the pre-adoption behavior, not to unscoped.

---

## Pilot: `Faqs`

First adopter. Exercises everything at minimum blast radius: four guards, three ACL configs, translations, `HasActiveScope`, and an existing partial-scoping pattern.

Specific to this module:

- `FaqRepository::toggleIsActive(int $id, ?int $tenantId = null)` takes a **nullable** tenant id — a live fail-open path. Fix during the pilot; it is the concrete thing the pilot exists to prove.
- `FaqRepository::findOneByIdForTenant()` is the centralized predicate to retain.
- Translations (`faq_translations`, `faq_category_translations`) are `P→T` — they get **no** trait.
- `User` and `Vendor` surfaces are the interesting cases: `user-api` resolves from claim, `vendor-api` from approved workspace.

---

## Octane gate (blocks production enablement)

Production runs Octane on RoadRunner. `Tenancy` is a container singleton with mutable state that survives between requests on a reused worker.

```php
// config/octane.php
'flush' => [
    Stancl\Tenancy\Tenancy::class,
],
```

Plus terminable `EndTenancyAfterResponse` calling `TenantContext::end()` unconditionally, including on the exception path.

**Non-waivable gate (REQ-077-040a)**: a same-worker test drives tenant A's request then tenant B's with no restart, including a request that throws, and asserts B sees none of A's context. Until it passes in a production-shaped environment, enforcement stays off in production.

---

## Common failure modes

| Symptom | Likely cause |
|---|---|
| Green isolation test that proves nothing | Inactive fixture, or `Queue::fake()` in a queue test |
| 500 instead of 404 on create | `TenantContextMissing` unmapped, or creating on `admin-api` with no context |
| Admin cross-tenant list returns nothing | Needs **both** `withoutTenancy()` and `withoutActiveScope()` (M-6) |
| `store` response suddenly includes a tenant object | `BelongsToTenant` pre-loads the relation on create (M-10) |
| Suspended tenant's jobs pile into `failed_jobs` | Package queue bootstrapper enabled — it must not be (D-04) |
| Ordering regression after adding priority array | Partial array copied; must be the full framework default plus the insertion |
| Cross-request tenant bleed under load | Missing `octane.flush` entry or non-terminable teardown |
