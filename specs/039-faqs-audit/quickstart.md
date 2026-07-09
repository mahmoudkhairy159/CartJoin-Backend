# Quickstart: Verifying the Faqs Module Audit

## Scenario 1: Cross-tenant category rejection

1. As a Tenant Admin for Tenant A, attempt to create/update a FAQ with `faq_category_id` pointing to a Tenant B category — expect a 422 validation error.
2. Set `faq_category_id` to a Tenant A category — expect success.

## Scenario 2: Schema drift resolved

1. Trigger an `updated_by` stamp (e.g. via an update action) — confirm no SQL "unknown column" error, and `updated_by_id`/`updated_by_type` are correctly populated.

## Scenario 3: Vendor permission enforcement

1. As an authenticated vendor admin without the `faqs.show`/`faq-categories.show` permission, call the Vendor FAQ endpoints — expect a 403.
2. Grant the permission — expect success.

## Scenario 4: Error handling

1. Request a nonexistent FAQ ID on the Vendor surface — expect 404.
2. Simulate a genuine server error (e.g. temporarily break the DB connection in a test) — expect 500, logged, not silently mapped to 404.

## Scenario 5: No regression

1. Run `Modules/Faqs/tests/Feature` (`php artisan test Modules/Faqs`) — all cases pass.
2. Manually exercise CRUD, reorder, and translation behavior across all four surfaces — confirm identical behavior to pre-audit.
