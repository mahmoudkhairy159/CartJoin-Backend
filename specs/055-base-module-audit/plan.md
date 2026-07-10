# Implementation Plan: BaseModule — Audit

**Branch**: `055-base-module-audit` | **Date**: 2026-07-10 | **Spec**: [spec.md](spec.md)

**Input**: Feature specification from `/specs/055-base-module-audit/spec.md`

## Summary

BaseModule's abstract base classes (`BaseService`, `BaseController`,
`BaseFormRequest`, `BaseExportFile`, `LocaleEnum`) are all confirmed correct
reference implementations of this codebase's shared conventions — no changes
needed there. The single confirmed defect is in `CustomBaseRepository`:
`createOne()`/`updateOne()`/`deleteOne()` catch `\Throwable` and discard it
silently (no `report()`/`Log::error()` call), so every currently-swallowed
failure across virtually every module in the codebase (since nearly all of
them inherit this repository's default CRUD without overriding it) is
completely invisible to any log or monitoring channel. This plan adds a
single `report($th)` call to each of the three `catch` blocks — an additive,
zero-behavior-change fix.

## Technical Context

**Language/Version**: PHP 8.1+, Laravel 12 (existing codebase — no change)

**Primary Dependencies**: None new — uses Laravel's built-in `report()` helper, already available framework-wide.

**Storage**: N/A — no schema change; this is a pure logic-layer fix.

**Testing**: PHPUnit feature test under `Modules/BaseModule/tests/Feature` (currently only a `.gitkeep` placeholder — this is BaseModule's first real test) asserting that a deliberately-triggered DB failure during `createOne()` both returns `false` (unchanged contract) and produces a log entry via `Log::shouldReceive()`/`Log::spy()` assertions.

**Target Platform**: Existing Laravel API — every module's Controller→Service→Repository stack that uses `CustomBaseRepository`'s default CRUD methods.

**Performance Goals**: None targeted; `report()` is a single lightweight call only on the already-exceptional (failure) path, never on the success path.

**Constraints**: Zero change to the `false`-return contract or the exception messages `BaseService` throws when the repository returns `false` — every consuming module must behave byte-identically except for the new log entry appearing on failure.

**Scale/Scope**: Three one-line additions (one per `catch` block) in a single file, plus its first feature test.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

- **Principle I (Tenant Isolation)** — N/A; BaseModule has no tenant-scoped data.
- **Principle II (Module-First Architecture)** — PASS; no layering change, the fix stays entirely within the Repository layer's own method bodies.
- **Principle III (Convention Over Invention)** — PASS; `LocaleEnum` and other base classes already confirmed conformant, untouched by this plan.
- **Principle IV (Layered Guards and RBAC)** — N/A; BaseModule has no routes/guards.
- **Principle V (Migration Discipline)** — N/A; no migration in this plan.
- **Principle VI (API Surface Consistency)** — PASS; no route/response-shape change (REQ-055-002 explicitly guarantees this).
- **Principle VII (Observability and Testability)** — REQ-055-001 directly closes a High-severity gap: repo-wide, every silently-swallowed create/update/delete failure becomes observable for the first time. This plan does not proceed without it, per Governance's rule that plans violating a NON-NEGOTIABLE-adjacent principle gap are rejected without a fix.

No violations requiring Complexity Tracking justification — REQ-055-001 (High, Principle VII) is the sole mandatory task.

## Project Structure

### Documentation (this feature)

```text
specs/055-base-module-audit/
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
└── tasks.md   # /speckit.tasks — not created here
```

### Source Code (repository root)

```text
Modules/BaseModule/App/Repositories/
└── CustomBaseRepository.php   # MODIFIED — report($th) added to createOne()/updateOne()/deleteOne()'s catch blocks (REQ-055-001)

Modules/BaseModule/tests/Feature/   # NEW — CustomBaseRepositoryLoggingTest (first real test in this module)
```

**Structure Decision**: One file modified (three one-line additions), one new
test file. No new migrations, routes, config, or ACL changes. `Modules/BaseModule/tests`
must be added to `phpunit.xml`'s testsuites if not already registered (confirm during Setup task).

## Complexity Tracking

*No Constitution Check violations requiring justification — REQ-055-001 resolves the sole NON-NEGOTIABLE-adjacent Principle VII gap identified in Compliance Gaps.*
