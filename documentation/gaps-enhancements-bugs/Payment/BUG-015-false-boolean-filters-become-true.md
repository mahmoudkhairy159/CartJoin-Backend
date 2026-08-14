# [BUG] False boolean filters become true

**Module:** Payment
**Category:** bug
**Severity:** medium
**Priority:** P2
**Status:** fixed
**Confidence:** high

**Location(s):**
- `Modules/Payment/App/Filters/PaymentGatewayFilter.php:28-36`
- `Modules/Payment/App/Filters/PaymentEventFilter.php:30-38`
- `Modules/Payment/App/Http/Controllers/Tenant/PaymentGatewayController.php:48-53`

**Related code:**
- `Modules/Payment/App/Repositories/PaymentGatewayRepository.php:26-31`

**Related documentation:**
- `documentation/modules/payment.md:406-422`

**Related specs:**
- `specs/051-payment/spec.md`

## Description

Boolean filters cast query input with PHP `(bool)`. Non-empty strings such as `"false"` and `"0"` do not share intuitive HTTP boolean semantics (`"false"` becomes true), so clients cannot reliably request inactive/unprocessed records.

## Evidence

Both filters directly apply `(bool) $value`; the gateway controller forwards raw query strings.

## Expected behavior

Accepted boolean representations are explicitly validated/parsed, and invalid values return 422.

## Actual behavior

`?isActive=false` queries active gateways instead of inactive gateways; analogous event filtering is wrong when exposed.

## Why it matters

Tenant admins receive the opposite configuration set and finance/operations can miss unprocessed events.

## Root cause

PHP truthiness was used as an HTTP input parser.

## Reproduction / Failure scenario

1. Request gateway list with `isActive=false`.
2. String `false` casts to true.
3. Repository filters active rows.

## Suggested direction

Validate and parse booleans with an explicit accepted-value map before applying filters.

## Tests required

- `false`, `0`, `true`, and `1` filter correctly.
- Invalid boolean text returns 422 or is ignored by documented policy.

## Dependencies / Related findings

None identified

## Recommendation

Schedule for next release — filtering currently returns misleading operational data.

## Acceptance criteria

- Boolean filter semantics are explicit, validated, and covered at HTTP level.

## Resolution (2026-08-14)

`PaymentGatewayFilter::isActive()` and `PaymentEventFilter::processed()` now parse with `filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)` instead of `(bool)` casting — `"false"`/`"0"` now correctly resolve to `false`. An unrecognized value is ignored (filter not applied) rather than returning 422, since these filters are applied inside `ModelFilter` methods with no access to the request validation pipeline; documenting/enforcing a stricter 422 policy would require moving validation into the FormRequest layer, which is a small but separate follow-up.
