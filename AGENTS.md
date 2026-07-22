# AGENTS.md

This file orients any AI coding agent working in this repository. It is the
single entry point — read it first.

## What this project is

A **multitenant e-commerce marketplace platform** built as a Laravel 12 modular
monolith (`nwidart/laravel-modules`) on a single shared database. Multiple
businesses (tenants) operate isolated storefronts; vendors are global
organizations approved onto one or more tenants.

## How we work: Spec-Driven Development (spec-kit)

This repo uses [GitHub Spec Kit](https://github.com/github/spec-kit). Do NOT
write feature code directly — follow the spec workflow.

**Workflow per feature:**

```
/speckit.constitution  →  /speckit.specify  →  /speckit.clarify  →  /speckit.plan  →  /speckit.tasks  →  /speckit.taskstoissues
```

`/speckit.implement` and `/speckit.converge` are deliberate, human-run,
per-module steps — outside the agent's default loop. The agent never runs
them as part of routine module work.

1. **Specs** live in `specs/NNN-<slug>/spec.md`. `specs/SPEC-KIT-BACKLOG.md`
   tracks which module is in which pipeline stage across the full rollout.
2. The **active feature** is tracked in `.specify/feature.json`.
3. Slash commands live in `.claude/commands/speckit.*.md` (Claude) and
   `.opencode/command/speckit.*.md` (opencode).

### Memory layer (READ THESE BEFORE PLANNING)

Every `/speckit.*` command reads `.specify/memory/`. You must too:

- [`constitution.md`](.specify/memory/constitution.md) — the 7 non-negotiable
  principles. Plans violating Principles I, II, or IV are INVALID.
- [`tech-stack.md`](.specify/memory/tech-stack.md) — Laravel 12, JWT guards,
  prettus repositories, eloquentfilter, etc.
- [`project.md`](.specify/memory/project.md) — directory layout, module
  conventions, known gaps.
- [`product.md`](.specify/memory/product.md) — actors, core invariants, roadmap.

## Critical constraints (do not violate)

- **Tenant isolation is absolute.** `tenant_id` comes from resolved context,
  never the request body. Wrong-tenant requests return **404, not 403**.
  Uniques (slug, SKU, coupon) are per-tenant, not global.
- **There is NO global tenant scope yet.** Scoping is manual today. Feature 001
  exists to install `stancl/tenancy` + `BelongsToTenant`. Until then, every
  tenant query must be explicitly `where('tenant_id', ...)`.
- **Follow existing module conventions.** New code goes in `Modules/<Name>/`
  with `Controller → ServiceInterface → Service → Repository → Model` layering.
  Use `ApiResponseTrait`, Form Requests, API Resources, eloquentfilter.
- **No `app/` business logic.** Shared traits and framework helpers only.
- **Four JWT guards:** `admin-api`, `tenant-api`, `vendor-api`, `user-api`.
  RBAC is custom (config-driven `acl.php` / `tenant_acl.php` / `vendor_acl.php`
  per module), NOT spatie. Vendor-facing requests are dual-scoped
  (`vendor_id` + `tenant_id`).

## Useful commands

```bash
composer install
php artisan key:generate
php artisan module:migrate-fresh-ordered 
php artisan migrate --seed
php artisan test              # PHPUnit (NOT Pest)
./vendor/bin/pint             # code style
composer dev                  # server + queue + logs + vite (local)

# spec-kit
bash .specify/scripts/bash/setup-plan.sh --json   # see active feature paths
specify version                                    # CLI + template version
specify check                                      # tool availability
```

## Key reference docs

- `documentation/ecommerce-roadmap.md` — the 14-phase build order.
- `documentation/architecture.md` — system architecture.
- `documentation/feature-development-guide.md` — how to build a module.
- `documentation/business-requirements/*.md` — per-actor needs.
- `documentation/diagrams/` — architecture, ERD, module deps, request/tenant flow.

## Active feature

Currently: `specs/022-core-audit` (Core module compliance audit — review existing
implementation against `documentation/` and the constitution, then plan refactors).

See `specs/SPEC-KIT-BACKLOG.md` for the full repo-wide spec-kit rollout
tracker — every module's bucket (audit/implement), dependency tier, spec
slug, and pipeline stage.

<!-- SPECKIT START -->
For additional context about technologies to be used, project structure,
shell commands, and other important information, read the current plan:
`specs/062-core-vendor-surface/plan.md` (with `research.md`, `data-model.md`,
`contracts/`, `quickstart.md`, and `tasks.md` once generated).
<!-- SPECKIT END -->
