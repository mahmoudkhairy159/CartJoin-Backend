# Audit records

Use [AuditLogService](App/Services/AuditLogService.php) for listing and exporting activity. Tenant staff see records from their authenticated store. The list and export apply the same scope and date rules. A date range includes the last calendar day, while a supplied time preserves its precision.

[Read tests](Tests/Feature/AuditReadTest.php) cover filters and bounded pages. [Queue tests](Tests/Feature/QueuedActivityLoggerTest.php) and [retention tests](Tests/Feature/PurgeAuditLogsJobTest.php) cover the background paths.
