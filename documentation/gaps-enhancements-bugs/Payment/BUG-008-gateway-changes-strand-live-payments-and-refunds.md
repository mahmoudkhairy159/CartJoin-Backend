# [BUG] Gateway changes strand live payments and refunds

**Module:** Payment
**Category:** bug
**Severity:** high
**Priority:** P1
**Status:** open
**Confidence:** high

**Location(s):**
- `Modules/Payment/App/Services/PaymentGatewayService.php:47-68`
- `Modules/Payment/App/Repositories/PaymentGatewayRepository.php:77-83`
- `Modules/Payment/App/Services/PaymentService.php:201-216`
- `Modules/Refund/App/Services/RefundService.php:664-682`

**Related code:**
- `Modules/Payment/App/Http/Requests/Tenant/PaymentGateway/UpdatePaymentGatewayRequest.php:11-34`
- `Modules/Payment/App/Http/Controllers/Tenant/PaymentGatewayController.php:141-164`

**Related documentation:**
- `documentation/modules/payment.md:367-396`

**Related specs:**
- `specs/051-payment/spec.md:91-97`

## Description

Tenants may deactivate, clear credentials from, or hard-delete a gateway without checking pending payments/refunds. Webhook verification and online refund dispatch require an active matching row. Historical in-flight operations immediately lose the credentials needed to complete.

## Evidence

Gateway update/delete are unconditional after ownership lookup. Webhook and Refund both query `is_active=true`; no credential snapshot/version or retirement grace path exists. Config validation also permits null/partial credentials on an active Paymob row.

## Expected behavior

Disabling new checkout selection must not invalidate authentication/refund capability for existing transactions; credential rotation/retirement is versioned and validated.

## Actual behavior

A routine gateway edit can make genuine callbacks unverifiable and captured payments unrefundable.

## Why it matters

Orders remain pending after external capture and finance loses the supported refund path.

## Root cause

One mutable active configuration serves both new-payment selection and historical transaction authority.

## Reproduction / Failure scenario

1. Create a Paymob intent.
2. Deactivate/delete its tenant gateway before callback.
3. A valid callback fails because no active gateway is found; a later refund also cannot dispatch.

## Suggested direction

Separate selectable status from historical verification, version/retain encrypted credentials for in-flight transactions, validate provider-specific required fields, and block destructive retirement until safe.

## Tests required

- Disabling new checkout does not break an existing callback/refund.
- Credential rotation verifies events against the correct version.
- Active Paymob configuration requires all credentials.
- Unsafe deletion is blocked or safely archived.

## Affected modules

- Refund and Order.

## Dependencies / Related findings

- `BUG-009-provider-catalog-schema-and-bindings-disagree.md`

## Recommendation

Fix before production — configuration changes can strand captured money.

## Acceptance criteria

- Historical operations retain a verifiable/refundable credential path.
- Active provider config is complete and validated.
- Retirement cannot silently break in-flight transactions.
