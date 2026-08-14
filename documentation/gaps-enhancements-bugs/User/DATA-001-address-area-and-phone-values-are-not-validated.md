# [DATA] Address Area and phone values are not validated

**Module:** User
**Category:** data
**Severity:** medium
**Priority:** P2
**Status:** fixed
**Confidence:** high

**Location(s):**
- `Modules/User/App/Http/Requests/User/UserAddress/StoreUserAddressRequest.php:20-33`
- `Modules/User/App/Http/Requests/User/UserAddress/UpdateUserAddressRequest.php:16-29`
- `Modules/User/App/Services/UserAddressService.php:60-103`

**Related code:**
- `Modules/User/Database/migrations/2026_06_20_010100_create_user_addresses_table.php:12-31`
- `app/Support/PhoneNormalizer.php:7-60`
- `Modules/Area/Database/migrations/2024_03_02_122413_create_cities_table.php:14-26`

**Related documentation:**
- `documentation/modules/user.md:17-26`
- `documentation/workflows/customer-management.md:38-68`
- `documentation/business-requirements/customer.md:22-38`

**Related specs:**
- `specs/029-user-audit/spec.md` — added the API surface but did not require Area/phone validation

## Description

Address create/update accepts `country_id`, `state_id`, and `city_id` as arbitrary nullable integers and accepts any 20-character phone string. The service adds owner/tenant identity but performs no Area existence, active-status, hierarchy, or phone normalization checks. The migration deliberately uses unconstrained soft IDs, so the database does not compensate.

## Evidence

- All three Area fields use only `nullable|integer` rules.
- Phone uses only `nullable|string|max:20`.
- The service passes these values directly to repository create/update.
- `user_addresses` defines indexes but no Area foreign keys or correlation constraint.
- The module documentation explicitly requires active Area validation and shared `PhoneNormalizer` E.164 storage.

## Expected behavior

Supplied Area IDs exist, are active, and form a valid country → state → city chain. Address contact phones are normalized and validated consistently with Auth before persistence.

## Actual behavior

Nonexistent, inactive, or mismatched Area IDs and arbitrary phone strings can be stored in the customer's checkout address book.

## Why it matters

Checkout, tax, shipping-zone, and fulfillment logic may resolve the wrong geography or fail after the customer has already selected an address. Contact phones become inconsistent across profile, order snapshots, and carrier integrations.

## Root cause

Spec 029 focused on ownership/API exposure and reused soft-reference columns without implementing the documented domain validation around them.

## Reproduction / Failure scenario

1. POST an address with `country_id` for Egypt, `state_id` belonging to another country, a nonexistent `city_id`, and `phone = "call me"`.
2. Request validation passes because all IDs are integers and the phone is short enough.
3. The service persists the row.
4. Shipping/tax lookup later receives invalid or contradictory geography/contact data.

## Suggested direction

Add reusable Area-aware validation that checks active records and parent correlation without trusting the body, normalize phone through `PhoneNormalizer`, and return the standard 422 envelope. Keep soft references only if their lifecycle semantics remain intentional.

## Tests required

- Missing/inactive country, state, or city IDs are rejected.
- A state must belong to the submitted country and a city to the submitted state/country.
- Valid E.164 inputs round-trip in canonical form; invalid phones return 422.
- Partial nullable combinations follow an explicitly documented rule.

## Affected modules

- Area, Cart, Order, Shipping, Tax, and ShippingProvider.

## Dependencies / Related findings

None identified.

## Recommendation

Schedule for next release — harden address data before checkout and carrier integrations depend on it.

## Acceptance criteria

- Address Area IDs are active, existent, and hierarchically consistent.
- Phone storage uses one documented canonical representation.
- Invalid address data cannot enter through create or update.
- Checkout integration tests exercise valid and invalid address geography.

## Review status update

Fixed on 2026-08-14. Added a new `Modules\User\App\Traits\ValidatesAddressArea` trait, shared by `StoreUserAddressRequest` and `UpdateUserAddressRequest`, whose `areaRules()` validates `country_id`/`state_id`/`city_id` each exist, are active (`is_active = 1`), and correlate (`state.country_id` must match the submitted `country_id`; `city.state_id`/`city.country_id` must match the submitted `state_id`/`country_id`) via closure rules against `Modules\Area\App\Models\{Country,State,City}` — a nonexistent, inactive, or hierarchy-mismatched Area ID is now rejected with a 422 instead of persisted. `phone` moved from an unconstrained `max:20` string to a `regex:/^\+?\d{10,15}$/` format check, and both requests' `passedValidation()` normalize the value through the shared `App\Support\PhoneNormalizer` (same normalizer Auth uses for login) before it reaches the service/repository, so stored address phones use the same canonical E.164-style representation as the rest of the platform.
