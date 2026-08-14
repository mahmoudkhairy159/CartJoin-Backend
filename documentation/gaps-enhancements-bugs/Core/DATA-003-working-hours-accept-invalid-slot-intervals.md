# [DATA] Working hours accept invalid slot intervals

**Module:** Core
**Category:** data
**Severity:** medium
**Priority:** P2
**Status:** fixed
**Confidence:** high

**Location(s):**
- `Modules/Core/App/Services/WorkingHoursService.php:11-31`
- `Modules/Tenant/App/Http/Requests/Admin/WorkingHours/UpdateWorkingHoursRequest.php:17-26`
- `Modules/Tenant/App/Http/Requests/Tenant/WorkingHours/UpdateWorkingHoursRequest.php:17-26`

**Related code:**
- `Modules/Core/Database/migrations/2025_05_18_111744_create_working_hour_slots_table.php:14-20`
- `Modules/Core/App/Models/WorkingHourSlot.php:15-24`

**Related documentation:**
- `documentation/api-reference.md:156`
- `documentation/api-reference.md:410`

**Related specs:**
- `specs/022-core-audit/spec.md:91-99`

## Description

Shared working-hours persistence validates only `H:i` syntax. It accepts a slot whose end is equal to or before its start, overlapping slots for one day, and slots on a closed day. `WorkingHoursService` deletes the previous slots and commits the invalid replacement without semantic checks.

## Evidence

- Request rules contain no `after` rule for `to` and no overlap validator.
- `is_open` accepts 0/1, while the slot requirement compares against `true`; neither layer rejects supplied slots for a closed day.
- The service blindly creates each submitted `{from,to}` pair.
- The schema has no ordering/non-overlap constraint.

## Expected behavior

Open-day slots have `start < end`, do not overlap under a documented boundary rule, and closed days contain no slots.

## Actual behavior

Schedules such as 18:00–09:00, 10:00–10:00, overlapping intervals, or closed days with slots can be stored.

## Why it matters

Availability, pickup, branch, or staff scheduling consumers can calculate contradictory open/closed states and offer service at invalid times.

## Root cause

Format validation was implemented without a shared domain invariant; the generic service trusts every caller's array.

## Reproduction / Failure scenario

1. Submit one open day with slots `10:00–12:00` and `11:00–13:00`, or `18:00–09:00`.
2. Request validation passes.
3. The service replaces prior slots and commits both invalid intervals.

## Suggested direction

Create a reusable schedule validator/value object invoked by the shared service and FormRequests. Decide explicitly whether overnight slots are supported; if so, model them rather than treating reversed times ambiguously.

## Tests required

- Reversed/equal/overlapping intervals return 422.
- Adjacent intervals follow an explicit allowed/disallowed rule.
- Closed days reject or discard slots consistently.
- Valid multi-slot schedules persist atomically.

## Affected modules

- Tenant, TenantAdmin, Vendor, and Branch scheduling consumers.

## Dependencies / Related findings

- `DATA-002-working-hours-have-no-deletion-lifecycle.md`

## Recommendation

Enforce the invariant in Core's shared service so every caller receives the same behavior.

## Acceptance criteria

- Invalid ordering and overlap cannot be persisted through any consumer.
- Closed-day slot behavior is explicit.
- Error responses identify the affected day/slot with the standard 422 envelope.

## Resolution

Fixed on 2026-08-14. `WorkingHoursService` validates every submitted schedule
before persistence, rejecting closed days with slots, open days without slots,
equal/reversed intervals, and overlaps; Tenant admin and tenant controllers map
service validation failures to the standard 422 envelope.
