# Quickstart: Verifying the Category Module Audit

## Scenario 1: Repository-level tenant scoping

1. As a Tenant Admin for Tenant A, request a category belonging to Tenant B via its `{id}` — expect 404.
2. As a Vendor/User account scoped to Tenant A, request the same Tenant B category — expect 404.
3. Toggle-is-active on a Tenant B category as a Tenant A admin — expect 404, not a silent no-op or 200.

## Scenario 2: Cross-tenant parent rejection

1. As a Platform Admin, attempt to create/update a category with `parent_id` pointing to a category in a different tenant — expect a 422 validation error.
2. Set `parent_id` to a category in the same tenant — expect success.

## Scenario 3: Nesting depth enforcement

1. Build a category chain 5 levels deep in one tenant — expect all 5 creations to succeed.
2. Attempt to add a 6th-level child — expect a 422 validation error.
3. Attempt to move a 2-level-deep subtree (with its own children) under a parent already at depth 4 — expect rejection if the combined depth exceeds 5.

## Scenario 4: Resource consolidation and dropdown fix

1. Confirm Admin/Tenant/Vendor/User `CategoryResource` responses are byte-identical to pre-refactor output for existing fields.
2. Call `list-dropdown` on Admin and Tenant surfaces with query logging enabled — confirm no additional per-record query for `name`.

## Scenario 5: No regression

1. Run `Modules/Category/tests/Feature` (`php artisan test Modules/Category`) — all cases pass.
2. Manually exercise CRUD, tree, export, and toggle-active across all four surfaces — confirm identical behavior to pre-audit.
