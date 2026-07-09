# Quickstart: Verifying the ContactMessage Module Audit

## Scenario 1: Crash fix

1. Force an exception inside `ContactMessageReportController::index()` (e.g. temporarily break a query) — expect a graceful API error response, not a fatal PHP error.

## Scenario 2: Tenant Admin status update

1. As a Tenant Admin, update a contact message's status — expect success, with `updated_by_id`/`updated_by_type` correctly populated as the tenant admin's polymorphic reference.
2. As a Platform Admin, do the same — expect success with the admin's reference.

## Scenario 3: Rate limiting

1. Submit rapid repeated contact-message submissions from the same account — expect a 429 beyond the configured threshold.
2. Repeat for the export endpoint.

## Scenario 4: Documentation accuracy

1. Confirm `documentation/modules/contact-message.md` no longer implies guest access to submission.

## Scenario 5: No regression

1. Run `Modules/ContactMessage/tests/Feature` (`php artisan test Modules/ContactMessage`) — all cases pass.
2. Manually exercise submission and Admin/Tenant triage — confirm identical behavior to pre-audit (aside from the two bug fixes).
