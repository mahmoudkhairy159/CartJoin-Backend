# [DATA] OTP purpose uses a string enum and column

**Module:** Auth
**Category:** data
**Severity:** medium
**Priority:** P2
**Status:** resolved
**Confidence:** high

**Location(s):**
- `Modules/Auth/App/Enums/OtpPurpose.php:1-14`
- `Modules/User/Database/migrations/2024_08_12_090_create_o_t_ps_table.php:12-28`

**Related code:**
- `Modules/Auth/App/Services/User/OtpService.php:16-125`
- `Modules/User/App/Models/OTP.php:11-25`

**Related documentation:**
- `AGENTS.md:225-229`

**Related specs:**
- `specs/026-auth-audit/spec.md` — did not inspect closed-set persistence

## Description

`OtpPurpose` is string-backed, lacks the standard enum helper set, and persists into a nullable string column. Project rules require every closed set to use an integer-backed enum beginning at 1 and a tinyInteger column.

## Evidence

- Enum cases carry string values such as `password_reset`.
- The migration stores nullable `string('purpose', 50)`.
- The model has no enum cast, and repositories compare raw strings.

## Expected behavior

Purpose is a non-null tiny integer cast to a standard integer-backed enum with required helpers.

## Actual behavior

Database callers can persist null/arbitrary purpose strings and runtime code repeats untyped values.

## Why it matters

Invalid purpose data can break isolation between reset, verification, and phone-change secrets.

## Root cause

This OTP schema predates the standardized closed-set convention.

## Reproduction / Failure scenario

1. Insert an OTP with a misspelled/null purpose outside the service.
2. Database accepts it.
3. Purpose-specific lookup/cleanup never matches it.
4. The secret becomes orphaned or behaves inconsistently.

## Suggested direction

Introduce a compliant integer-backed enum, migrate values reversibly, make the column non-null tiny integer, and add a model cast.

## Tests required

- Every existing purpose maps losslessly.
- Invalid/null purposes are rejected.
- Purpose-specific issue/verify/delete behavior remains isolated.

## Dependencies / Related findings

None identified.

## Recommendation

Schedule for next release — enforce this security-sensitive discriminator at type and database layers.

## Acceptance criteria

- Purpose is a non-null integer-backed enum stored as tiny integer.
- No unsupported purpose can persist.
- Migration up/down preserves valid existing records.

## Resolution

`OtpPurpose` is now `int`-backed (`RegisterVerification=1`, `PhoneVerification=2`,
`PhoneChange=3`, `PasswordReset=4`) with the standard helper set
(`label()`/`fromLabel()`/`getValues()`/`getNames()`/`toArray()`/`isValidValue()`/`isValidName()`).
A reversible migration adds a non-null `unsignedTinyInteger` `purpose` column,
backfills every existing row from its string label (case-by-case, losslessly),
drops the old string column, and renames the new one into place; `down()`
mirrors the same process back to strings. `OTP::$casts` now casts `purpose`
to `OtpPurpose::class`. Every `string $purpose` parameter across
`OtpServiceInterface`, `OtpService`, `OtpRepository`, and `OtpTrait` was
updated to `int $purpose` to match — callers were already passing
`OtpPurpose::X->value`, so no call-site logic changed, only the type.
