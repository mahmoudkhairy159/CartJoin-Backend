# Dashboard summaries

[DashboardService](App/Services/DashboardService.php) projects widgets for each audience. A tenant summary covers its store. Vendor sales trends count the seller's own paid lines and fill empty buckets with zero. Deleted products remain eligible for historical rankings.

[Vendor tests](Tests/Feature/VendorDashboardCompositeWidgetsTest.php) check seller isolation and historical results. [Tenant tests](Tests/Feature/DashboardTenantSummaryTest.php) check the store summary. For dated report snapshots and exports, see [Reports](../Reports/README.md).
