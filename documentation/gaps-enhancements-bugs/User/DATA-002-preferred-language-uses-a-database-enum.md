# [DATA] Preferred language uses a database-native enum

**Module:** User
**Category:** data
**Severity:** medium
**Priority:** P2
**Status:** open
**Confidence:** high

**Location(s):**
- `Modules/User/Database/migrations/2024_08_11_090034_create_users_table.php:30-35`
- `Modules/BaseModule/App/Enums/LocaleEnum.php:1-77`
- `Modules/User/App/Models/User.php:79-87`

**Related code:**
- `Modules/User/App/Http/Requests/User/User/UpdateUserLanguageRequest.php:10-19`
- `Modules/User/App/Repositories/UserRepository.php:38-45`

**Related documentation:**
- `.specify/memory/constitution.md`
- `documentation/modules/user.md:71-105`
- `documentation/modules/user.md:310-318`

**Related specs:**
- `specs/029-user-audit/spec.md` — incorrectly treated migrations as convention-compliant

## Description

`users.preferable_language` is a database-native enum populated from a string-backed `LocaleEnum`. The model casts to that string enum. This directly conflicts with the mandatory project convention that persisted closed sets use positive integer-backed PHP enums and tiny-integer columns, never database-native enums.

## Evidence

- The migration calls `$table->enum('preferable_language', LocaleEnum::getValues())`.
- `LocaleEnum` is declared `enum ...: string` with locale codes as values.
- The model casts the persisted field directly to that enum.
- Module documentation explicitly describes and endorses the native enum, so code and docs drift together from the current convention.

## Expected behavior

The persisted closed set is represented by the project-standard integer-backed enum, starts at 1, uses a tiny-integer column, and keeps locale codes/labels as API/domain helpers.

## Actual behavior

Allowed locales are embedded in database-native schema and repeated in application/config-supported-language behavior.

## Why it matters

Adding/removing a locale requires engine-specific enum alteration, SQLite/MySQL behavior can diverge, and the User schema violates a mandatory cross-module persistence contract.

## Root cause

The original locale design predates the standardized integer-backed persistence rule and was preserved during spec 029.

## Reproduction / Failure scenario

1. Add a supported locale in application configuration/`LocaleEnum`.
2. Attempt to store it before altering the native database enum.
3. Persistence rejects or coerces the value depending on database engine/mode.
4. Application support and database support diverge.

## Suggested direction

Define an integer-backed locale persistence enum or a documented non-enum locale strategy approved at project level, migrate existing codes reversibly, and preserve external locale codes through resources/config mapping.

## Tests required

- Every supported locale persists and round-trips on MySQL-compatible and SQLite test paths.
- Forward/rollback migration preserves all existing values.
- Invalid values are rejected consistently.
- API locale codes remain stable if internal values change.

## Dependencies / Related findings

None identified.

## Recommendation

Schedule for next release — address before expanding supported locales or relying on cross-engine parity.

## Acceptance criteria

- No database-native enum remains for preferred language.
- Persisted representation follows the approved project convention.
- Existing locale values migrate reversibly without semantic change.
- Model casts, validation, configuration, and API output use one source of truth.
