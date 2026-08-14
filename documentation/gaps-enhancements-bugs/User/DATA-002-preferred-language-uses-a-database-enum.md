# [DATA] Preferred language uses a database-native enum

**Module:** User
**Category:** data
**Severity:** medium
**Priority:** P2
**Status:** fixed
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

## Review status update

Fixed on 2026-08-14. Added `Modules\User\App\Enums\PreferredLanguageEnum` (int-backed, tinyInteger-compatible, first value `1`, same 36-case order as `LocaleEnum`, with the standard helper set plus `fromLocaleCode()`/`toLocaleEnum()`/`code()` mapping helpers). The original `2024_08_11_090034_create_users_table.php` migration was edited in place (per project instruction — the database is dropped and re-migrated from scratch rather than layering a converter migration) so `preferable_language` is created directly as `unsignedTinyInteger` defaulting to `PreferredLanguageEnum::default()->value`, instead of `enum('preferable_language', LocaleEnum::getValues())`.

To avoid a wide blast-radius break (Notification's `NotificationService`/`NotificationRepository`/`SendNotificationJob` all read `$user->preferable_language` expecting the locale *code* string for `App::setLocale()`), the model cast is a new `Modules\User\App\Casts\PreferredLanguageCast` (an `CastsAttributes` implementation) rather than a raw enum cast: it persists the integer but every existing consumer — Notification, API resources, requests — keeps reading/writing the stable locale code string unchanged. `users.preferable_language` is no longer a database-native enum and now follows the tinyInteger/integer-backed-enum convention at the storage layer, with zero call-site changes required elsewhere.
