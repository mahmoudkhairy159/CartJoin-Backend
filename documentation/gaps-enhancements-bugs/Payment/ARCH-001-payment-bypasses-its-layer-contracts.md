# [ARCH] Payment bypasses its layer contracts

**Module:** Payment
**Category:** arch
**Severity:** medium
**Priority:** P2
**Status:** open
**Confidence:** high

**Location(s):**
- `Modules/Payment/App/Http/Controllers/User/PaymentController.php:100-110`
- `Modules/Payment/App/Services/PaymentService.php:43-48`
- `Modules/Payment/App/Services/PaymentGatewayService.php:24-30`
- `Modules/Payment/App/Providers/PaymentServiceProvider.php:76-89`

**Related code:**
- `Modules/Payment/App/Contracts/PaymentRepositoryInterface.php`
- `Modules/Payment/App/Contracts/PaymentGatewayRepositoryInterface.php`

**Related documentation:**
- `AGENTS.md`
- `documentation/architecture.md`

**Related specs:**
- `specs/051-payment/spec.md`

## Description

The customer controller queries `Order` directly, and both Payment services inject concrete repositories even though the provider binds and documents repository interfaces. This breaks the mandatory Controller -> Service -> Repository-interface -> Model chain and makes the bindings ineffective.

## Evidence

`pay()` constructs an Eloquent query. Service constructors type concrete repository classes. The registered interface bindings are never used by these consumers.

## Expected behavior

Ownership/state lookup belongs to a service/repository contract, and services depend on bound repository interfaces.

## Actual behavior

Payment has multiple ad hoc dependency paths that bypass its own abstractions.

## Why it matters

Authorization/state checks become scattered, test doubles cannot replace contracts cleanly, and future tenant/idempotency fixes must modify controllers/concretes.

## Root cause

Interfaces were added after implementation without converting constructor/controller consumers.

## Reproduction / Failure scenario

1. Replace `PaymentRepositoryInterface` in a test/container.
2. PaymentService continues resolving the concrete repository.
3. Order ownership remains embedded in the controller.

## Suggested direction

Move own-order payment initiation behind PaymentService and inject repository interfaces consistently.

## Tests required

- Service tests can substitute repository interfaces.
- Controller contains no Model/Repository queries.
- Ownership/state validation remains 404-safe.

## Dependencies / Related findings

- `BUG-005-payment-initiation-is-not-idempotent-or-compensated.md`

## Recommendation

Technical debt — address with the initiation/idempotency refactor.

## Acceptance criteria

- Controllers depend only on service interfaces.
- Services depend on registered repository interfaces.
- No bound Payment repository contract is unused by its intended service.
