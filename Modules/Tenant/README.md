# Tenant

## Branch operations

Branch, address and lifecycle changes share a transaction. A cancelled address
write rolls back branch creation. Lifecycle audit events follow a successful save.
Address values cannot replace the branch owner.

A queued branch export runs without the original HTTP session. The worker reads
the filters from the claimed export, verifies the administrator still has
`tenant-branches.export`, then uses that query for the rows and count.
The workbook distinguishes the tenant name in column C from the branch name
in column F. [Regression tests](Tests/Feature/TenantBranchControllerTest.php)
open the generated workbook and exercise revoked access and failed completion.
