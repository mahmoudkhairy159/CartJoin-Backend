# Quickstart: Verifying the Core Module Audit

Manual/integration verification scenarios for a human running `/speckit.implement` on this spec later.

## Scenario 1: Config still reads/writes correctly through the new Service

1. As Platform Admin, `GET /api/admin/v1/configs` — expect same response shape as before the refactor.
2. As Platform Admin, `PUT /api/admin/v1/configs` with a valid payload — expect the update to persist, going through `CoreConfigService` instead of `CoreConfigRepository` directly.
3. Confirm `CoreConfigController` (all 3 surfaces) no longer references `CoreConfigRepository` in its constructor.

## Scenario 2: Presigned upload requires the new permission

1. As a Platform Admin **without** the `uploads.generate` permission grant, call `POST /api/admin/v1/presigned-upload` — expect 403 in the standard `errorResponse` shape.
2. Grant `uploads.generate`, repeat — expect 200 with the presigned URL payload, unchanged from current behavior.
3. Repeat for tenant-api surface with `tenantPermission:uploads.generate`.

## Scenario 3: User-api guest access is removed

1. Call `POST /api/user/v1/presigned-upload` with no `Authorization` header — expect 401, not the previous guest-allowed 200.
2. Call the same endpoint authenticated as a Customer — expect 200, unchanged payload shape.

## Scenario 4: Colors admin show route

1. As Platform Admin with `colors.show`, call `GET /api/admin/v1/colors/{id}` — expect 200 with a `ColorResource` payload, matching the shape already returned by the index endpoint's items.

## Scenario 5: No regression on Color/Tag CRUD

1. Run the existing (or newly added, per Principle VII) feature tests for Color and Tag CRUD on all three surfaces — all must pass unchanged, confirming zero behavior regression on already-compliant code.

## Scenario 6: WeekDay enum helpers

1. Call `WeekDay::getValues()`, `::getNames()`, `::toArray()`, `::isValidValue(1)`, `::isValidName('Monday')` — expect no errors and correct output; confirm `WeekDay::options()` and `WeekDay::fromCarbonDayOfWeek()` still behave exactly as before.
