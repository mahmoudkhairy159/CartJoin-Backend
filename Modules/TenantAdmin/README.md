# Tenant staff administration

The tenant staff, role, invitation and transfer services own authorization, audit events and transactions. Their injected repositories handle queries, row locks and writes. Platform operations resolve the owning tenant before they change staff. Tenant operations require a current eligible actor, a role from the same tenant and permission for the operation.

- [Tenant role lists](App/Http/Requests/Tenant/TenantRole/ListTenantRolesRequest.php) validate search and pagination. The [role repository](App/Repositories/TenantRoleRepository.php) scopes both the role and its staff count on detail reads. Lists load translations for the whole page. A missing or foreign role returns 404 on read, update and deletion. Unexpected errors return 500 with an \`X-Error-Reference\` for support. The [HTTP tests](Tests/Feature/TenantRoleControllerTest.php) cover all seven role endpoints.
- Staff mutations lock the tenant first. Changes to contact details clear verification codes once. Addresses use the persisted staff and tenant identifiers.
- Ownership requests and acceptance both require the recipient to hold an unrestricted role in that tenant. Acceptance rechecks the owner and changes ownership and the transfer receipt in one transaction.
- Invitations store a token hash. Acceptance rechecks the inviting administrator, role, branch access and account identifiers under the tenant lock. A rejected receipt write rolls back account creation.
- Import preview and export status endpoints validate the operation, requesting guard and account. Tenant downloads also require the originating tenant. An export worker checks current access before and after writing. It builds the workbook from the processing job and forces its tenant independently of the saved filters. Cross-tenant export is limited to platform administrators.

Run the module tests and the subscription lifecycle tests in the isolated backend test environment. The workbook test reads the generated spreadsheet to check the exported rows. The ownership and invitation tests reject writes through model events and then retry them.
