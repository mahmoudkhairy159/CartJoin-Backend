# Report query scope

Customer cohorts, merchant lifecycle, order operations and shopping funnel use the route guard for snapshot generation, reads, status and exports. An admin can select one store with a positive `tenantId` in the URL. Omit it for a platform-wide snapshot. A body selector or `tenant_id` cannot select a store. Tenant and vendor reports always use the authenticated workspace.

`reports/export-operations` accepts a status and the unchanged `next_cursor` or `prev_cursor` received in `data.pagination`. The response lists up to 25 operations in descending creation ID order. Pagination uses the database key while each operation exposes its public UUID for follow-up requests.
