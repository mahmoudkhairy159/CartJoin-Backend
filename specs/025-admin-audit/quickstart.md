# Quickstart: Verifying the Admin Module Audit

Manual/integration verification scenarios for a human running `/speckit.implement` on this spec later.

## Scenario 1: Permission-denied response envelope

1. Authenticate as a Platform Admin lacking a given permission (e.g. `roles.destroy`), call the guarded endpoint.
2. Expect HTTP status `403`, with JSON body `{success:false, statusCode:403, message:...}` — status code and body must agree.
3. Confirm an unauthenticated request to the same endpoint still returns `401` (untouched by this fix — that's handled by `auth:admin-api`, not `CheckPermission`).

## Scenario 2: Admin import — queue + password fallback

1. Trigger `POST /admins/import` with a CSV containing at least one row with no password value.
2. Inspect the queue (`Queue::fake()` in a test, or Horizon/queue listing manually) — confirm `ImportAdminsJob` is dispatched on the `imports` queue, not `default`.
3. After the import completes, confirm the created admin's password is not the literal `Password1!` and is not identical across multiple password-less rows in the same batch.
4. Re-run an import with all rows containing explicit passwords — confirm behavior is identical to before (no fallback triggered).

## Scenario 3: Role deletion — super-admin protection unchanged

1. Attempt to delete the super-admin role (`DELETE /roles/1`) — expect the same rejection message and status code as before this change.
2. Attempt to delete a non-super-admin role — expect normal deletion to succeed, unaffected by the relocated guard.

## Scenario 4: No regression on existing CRUD/list/dropdown/export flows

1. Run the new `Modules/Admin/tests/Feature` suite (`php artisan test Modules/Admin`) — all cases (401/403/422/200/201/404) pass.
2. Manually exercise `admins`/`roles` list, show, create, update, deactivate, export, list-dropdown endpoints as Platform Admin — confirm identical behavior/response shapes to pre-audit.
3. Confirm `UpdateAdminRequest`'s uniqueness validation still correctly excludes the current record's own email/phone when updating (only the mechanism for reading the route ID changed, not the validation outcome).
