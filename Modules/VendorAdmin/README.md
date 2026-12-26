# Vendor staff

## Invitation list

`GET /api/vendor/v1/vendor-staff/invites` requires an approved workspace in `X-Tenant-ID`. The authenticated vendor owns the list. Query parameters cannot select a different vendor. Use `search` (up to 500 characters), a positive `roleId`, and `status`. The API accepts snake_case and camelCase keys. Positive `page` and `per_page` values select a page of at most 100 invitations. Malformed filters return HTTP 422 after access checks.

The filter follows the same order as the status shown in the dashboard. An accepted invitation stays `accepted` even after revocation or expiry. Otherwise a revocation takes precedence over expiry. An invitation is `expired` only when its expiry is in the past. All others, including undated invitations, are `pending`. Older dashboards sometimes send the literal value `undefined` for missing filters. When the page or status has that value, the API ignores those placeholders in page, status and search. A standalone search for that word still works.

## Vendor staff exports

Platform administrators with `vendor-admins.export` start an export with `POST /api/admin/v1/vendor-admins/export`. The Admin dashboard sends the filters in the query string. The endpoint also accepts JSON. An optional `vendorId` limits the export to one organization.

Vendor staff with `vendor-staff.export` use `GET /api/vendor/v1/vendor-staff/export` with the approved workspace in `X-Tenant-ID`. The service takes the organization from the authenticated account and records the workspace with the job. Filter values cannot switch either identity.

Both endpoints accept `search`, `roleId`, `isActive`, `isOwner` and a two-element `dateRange` on account creation. Boolean filters support `0` and `1` as well as JSON booleans. Calendar dates include the whole final day. A timestamp preserves its exact cutoff. Page and sort parameters do not limit the export.

Invalid filters return HTTP 422 before dispatch. A successful request returns a job ID and estimated count. Append `/{job}/status` or `/{job}/download` to the export URL and use GET with the same requester and workspace. The worker checks permission before saving and again before marking the workbook complete.

See [filter and workbook tests](Tests/Feature/VendorAdminControllerTest.php) and [requester and workspace checks](Tests/Feature/VendorAdminDualScopingTest.php).

## Staff permissions and persistence

The staff, role and invitation services apply the vendor privilege policy inside transactions. Repositories handle scoped lookups, row locks and checked writes. Seller operations require an active vendor, an active staff actor with the appropriate permission and an approved connection to the selected tenant.

- Account changes lock the affected vendors in identifier order and recheck staff and role ownership. A platform reassignment clears an omitted role and moves the related address to the new vendor. Staff removal retains the account history.
- Ownership transfer checks that the recipient is active and has a role that can manage staff. Both ownership changes, session version updates and audit events commit together.
- Invitation acceptance locks the vendor and the matching invitation, then rechecks the original workspace, inviter and granted permissions. A rejected acceptance write rolls back the new account.
- Export jobs bind the requesting account to its vendor and tenant. Platform requests use a separate scope with both identifiers absent. Workers recheck access, enforce the 10,000 row limit and verify the job is still current before publishing a file. Expiry removes the artifact and clears saved filters before old receipts are pruned.

The module feature tests cover role visibility, transfers, rejected writes, export retries, permissions and actual spreadsheet contents. Run them together with the Vendor module tests in the isolated backend environment.
