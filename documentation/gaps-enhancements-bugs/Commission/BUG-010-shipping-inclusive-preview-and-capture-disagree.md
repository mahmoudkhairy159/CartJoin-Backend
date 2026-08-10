# [BUG] Shipping-inclusive preview and capture disagree

**Module:** Commission
**Category:** bug
**Severity:** medium
**Priority:** P2
**Status:** open
**Confidence:** high

**Location(s):**
- `Modules/Commission/App/Builders/CommissionBaseBuilder.php:31-58`
- `Modules/Commission/App/Actions/CreateOrderItemCommissionAction.php:97-104`

**Related code:**
- `Modules/Commission/App/Http/Controllers/Tenant/CommissionController.php:74-91`

**Related specs:**
- `specs/057-commission/spec.md:141-163`

## Description

The base builder can include a shipping share and preview accepts one, but production capture never computes or passes shipping allocation.

## Evidence

With `commission.base.include_shipping` enabled, preview can add caller-supplied shipping while capture calls `build()` without that argument and records zero shipping contribution.

## Expected behavior

Preview and capture use the same allocation policy and produce the same result for identical frozen inputs.

## Actual behavior

The advertised setting changes preview but not captured commission.

## Why it matters

Finance users approve rules from misleading previews and the platform undercharges shipping-inclusive commission.

## Root cause

The shared builder exists, but Order does not provide a frozen per-line shipping allocation to the capture path.

## Suggested direction

Define deterministic shipping allocation at Order finalization, snapshot it, and supply it to both preview and capture. Disable/reject the setting until evidence exists.

## Tests required

- Preview/capture parity with shipping enabled and disabled.
- Multi-line allocation rounding preserves the order shipping total.

## Affected modules

- Order, Shipping, and Settings.

## Dependencies / Related findings

- None.

## Recommendation

Do not expose shipping-inclusive commission until capture supports it.

## Acceptance criteria

- Shipping policy has one frozen allocation source.
- Preview and capture match to the cent.
