# [API] Payment lists bypass their resources

**Module:** Payment
**Category:** api
**Severity:** medium
**Priority:** P2
**Status:** fixed
**Confidence:** high

**Location(s):**
- `Modules/Payment/App/Http/Resources/Api/Payment/PaymentCollection.php:9-23`
- `Modules/Payment/App/Http/Resources/Api/Payment/PaymentResource.php:11-40`
- `Modules/Payment/App/Http/Resources/Admin/Payment/PaymentCollection.php:9-23`

**Related code:**
- `Modules/Payment/App/Models/Payment.php:29-63`
- `Modules/Payment/App/Http/Controllers/User/PaymentController.php:52-72`

**Related documentation:**
- `documentation/api-reference.md:833-842`
- `documentation/business-requirements/customer.md:17-27`

**Related specs:**
- `specs/051-payment/spec.md`

## Description

Customer/admin collections return `$this->collection` directly instead of applying their PaymentResource. The user list therefore serializes model fields intentionally omitted by the detail resource, including tenant/currency/intent IDs, provider transaction reference, refund internals, metadata, and confirmation actor fields.

## Evidence

Both collections put raw models in `data`; the user detail resource exposes a much smaller allowlist. Only `proof_path` is model-hidden.

## Expected behavior

List and detail use the same surface-specific field policy and response envelope.

## Actual behavior

The list is broader than detail and leaks internal implementation/audit fields to customers.

## Why it matters

Consumers receive inconsistent schemas and unnecessary internal financial metadata.

## Root cause

Collection classes did not transform items with the matching resource.

## Reproduction / Failure scenario

1. Request own payment list and detail.
2. Compare one row.
3. List contains internal fields absent from detail.

## Suggested direction

Apply the corresponding surface resource to collection items and define explicit field contracts.

## Tests required

- List/detail field sets match per surface.
- Customer lists omit internal IDs, metadata, actor fields, and provider transaction references unless explicitly required.

## Dependencies / Related findings

- `TEST-001-payment-tests-encode-stale-contracts.md`

## Recommendation

Schedule for next release — correct the customer API contract before clients depend on leaked fields.

## Acceptance criteria

- Collections use their surface-specific resource.
- Response schemas are documented and regression-tested.

## Resolution (2026-08-14)

`Api\Payment\PaymentCollection` and `Admin\Payment\PaymentCollection` now map `$this->collection` through their sibling `PaymentResource::collection()` instead of returning raw models, so list responses carry the same field allowlist as the detail endpoint. Not addressed: no regression test was added asserting list/detail field-set parity — tracked under `TEST-001`.
