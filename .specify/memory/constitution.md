# Laravel Multitenancy E-Commerce Constitution

<!--
Sync Impact Report
- Version change: 1.2.0 → 1.2.1
- Modified sections: Development Workflow — full agent pipeline through
  `/speckit.taskstoissues`; `/speckit.implement` and `/speckit.converge` marked
  explicitly requested only; agents may run them for a named module when the user
  deliberately requests it; added `/speckit.clarify` and module AUDIT vs IMPLEMENT spec types.
- Templates requiring updates:
  - .specify/templates/plan-template.md ✅ (constitution check references align)
  - .specify/templates/spec-template.md ✅ (AUDIT/IMPLEMENT sections added)
  - .specify/templates/tasks-template.md ✅ (task categories map to principles below)
  - .specify/memory/{project,product,tech-stack}.md ✅ (synced 2026-07-07)
- Follow-up TODOs: none

Previous amendment (1.0.0 → 1.1.0): Vendor Admin guard (`vendor-api`) live;
vendor_acl.php and dual-scoping required for vendor surfaces.
-->

## Core Principles

### I. Tenant Isolation Is Non-Negotiable

Every tenant-owned record MUST be scoped to exactly one tenant and invisible to every
other tenant, with one exception: vendor-owned data, which is dual-scoped (vendor
identity AND active tenant). This is the platform's central security invariant.

- The `tenant_id` MUST be derived from the resolved tenant context (authenticated
  admin/user claim, domain, subdomain, or validated `X-Tenant-ID` header) — NEVER
  from the request body.
- Requesting a resource that belongs to another tenant returns **404 (not found)**,
  never 403, to prevent tenant-existence enumeration.
- Unique business identifiers (slugs, SKUs, coupon codes) MUST be unique per tenant,
  not globally.
- The roadmap calls for a `BelongsToTenant` trait / global tenant scope
  (`stancl/tenancy` single-DB mode) to enforce scoping automatically. Until that is
  in place, manual `tenant_id` filtering in controllers and repositories is the
  interim rule — but every new module MUST be written so it can adopt the global
  scope without a rewrite.

### II. Module-First Architecture

Every feature MUST live inside a `nwidart/laravel-modules` module under `Modules/`.
No business logic is added to the root `app/` directory except shared traits,
the API response trait, and framework-level helpers.

- Each module follows the established layering:
  `Controller → ServiceInterface → Service → Repository → Model`.
- Controllers MUST delegate only to a Service interface, never directly to a
  Repository or Model.
- Service interfaces MUST be bound to implementations in the module's
  ServiceProvider via `$this->app->bind(...)`.
- Repositories MUST extend `Prettus\Repository\Eloquent\BaseRepository`.

### III. Convention Over Invention

Reuse the established patterns rather than introducing new ones. A module is
"done right" when it looks like the existing modules (Core, User, Admin, Tenant).

- API responses MUST use `App\Traits\ApiResponseTrait`
  (`successResponse` / `errorResponse` / `messageResponse`) with the
  `{data, success, statusCode, message}` envelope.
- Form Requests MUST override `failedValidation()` to throw an
  `HttpResponseException` returning `{errors, message, statusCode:422}`.
- API Resources MUST be organized as
  `resources/{Admin,Tenant,Api}/<Entity>/{EntityResource,EntityCollection}.php`.
- Filtering MUST use `tucker-eric/eloquentfilter` with a model `modelFilter()`
  method and a `Filters/<Entity>Filter.php` class.
- Translatable content MUST use `astrotomic/laravel-translatable`.

### IV. Layered Guards and RBAC

Authentication uses four JWT guards; authorization uses a custom per-module ACL.
No endpoint ships without a guard AND a permission check.

- Guards (all JWT, `php-open-source-saver/jwt-auth`):
  `admin-api` (Platform Admins), `tenant-api` (Tenant Admins),
  `vendor-api` (Vendor Admins), `user-api` (Users).
- Permission enforcement: `permission:<key>` middleware for admin routes,
  `tenantPermission:<key>` middleware for tenant routes.
- Every module MUST ship `config/acl.php` (admin keys) and `config/tenant_acl.php`
  (tenant keys) defining its permission catalog (e.g. `users.show`,
  `users.create`). Modules exposing a vendor surface MUST also ship
  `config/vendor_acl.php` (vendor keys).
- The Vendor Admin guard (`vendor-api`) authenticates the `VendorAdmin` model —
  a separate table from `User` and `TenantAdmin`. Every vendor-facing request
  MUST be dual-scoped: `vendor_id = auth.vendor_id AND tenant_id = current
  tenant workspace`, with the tenant–vendor link `approved` in `tenant_vendors`.

### V. Migration Discipline

Schema changes MUST be additive, reversible, and module-scoped.

- Migrations live under `Modules/<Module>/Database/migrations/`, named
  `<timestamp>_<create|add>_<desc>_table.php`.
- Tenant-owned tables MUST declare
  `foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete()`.
- Shared columns are conventional: `$table->id()`, `created_by` / `updated_by`
  (polymorphic on tenant models via `TracksUserActionsTrait`), `$table->timestamps()`,
  `status` (tinyInteger default 1, governed by `ActiveScope`).
- Soft deletes are NOT the global default; the `User` pattern of a nullable
  `deleted_by_user_at` timestamp is the preferred "soft removal" approach for
  actor records. Use Laravel soft deletes only when genuinely required.
- Every migration MUST have a matching `down()` that reverses it.

### VI. API Surface Consistency

All external endpoints follow one URL and naming convention.

- URL prefix per surface: `api/admin/v1/...`, `api/tenant/v1/...`, `api/user/v1/...`.
- Route names are double-dot namespaced: `<surface>-api.<entity>.<action>`
  (e.g. `tenant-api.users.store`).
- Each module's `RouteServiceProvider` registers its three route groups
  (admin, tenant, api) with the correct guard middleware and namespace.

### VII. Observability and Testability

New code MUST be testable and observable from day one, even though the test suite
is currently empty.

- Every public service method SHOULD be coverable by a feature test that hits the
  real endpoint through the guard + permission middleware.
- Tests use PHPUnit (the `php artisan test` runner). Pest is NOT installed.
- Long-running work (exports, imports, webhook retries, search reindex) MUST go
  through a queued Job, not run synchronously in a request.
- Scheduled jobs (expirations, snapshots, sitemaps) MUST be registered and
  documented in the module's roadmap entry.

## Tenant Isolation Mandate

This section reinforces Principle I because it is the most common way the
platform fails. The spec for Feature 001 (Platform Multitenancy) declares that
`tenant_id` is "automatically applied as a filter on all data queries." The
current codebase enforces this **manually**. Any plan that touches tenant-owned
data MUST close this gap — either by adding the `BelongsToTenant` global scope,
or by proving the manual scoping is exhaustive. Plans that ignore this are
INVALID and must be sent back to research.

## Development Workflow

1. **Spec first.** No code is written until a spec exists in `specs/NNN-*/spec.md`
   and has passed the `/speckit.checklist` quality gate (or `/speckit.clarify` for
   unresolved ambiguities).
2. **Clarify before planning.** `/speckit.clarify` resolves ambiguities and records
   answers in the spec's Clarifications section. Skip only when the spec is fully
   unambiguous (document why).
3. **Plan before tasks.** `/speckit.plan` produces `plan.md`, `data-model.md`,
   `contracts/`, `research.md`, and `quickstart.md`. Tasks cannot be generated
   without an approved plan that passes the Constitution Check gate.
4. **Tasks are atomic.** `/speckit.tasks` breaks the plan into ordered, independently
   verifiable tasks. Each task maps to one commit-sized unit of work.
5. **Issues from tasks.** `/speckit.taskstoissues` creates GitHub issues from the
   task list. This is the **end of the agent pipeline** for routine module work.
6. **Implement deliberately.** `/speckit.implement` is run per named module after
   reviewing the spec, plan, tasks, and issued GitHub issues. An agent may run it
   only when the user explicitly requests that module's implementation; agents do
   NOT run it as part of the default spec-kit rollout.
7. **Converge deliberately.** `/speckit.converge` is run after implementation. An
   agent may run it only when the user explicitly requests convergence for a named
   module; agents do NOT run it routinely.
8. **Branch per feature.** Each spec gets its own branch via
   `create-new-feature.sh` / `.specify/feature.json`.
9. **Rollout tracker.** `specs/SPEC-KIT-BACKLOG.md` tracks every module's bucket
   (AUDIT vs IMPLEMENT), dependency tier, spec slug, and pipeline stage.

### Spec types

- **AUDIT** — module has real code; spec audits against `documentation/` and this
  constitution, then plans refactors to close gaps without regressing correct behavior.
- **IMPLEMENT** — module is scaffolded or missing; spec is written from
  `documentation/` and reference implementations (e.g. `Pricing`, `Cart`, `Shipping`).

## Governance

- This constitution supersedes all other development guidance in the repository.
  Where `documentation/*.md` conflicts with this file, this file wins.
- Amendments require: (a) the change written here, (b) a semantic-version bump,
  (c) propagation to any dependent template (`plan-template.md`, `tasks-template.md`),
  (d) a commit message following `docs: amend constitution to vX.Y.Z (...)`.
- Versioning: MAJOR for principle removal/redefinition, MINOR for new principle
  or material expansion, PATCH for clarification/wording.
- Compliance is checked at two gates: the Constitution Check section of every
  `plan.md`, and the plan review before `/speckit.tasks`. Plans that violate a
  NON-NEGOTIABLE principle (I, II, IV) are rejected.
- For runtime development guidance beyond governance, consult
  `documentation/feature-development-guide.md` and `documentation/architecture.md`.

**Version**: 1.2.1 | **Ratified**: 2026-06-20 | **Last Amended**: 2026-08-05
