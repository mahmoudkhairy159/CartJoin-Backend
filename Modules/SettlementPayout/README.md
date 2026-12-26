# Payout history and vendor statements

## Payout history

Platform staff with `payouts.reconcile` use `GET /api/admin/v1/payouts/{payout}/events`. Tenant staff with `payouts.show` use `GET /api/tenant/v1/payouts/{payout}/events` for their own store.

Both endpoints accept positive integers for `page` and `per_page` (alias `perPage`). Page size defaults to 15 and is capped at 100. The response includes `data.data` and `data.pagination`. Missing payouts and payouts outside the caller's scope return 404 even if pagination is invalid. For accessible payouts, invalid pagination returns 422 with field errors.

## Vendor statement detail

`GET /api/vendor/v1/settlements/{settlement}` requires `settlements.show`, an approved `X-Tenant-ID` workspace and a statement owned by the authenticated vendor in that store. The response includes lines by default. Use `include_lines=0` to omit lines while keeping payouts and currency. Both `include_lines` and `includeLines` accept `1/0`, `true/false`, `yes/no` or `on/off`. Invalid flags return 422 only after the same workspace and ownership checks as a valid request.

[HTTP regression tests](Tests/Feature/SettlementReadQueryTest.php) cover both roles for history, payment scope, pagination, and vendor statement fields.

## Shipping refunds and seller balances

A successful refund with a positive shipping amount creates one shipping debit per refund on the vendor's statement. Item refunds and shipping refunds have separate source keys. A later close checks earlier closed periods for missing effects and leaves open gaps untouched. Replaying a close cannot duplicate the debit. A pending shipping debit reduces the available payout on an existing balance until the debit posts.

Cash-on-delivery refunds require payer evidence. A verified seller-paid refund offsets the merchandise and shipping that the seller returned. A currency conflict between the refund and order or incompatible posted shipping evidence blocks the calculation with a balance conflict. Review the original payment, refund and statement before retrying. Do not edit settled lines.

## Private finance statement downloads

[Statement requests](App/Http/Requests/StatementExportRequest.php) require a currency ID, a start date or timestamp and a later end date or timestamp. Platform staff provide the store and vendor IDs. Tenant staff supply the vendor ID. The seller uses the authenticated workspace. The service converts the period to UTC.

An export moves from queued to processing and then to ready or failed. [Status and download](App/Services/StatementExportService.php) verify the requesting actor, guard, statement type and current access. A file is available only when ready, within its one-day lifetime and at its expected private location. Missing or inaccessible files return 404. See [finance export tests](Tests/Feature/FinanceStatementExportTest.php).
