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
