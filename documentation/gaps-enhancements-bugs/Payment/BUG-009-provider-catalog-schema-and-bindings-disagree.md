# [BUG] Provider catalog, schema, and bindings disagree

**Module:** Payment
**Category:** bug
**Severity:** high
**Priority:** P1
**Status:** fixed
**Confidence:** high

**Location(s):**
- `Modules/Payment/App/Enums/PaymentGatewayProvider.php:7-14`
- `Modules/Payment/App/Enums/PaymentGatewayProvider.php:66-77`
- `Modules/Payment/App/Providers/PaymentServiceProvider.php:91-95`
- `Modules/Payment/Database/migrations/2026_06_20_210000_create_payment_gateways_table.php:11-24`

**Related code:**
- `Modules/Payment/App/Http/Requests/Tenant/PaymentGateway/StorePaymentGatewayRequest.php:15-28`
- `Modules/Payment/App/Services/PaymentService.php:476-482`
- `Modules/Payment/App/Models/PaymentGateway.php:38-41`

**Related documentation:**
- `documentation/modules/payment.md:302-329`

**Related specs:**
- `specs/051-payment/spec.md:169-180`

## Description

Tenant validation advertises Stripe and Tap because `selectableValues()` excludes only system credit, but no drivers are bound. The database provider enum also accepts PayPal, which the PHP backed enum cannot cast. These three catalogs define incompatible executable provider sets.

## Evidence

- PHP enum: COD, bank transfer, Paymob, Stripe, Tap, system credit.
- Bindings: COD, bank transfer, Paymob, system credit only.
- DB enum: Stripe, PayPal, Tap, Paymob, COD, bank transfer.

## Expected behavior

Only fully implemented/bound providers can be configured or selected, and persisted values are always hydratable.

## Actual behavior

Stripe/Tap rows appear active then crash driver resolution; PayPal rows crash model hydration.

## Why it matters

Tenant admins can configure a payment method customers see but cannot use, causing checkout/webhook/refund 500s.

## Root cause

Provider capability is duplicated across enum, native schema, request validation, and container bindings without one authoritative registry.

## Reproduction / Failure scenario

1. Create an active Stripe gateway through valid tenant input.
2. Select Stripe during payment.
3. Container resolution for `payment-gateway.stripe` fails.

## Suggested direction

Drive validation and exposure from a single registered-driver catalog; remove unsupported persisted values or implement/migrate them safely.

## Tests required

- Every selectable provider resolves a driver.
- Every persisted provider hydrates to the PHP enum.
- Unsupported providers fail validation before persistence.

## Affected modules

- Refund and Order.

## Dependencies / Related findings

- `BUG-008-gateway-changes-strand-live-payments-and-refunds.md`
- `DATA-003-payment-closed-sets-use-string-native-enums.md`

## Recommendation

Fix before production — valid configuration currently creates unusable checkout methods.

## Acceptance criteria

- Schema, enum, validation, bindings, and exposed methods have the same provider set.
- Every selectable provider passes an end-to-end resolution test.

## Resolution (2026-08-14)

Removed the unbound `STRIPE`/`TAP` cases from `PaymentGatewayProvider` (only providers with a registered `payment-gateway.{value}` driver binding may appear there now — COD, bank_transfer, paymob, system_credit). Added migration `2026_08_14_040100_reconcile_payment_gateways_provider_enum.php` narrowing the native `payment_gateways.provider` DB enum to `cod`/`bank_transfer`/`paymob` (dropping `stripe`/`paypal`/`tap`, which no driver ever bound), with a defensive no-op-in-practice orphan guard before the `ALTER`. `selectableValues()` (used by `StorePaymentGatewayRequest`) now reflects the narrowed enum automatically.
