# [DOC] Payment documentation contradicts live behavior

**Module:** Payment
**Category:** doc
**Severity:** low
**Priority:** P3
**Status:** open (deferred — see resolution note)
**Confidence:** high

**Location(s):**
- `documentation/api-reference.md:820-843`
- `documentation/modules/payment.md:518-543`
- `documentation/modules/payment.md:682-695`
- `documentation/workflows/payment-flow.md:104-112`

**Related code:**
- `bootstrap/app.php:162-168`
- `Modules/Payment/App/Gateways/PaymobGateway.php:126-179`
- `Modules/Payment/App/Providers/EventServiceProvider.php:7-22`

**Related documentation:**
- `documentation/business-rules.md:94-105`

**Related specs:**
- `specs/051-payment/spec.md`

## Description

Payment documentation mixes current and stale states. The API reference calls the money tier unimplemented immediately before listing implemented Payment routes. The module page says the webhook sweeper is unscheduled although bootstrap schedules it. The module page/controller comments describe raw-body HMAC while the workflow correctly specifies Paymob field ordering. End-to-end order confirmation is documented as working although Payment's listeners are unregistered.

## Evidence

Each contradiction is directly visible in the cited documents and live scheduler/driver/provider.

## Expected behavior

Documentation distinguishes implemented, broken, planned, and verified behavior and matches the provider contract.

## Actual behavior

Operators and developers receive mutually incompatible guidance about readiness, HMAC, recovery, and reconciliation.

## Why it matters

Stale runbooks hide critical defects, encourage wrong callback configuration, and waste incident response time.

## Root cause

Implementation amendments updated selected module sections without reconciling the API index, workflow, scheduler, and effective event graph.

## Reproduction / Failure scenario

1. Follow module docs to wire the supposedly unscheduled sweeper.
2. Discover it already runs.
3. Follow raw-body HMAC comments and remain incompatible with the workflow/provider.

## Suggested direction

After functional fixes, reconcile the module page, API reference, workflow, business rules, and active spec status from one verified route/event/provider inventory.

## Tests required

- Documentation route tables match route-list output.
- Runbook checks verify scheduler and effective event map.
- Provider examples use captured official payloads.

## Dependencies / Related findings

- `BUG-001-order-reconciliation-listeners-are-not-registered.md`
- `BUG-003-paymob-callback-contract-is-incompatible.md`

## Recommendation

Technical debt — update alongside the functional fixes so operators receive one accurate contract.

## Acceptance criteria

- All Payment documents agree on implemented surfaces, HMAC, scheduler, event registration, and known gaps.
- No section labels implemented Payment as unimplemented.

## Resolution (2026-08-14)

Not implemented. This finding's own recommendation is to reconcile documentation *after* the functional fixes land ("update alongside the functional fixes so operators receive one accurate contract") — this pass changed the exact behaviors the docs need to describe (listener registration, Paymob HMAC algorithm, sweeper resolution, gateway lifecycle), so a documentation-only edit written now would need to describe code that was still being fixed mid-session. `documentation/api-reference.md`, `documentation/modules/payment.md`, and `documentation/workflows/payment-flow.md` still need a pass to: drop the "money tier unimplemented" framing, correct the HMAC description to the field-concatenation algorithm now implemented in `PaymobGateway`, and confirm the event-registration/scheduler claims against the code as it now stands.
