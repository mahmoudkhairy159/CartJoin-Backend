# Loyalty transaction history

`GET /api/user/v1/loyalty/transactions` uses the authenticated customer and resolved store. Query parameters cannot switch accounts. Optional filters include the numeric transaction `type`, `from` and `to`. Send dates as `YYYY-MM-DD` or add a time (`HH:mm:ss` with optional milliseconds or microseconds). A date without a time includes the entire last day. The end must not precede the start.

`page` and `per_page` (also `perPage`) accept positive integers. The default page size is 15, capped at 100.

## Tier translation ownership

The locked tier supplies both the store and the tier ID. A translation can
change the name and description for its locale. Other locales are retained.
The repository loads current translations together and checks every write
before the audit is recorded. [Governance tests](Tests/Feature/LoyaltyGovernanceApiTest.php)
cover conflicting ownership fields and rollback after a refused insert.
