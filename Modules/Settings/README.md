# Settings

## Lists

Admin feature flags and tenant currency options accept text search and positive `page` and `per_page` values. The page size defaults to 20 for flags and 100 for currencies, with a maximum of 100. Currency choices include active currencies only.

## Editor revisions

Advance the locked revision head in the same transaction as the settings
write. A failed increment stops the change before the audit entry is recorded.
When a change affects another editor, `SettingRevisions::advanceRelated()`
locks and advances its tenant-specific revision in that transaction.
