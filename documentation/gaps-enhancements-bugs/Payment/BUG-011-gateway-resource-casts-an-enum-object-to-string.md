# [BUG] Gateway resource casts an enum object to string

**Module:** Payment
**Category:** bug
**Severity:** high
**Priority:** P1
**Status:** fixed
**Confidence:** high

**Location(s):**
- `Modules/Payment/App/Http/Resources/Tenant/PaymentGateway/PaymentGatewayResource.php:16-32`
- `Modules/Payment/App/Models/PaymentGateway.php:38-41`

**Related code:**
- `Modules/Payment/App/Http/Resources/Tenant/PaymentGateway/PaymentGatewayCollection.php:9-24`
- `Modules/Payment/tests/Feature/GatewayCredentialSecurityTest.php:20-31`

**Related documentation:**
- `documentation/api-reference.md:837-841`

**Related specs:**
- `specs/051-payment/spec.md:91-97`

## Description

PaymentGateway casts `provider` to a backed enum, but its tenant resource performs `(string) $this->provider` before `tryFrom()`. PHP backed enums are not stringable, so every gateway detail/list item with a valid provider throws before serialization.

## Evidence

The model enum cast and unconditional resource string cast are direct. Payment's other resources correctly branch on `instanceof` before reading `->value`, showing the intended pattern. The registered credential-security test resolves this exact resource path.

## Expected behavior

Tenant gateway list/show return provider value, label, state, and `has_config` without credentials.

## Actual behavior

Serialization raises an enum-to-string error, breaking tenant gateway management reads.

## Why it matters

Tenant admins cannot inspect or safely manage payment gateway configuration.

## Root cause

The resource was written as if the Eloquent attribute remained a database string after enum casting.

## Reproduction / Failure scenario

1. Persist a COD/Paymob gateway.
2. Request tenant gateway show or list.
3. Resource casts the enum object to string and fails.

## Suggested direction

Handle enum instances explicitly and serialize `provider->value`; keep credential exclusion unchanged.

## Tests required

- List/show serialize every supported provider.
- Provider label and value are correct.
- Config remains absent.

## Dependencies / Related findings

- `BUG-009-provider-catalog-schema-and-bindings-disagree.md`
- `TEST-001-payment-tests-encode-stale-contracts.md`

## Recommendation

Fix before production — the gateway-management read surface is broken.

## Acceptance criteria

- Gateway resources serialize enum-cast models without error.
- Registered resource and HTTP tests pass for every provider.

## Resolution (2026-08-14)

`PaymentGatewayResource::toArray()` now checks `$this->provider instanceof PaymentGatewayProvider` before falling back to `tryFrom((string) $this->provider)`, matching the pattern already used by Payment's other resources, and serializes `provider->value` explicitly instead of the raw (enum) attribute.
