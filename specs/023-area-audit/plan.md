# Implementation Plan: Area Module — Compliance Audit

**Branch**: `023-area-audit` | **Date**: 2026-07-07 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/023-area-audit/spec.md`

## Summary

Area's Controller→Service→Repository→Model layering is already fully compliant for Country/State/City. This plan fixes one confirmed data-integrity bug (Cities migration's `down()` targets the wrong table) and closes two constitutional ACL gaps (missing `tenant_acl.php`/`vendor_acl.php` despite live Tenant/Vendor guards, and a registered-but-missing `countries.export` permission). An optional repository-interface hardening (REQ-023-005) is included as lower priority. No new entities, no `up()` schema changes, no behavior change to any working endpoint.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change)

**Primary Dependencies**: `nwidart/laravel-modules`, `prettus/laravel-repository`, `astrotomic/laravel-translatable`, `tucker-eric/eloquentfilter`, `maatwebsite/excel` — all already in use, no new dependency.

**Storage**: MySQL/MariaDB via existing Area migrations (`countries`, `states`, `cities`, plus translation tables) — no `up()` schema change, only a `down()` correction.

**Testing**: PHPUnit feature tests, including a rollback test for the corrected migration.

**Target Platform**: Existing Laravel API (admin/tenant/vendor/user surfaces).

**Project Type**: Web service module (`Modules/Area`).

**Performance Goals**: No change.

**Constraints**: Zero behavior regression for any already-working endpoint; REQ-023-002/003 must not add new middleware to existing Tenant/Vendor routes (structural compliance only, per Clarifications).

**Scale/Scope**: Single module, 5 requirements (4 required + 1 optional hardening), no new entities.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** — PASS. Area's entities are intentionally platform-wide; nothing in this plan touches tenant scoping.
- **Principle II (Module-First Architecture)** — PASS. REQ-023-005 is exactly this principle's Repository layer being tightened further; no violation exists today serious enough to block, hence it's optional/lower priority rather than a hard gate failure.
- **Principle III (Convention Over Invention)** — PASS. No new patterns; ACL file format for `tenant_acl.php`/`vendor_acl.php` mirrors `acl.php` exactly, as done by every other tenant/vendor-facing module.
- **Principle IV (Layered Guards and RBAC)** — PASS, and this plan is what closes the gap: "every module MUST ship config/acl.php AND config/tenant_acl.php; modules exposing a vendor surface MUST also ship config/vendor_acl.php" — Area currently ships only `acl.php`. REQ-023-002/003 close this.
- **Principle V (Migration Discipline)** — PASS, and this plan is what closes the gap: "every migration MUST have a matching down() that reverses it" — the Cities migration's `down()` currently does not. REQ-023-001 closes this.
- **Principle VI (API Surface Consistency)** — PASS. No route/name changes.
- **Principle VII (Observability and Testability)** — PASS. A migrate-rollback test and an ACL-config-presence test will be added.

No violations requiring Complexity Tracking justification.

## Project Structure

### Documentation (this feature)

```text
specs/023-area-audit/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
└── tasks.md   # /speckit.tasks — not created here
```

### Source Code (repository root)

```text
Modules/Area/
├── Database/migrations/
│   └── 2024_03_02_122413_create_cities_table.php   # MODIFIED — fix down()
├── config/
│   ├── acl.php                                       # MODIFIED — add countries.export
│   ├── tenant_acl.php                                # NEW
│   └── vendor_acl.php                                # NEW
├── App/
│   ├── Contracts/
│   │   ├── CountryRepositoryInterface.php            # NEW (optional, REQ-023-005)
│   │   ├── StateRepositoryInterface.php               # NEW (optional)
│   │   └── CityRepositoryInterface.php                # NEW (optional)
│   ├── Repositories/{Country,State,City}Repository.php  # MODIFIED — implement interface (optional)
│   ├── Services/{Country,State,City}Service.php          # MODIFIED — type-hint interface (optional)
│   └── Providers/AreaServiceProvider.php               # MODIFIED — register tenant/vendor acl config, bind repo interfaces (optional)
└── tests/Feature/                                      # NEW — migration rollback test, ACL presence test
```

**Structure Decision**: No structural change — this plan adds `config/tenant_acl.php` and `config/vendor_acl.php` following the exact shape of the existing `config/acl.php`, and fixes one migration file in place. The optional REQ-023-005 follows the `Contracts/` + `Repositories/` pattern already used by every fully-compliant module (e.g. `Core`'s `ColorRepositoryInterface`-equivalent depth, if present, or `Pricing`'s pattern).

## Complexity Tracking

*No Constitution Check violations — table not needed.*
