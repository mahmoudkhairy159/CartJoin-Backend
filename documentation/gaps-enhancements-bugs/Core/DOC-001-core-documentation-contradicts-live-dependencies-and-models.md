# [DOC] Core documentation contradicts live dependencies and models

**Module:** Core
**Category:** doc
**Severity:** low
**Priority:** P3
**Status:** open
**Confidence:** high

**Location(s):**
- `documentation/modules/core.md:12-16`
- `documentation/modules/core.md:28`
- `documentation/modules/core.md:252-258`

**Related code:**
- `Modules/Core/App/Services/PresignedUpload/ModelRegistry.php:7-29`
- `Modules/Core/App/Models/Tag.php:9-37`
- `Modules/Core/App/Exports/UserReportExport.php:7-23`
- `Modules/Core/App/Models/ImportJob.php:12-35`
- `Modules/Core/App/Models/ExportJob.php:11-24`

**Related documentation:**
- `documentation/diagrams/module-dependencies.md:245-286`

**Related specs:**
- `specs/022-core-audit/spec.md:7-9`

## Description

The Core module page says Core depends on no other module and that upload/import/export scaffolding has no models or callers. Live code contains ImportJob/ImportRowError/ExportJob models and imports Admin, Tenant, TenantAdmin, User, SupportTicket, and UserRepository. The dependency diagram separately acknowledges a nine-module strongly connected identity cluster and a sanctioned Core→SupportTicket edge.

## Evidence

- `ModelRegistry` hard-codes five other module namespaces.
- Tag imports Admin and its migration foreign-keys `admins`.
- `UserReportExport` imports User's concrete repository.
- Import/export models exist, although operational callers remain absent.
- The module page and generated dependency diagram describe different architectures.

## Expected behavior

Core documentation distinguishes intended dependency policy, acknowledged legacy/sanctioned edges, dead code, and forward models/callers accurately.

## Actual behavior

Maintainers reading only the module page receive false build-order and implementation-state guidance.

## Why it matters

Core is treated as foundational; incorrect dependency and model status guidance leads to invalid module-order assumptions and duplicate implementation planning.

## Root cause

The module page was updated for feature 062 but not reconciled with the live dependency graph or later tenancy/import-export model additions.

## Reproduction / Failure scenario

1. Follow `documentation/modules/core.md` and assume Core can boot/migrate independently.
2. Inspect its Tag migration/model and upload registry; Admin/identity/SupportTicket types are required.
3. Plan new ImportJob models because the page says none exist; duplicate live classes result.

## Suggested direction

Update the module page from a fresh live inventory. Document the identity cluster/sanctioned exception, distinguish models from operational callers, and mark dead `UserReportExport`/events explicitly.

## Tests required

- Documentation link/path checks.
- Optional generated dependency/model inventory check to flag future drift.

## Affected modules

- Core and every team using the documented build/dependency order.

## Dependencies / Related findings

- `ARCH-001-tenant-bypasses-the-working-hours-service-contract.md`

## Recommendation

Reconcile the page during the next Core spec so planning starts from current facts.

## Acceptance criteria

- Core's documented dependencies match the live/sanctioned graph.
- Existing ImportJob/ImportRowError/ExportJob models are listed accurately.
- Forward scaffolding clearly separates models, callers, and API availability.

## Review note

Reviewed on 2026-08-14 and left open. Code changes in this pass further clarified
the live upload registry and added `UploadSession`; the broader module page still
needs a documentation reconciliation pass.
