# Tenant

## Branch operations

Branch, address and lifecycle changes share a transaction. A cancelled address
write rolls back branch creation. Lifecycle audit events follow a successful save.
Address values cannot replace the branch owner. A rejected branch deletion
returns HTTP 400 and leaves the branch in place without a deletion audit.
Successful deletion and its audit record commit together. See the
[branch tests](Tests/Feature/TenantBranchControllerTest.php).

A missing tenant profile returns HTTP 404 with the same translated message
whether the lookup returns no row or raises a model exception. The
[profile tests](Tests/Feature/TenantControllerTest.php) check that the response
omits internal exception details.

A queued branch export runs without the original HTTP session. The worker reads
the filters from the claimed export, verifies the administrator still has
`tenant-branches.export`, then uses that query for the rows and count.
The workbook distinguishes the tenant name in column C from the branch name
in column F. [Regression tests](Tests/Feature/TenantBranchControllerTest.php)
open the generated workbook and exercise revoked access and failed completion.
