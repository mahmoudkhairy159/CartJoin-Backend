# Platform access and spreadsheets

[Privilege policy](App/Services/AdminPrivilegePolicy.php) handles platform staff rights. Store and seller membership belong to [TenantAdmin](../TenantAdmin/README.md) and [VendorAdmin](../VendorAdmin/README.md).

An import preview and an export are different operations. Use the original platform requester and the correct operation when checking status or retrieving a file. A worker cannot claim or fail a receipt for another operation. [Spreadsheet ownership tests](Tests/Feature/AdminSpreadsheetOwnershipTest.php) also check that cancelling a preview leaves no upload or job.
