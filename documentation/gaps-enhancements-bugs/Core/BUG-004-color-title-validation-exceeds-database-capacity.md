# [BUG] Color title validation exceeds database capacity

**Module:** Core
**Category:** bug
**Severity:** medium
**Priority:** P2
**Status:** fixed
**Confidence:** high

**Location(s):**
- `Modules/Core/App/Http/Requests/Admin/Color/StoreColorRequest.php:17-32`
- `Modules/Core/App/Http/Requests/Admin/Color/UpdateColorRequest.php:17-32`
- `Modules/Core/Database/migrations/2025_06_03_122007_create_color_translations_table.php:14-20`

**Related code:**
- `Modules/Core/App/Models/Color.php:14-23`
- `Modules/Core/App/Models/ColorTranslation.php:14-20`

**Related documentation:**
- `documentation/modules/core.md:85-94`

**Related specs:**
- `specs/022-core-audit/spec.md:105-109` — Color behavior was out of scope

## Description

Both Color FormRequests accept each translated title up to 5,000 characters, but `color_translations.title` is a normal string column (255 characters by default).

## Evidence

- Store and update rules use `max:5000` for every supported locale.
- The migration declares `$table->string('title')` with no larger length or text type.
- There is no service normalization/truncation before persistence.

## Expected behavior

Validation rejects values that the schema cannot store, or the schema deliberately supports the documented maximum.

## Actual behavior

Titles from 256–5,000 characters pass 422 validation and then fail with a database error or truncate, depending on database SQL mode.

## Why it matters

Valid API payloads can produce 500 responses and inconsistent data across environments.

## Root cause

Request and migration limits evolved independently.

## Reproduction / Failure scenario

1. Submit a Color title containing 256 characters for every required locale.
2. Validation passes.
3. MySQL strict mode rejects the insert/update because the column is 255 characters.

## Suggested direction

Choose a realistic color-label limit and align both request rules and schema. A short label (for example 255) is likely preferable to expanding this field to text.

## Tests required

- Boundary tests at the accepted maximum and maximum+1.
- Store and update return 422 before persistence for oversized values.

## Affected modules

- Core admin Color management and every catalog UI using translated colors.

## Dependencies / Related findings

- `TEST-001-core-tests-are-stale-and-miss-critical-regressions.md`

## Recommendation

Align validation to the existing column unless a 5,000-character business requirement is documented.

## Acceptance criteria

- Request and schema limits match.
- Oversized titles return the standard 422 envelope.
- No supported database silently truncates accepted input.

## Resolution

Fixed on 2026-08-14. Admin Color store/update requests now cap translated titles
at 255 characters, matching `color_translations.title`.
