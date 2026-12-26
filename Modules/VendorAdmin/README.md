# Vendor staff exports

Platform administrators with `vendor-admins.export` start an export with `POST /api/admin/v1/vendor-admins/export`. The Admin dashboard sends the filters in the query string. The endpoint also accepts JSON. An optional `vendorId` limits the export to one organization.

Vendor staff with `vendor-staff.export` use `GET /api/vendor/v1/vendor-staff/export` with the approved workspace in `X-Tenant-ID`. The service takes the organization from the authenticated account and records the workspace with the job. Filter values cannot switch either identity.

Both endpoints accept `search`, `roleId`, `isActive`, `isOwner` and a two-element `dateRange` on account creation. Boolean filters support `0` and `1` as well as JSON booleans. Calendar dates include the whole final day. A timestamp preserves its exact cutoff. Page and sort parameters do not limit the export.

Invalid filters return HTTP 422 before dispatch. A successful request returns a job ID and estimated count. Append `/{job}/status` or `/{job}/download` to the export URL and use GET with the same requester and workspace. The worker checks permission before saving and again before marking the workbook complete.

See [filter and workbook tests](Tests/Feature/VendorAdminControllerTest.php) and [requester and workspace checks](Tests/Feature/VendorAdminDualScopingTest.php).
