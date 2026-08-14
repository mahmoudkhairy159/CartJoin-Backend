# [DATA] Tag uniqueness is not database-enforced

**Module:** Core
**Category:** data
**Severity:** medium
**Priority:** P2
**Status:** fixed
**Confidence:** high

**Location(s):**
- `Modules/Core/App/Http/Requests/Admin/Tags/StoreTagRequest.php:14-19`
- `Modules/Core/App/Http/Requests/Admin/Tags/UpdateTagRequest.php:15-20`
- `Modules/Core/Database/migrations/2024_08_13_095642_create_tags_table.php:14-24`

**Related code:**
- `Modules/Core/App/Models/Tag.php:18-23`
- `Modules/Core/App/Repositories/TagRepository.php:8-18`

**Related documentation:**
- `documentation/modules/core.md:62-73`

**Related specs:**
- `specs/022-core-audit/spec.md:105-109` — Tag behavior was out of scope

## Description

The API defines Tag name uniqueness through FormRequest rules, but the `tags` table has no unique index. Two concurrent create/update requests can both pass validation and commit the same platform-wide name.

## Evidence

- Store uses `unique:tags,name`; update uses `Rule::unique(...)->ignore(...)`.
- The migration creates only the primary key and foreign keys, with no unique constraint on `name`.
- Repository creation is not serialized around the validation query.

## Expected behavior

The database is the final authority for a uniqueness invariant, and duplicate-key errors are translated to the normal conflict/validation response.

## Actual behavior

Uniqueness is a time-of-check/time-of-use application check only.

## Why it matters

Duplicate global tags create ambiguous filtering/taxonomy behavior and are difficult to merge once referenced by commerce content.

## Root cause

The validation rule was added without the matching schema invariant.

## Reproduction / Failure scenario

1. Start two transactions that both validate a new name such as `summer`.
2. Let both validation queries observe no row.
3. Commit both inserts; the database permits duplicates.

## Suggested direction

Normalize the intended case/whitespace semantics, backfill duplicates, then add an additive unique index (or normalized-name key) and map duplicate-key races to a stable API error.

## Tests required

- Concurrent creates cannot produce duplicate normalized names.
- Update preserves uniqueness while allowing the unchanged row.
- Case/whitespace behavior is explicitly tested.

## Affected modules

- Core and future Product/CMS tag consumers.

## Dependencies / Related findings

- `TEST-001-core-tests-are-stale-and-miss-critical-regressions.md`

## Recommendation

Add the database invariant before tags acquire external relationships.

## Acceptance criteria

- The database rejects duplicate tag identities under documented normalization rules.
- Race failures return a stable non-500 API response.
- Existing duplicates are deterministically reconciled before the constraint is applied.

## Resolution

Fixed on 2026-08-14. An additive migration removes duplicate tag rows by keeping
the lowest id for each name, then adds the `tags_name_uq` unique index.
