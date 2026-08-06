# Quickstart: Dashboard Verification

1. Migrate the Dashboard snapshot table.
2. Authenticate each surface with `dashboard.show`.
3. Request `overview` for `today`, `7d`, and `30d`; reconcile values with scoped producer rows.
4. Repeat an identical request and confirm aggregate queries are skipped on the warm cache.
5. Seed a second tenant and vendor; prove their rows do not change the first scope.
6. For vendor guard, verify missing/non-approved `X-Tenant-ID` returns 404.
7. Verify an unknown key returns 404 and invalid period returns 422.

Tests are not run by the agent without explicit repository-owner approval.
