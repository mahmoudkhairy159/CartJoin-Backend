# Implementation Plan: Cms Module — Implementation

**Branch**: `043-cms` | **Date**: 2026-07-08 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/043-cms/spec.md`

## Summary

Cms has real models/migrations/filters but zero business logic. This plan builds the full Controller→Service→Repository→Model stack across Admin (moderation)/Tenant (CRUD)/public (guest reads) surfaces, resolves the draft/published/archived lifecycle without revision history, corrects the public-read surface's guard (currently wrongly `auth:user-api`), adds ACL configs, and establishes baseline test coverage.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change)

**Primary Dependencies**: `nwidart/laravel-modules`, `prettus/laravel-repository`, `tucker-eric/eloquentfilter`, `astrotomic/laravel-translatable` — all already present, no new dependency.

**Storage**: MySQL/MariaDB. No new migrations expected — all 8 tables already exist matching the documented schema; verify during Phase 1 whether a `status` enum column already exists on `cms_pages` for the draft/published/archived lifecycle (likely already present, per `documentation/modules/cms.md`).

**Testing**: PHPUnit feature tests under `Modules/Cms/tests/Feature`, registered in `phpunit.xml`.

**Target Platform**: Existing Laravel API; the public-read surface must resolve tenant context from domain/subdomain rather than `auth:user-api`, mirroring `Modules/Product`'s guest-access pattern (per spec 037's cited precedent).

**Performance Goals**: Content-block key lookups and navigation-menu rendering are expected to be high-frequency (loaded on most storefront pages) — cache-friendly design (e.g. cacheable by tenant+locale+key) should be considered during planning, though caching itself may be deferred to a follow-up if out of MVP scope.

**Constraints**: No cross-module checkout gate; no platform-template-inheritance system (per Clarifications).

**Scale/Scope**: New module logic, 7 requirements, 0 new migrations (pending Phase 1 verification), 3 new controllers × entity groups (Page, ContentBlock, NavigationMenu).

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** — Every entity carries `tenant_id`; public reads resolve tenant via domain/subdomain, never a spoofable body/header value from an unauthenticated guest.
- **Principle II (Module-First Architecture)** — Full Service/Repository layer built from scratch, no shortcuts.
- **Principle III (Convention Over Invention)** — Single current-row draft/publish (Product's pattern), plain-text `content` field — both explicitly chosen over more complex alternatives per Clarifications.
- **Principle IV (Layered Guards and RBAC)** — REQ-043-006 ships `acl.php`/`tenant_acl.php` from the start; public surface is correctly guard-free (not `vendor_acl.php`-gated, since there's no vendor surface).
- **Principle V (Migration Discipline)** — No new migrations expected; if Phase 1 finds a genuine gap (e.g. missing `status` column), it will be additive with a correct `down()`.
- **Principle VI (API Surface Consistency)** — Routes follow `api/{admin,tenant,user}/v1/cms/...` and `<surface>-api.cms-pages.<action>` naming from the start; the public read surface uses the `user-api` URL prefix without the `auth:user-api` guard (matching Product's precedent).
- **Principle VII (Observability and Testability)** — REQ-043-007 builds test coverage in from day one.

No violations requiring Complexity Tracking justification.

## Project Structure

### Documentation (this feature)

```text
specs/043-cms/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
└── tasks.md   # /speckit.tasks — not created here
```

### Source Code (repository root)

```text
Modules/Cms/
├── App/
│   ├── Contracts/{CmsPageServiceInterface,CmsPageRepositoryInterface,ContentBlockServiceInterface,NavigationMenuServiceInterface}.php   # NEW
│   ├── Services/{CmsPageService,ContentBlockService,NavigationMenuService}.php   # NEW
│   ├── Repositories/{CmsPageRepository,ContentBlockRepository,NavigationMenuRepository}.php   # NEW
│   ├── Enums/CmsPageStatus.php   # NEW (verify against existing migration first)
│   ├── Http/
│   │   ├── Controllers/{Admin,Tenant}/{CmsPageController,ContentBlockController,NavigationMenuController}.php   # NEW
│   │   ├── Controllers/User/CmsController.php   # REWRITTEN — real API controller, guard removed (REQ-043-004)
│   │   ├── Requests/{Admin,Tenant}/{CmsPage,ContentBlock,NavigationMenu}/{Store,Update}*Request.php   # NEW
│   │   └── Resources/{Admin,Tenant,User}/...   # NEW — {Entity}Resource/Base{Entity}Resource/{Entity}Collection pattern
│   └── Providers/CmsServiceProvider.php   # MODIFIED — bind interfaces, registerConfig()
├── config/{acl.php,tenant_acl.php}   # NEW — REQ-043-006
└── tests/Feature/   # NEW
```

**Structure Decision**: Standard module-scaffold shape mirroring every other IMPLEMENT module this rollout (Settings, Search, Coupon), plus rewriting the existing stub `User/CmsController.php` into a real, guard-free public API controller.

## Complexity Tracking

*No Constitution Check violations requiring justification.*
