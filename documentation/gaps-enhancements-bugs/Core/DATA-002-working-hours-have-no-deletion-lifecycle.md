# [DATA] Working hours have no deletion lifecycle

**Module:** Core
**Category:** data
**Severity:** medium
**Priority:** P2
**Status:** fixed
**Confidence:** high

**Location(s):**
- `Modules/Core/Database/migrations/2025_05_18_111725_create_working_hours_table.php:14-23`
- `Modules/Core/Database/migrations/2025_05_18_111744_create_working_hour_slots_table.php:14-20`
- `Modules/Core/App/Models/WorkingHour.php:29-47`

**Related code:**
- `Modules/Core/App/Models/WorkingHourSlot.php:27-35`
- `Modules/Core/App/Services/WorkingHoursService.php:11-31`

**Related documentation:**
- `documentation/modules/core.md:98-123`
- `specs/022-core-audit/spec.md:77-89`

**Related specs:**
- `specs/022-core-audit/spec.md:77-80` — calls the indirect polymorphic ownership pattern correct but does not define deletion cleanup

## Description

Working hours belong to Tenant/TenantAdmin/other owners through a polymorphic pair, so the database cannot cascade owner deletion. No model observer/hook deletes those rows. The child slot foreign key also lacks `cascadeOnDelete()`, so deleting a working-hour row with slots is restricted unless every caller manually deletes slots first.

## Evidence

- `working_hours` has only `workable_type`/`workable_id`, with no enforceable owner FK.
- Repo-wide search finds no owner deleting hook for working hours.
- `working_hour_slots.working_hour_id` uses the default restrictive FK action.
- The sync service deletes slots only while replacing one submitted day; it does not implement owner or working-hour deletion.

## Expected behavior

Removing a workable owner deletes its working hours and slots as one controlled lifecycle, and direct working-hour deletion cannot strand or be blocked by children.

## Actual behavior

Owner deletion can leave orphan working-hour/slot data; direct working-hour deletion can fail when slots exist.

## Why it matters

Orphaned operating schedules accumulate, retain deleted actor/tenant operational data, and may be accidentally re-associated if identifiers/types are reused or transformed.

## Root cause

The polymorphic ownership design was created without an application-level cascade, and the only enforceable child FK omitted its cascade.

## Reproduction / Failure scenario

1. Create a workable with a working-hour row and slot.
2. Delete the workable through its normal service.
3. Query Core tables; the polymorphic schedule remains.
4. Alternatively delete `WorkingHour` directly; the slot FK can reject the deletion.

## Suggested direction

Add an owner-level cleanup listener/service inside the owning modules and an additive cascade action for `working_hour_slots`. Make cleanup transactional and explicit for soft-removal versus hard delete.

## Tests required

- Hard deletion of each supported workable removes hours and slots.
- Soft removal follows the documented retention policy.
- Direct working-hour deletion cascades slots.
- Cross-owner rows remain untouched.

## Affected modules

- Tenant, TenantAdmin, Vendor, and Branch consumers of Core working hours.

## Dependencies / Related findings

- `DATA-003-working-hours-accept-invalid-slot-intervals.md`

## Recommendation

Define lifecycle ownership before adding more polymorphic workable types.

## Acceptance criteria

- No owner deletion leaves orphan working hours or slots.
- Child slots cannot block valid parent deletion.
- Cleanup semantics are documented and covered for every workable type.

## Resolution

Fixed on 2026-08-14 for the live workable owners. `Tenant` and `TenantAdmin`
delete their polymorphic working hours during hard deletion, working-hour slot
foreign keys now cascade, and the sync service removes omitted days during a full
replacement update.
