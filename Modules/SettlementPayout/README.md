# Payout history and vendor statements

## Payout history

Platform staff with `payouts.reconcile` use `GET /api/admin/v1/payouts/{payout}/events`. Tenant staff with `payouts.show` use `GET /api/tenant/v1/payouts/{payout}/events` for their own store.

Both endpoints accept positive integers for `page` and `per_page` (alias `perPage`). Page size defaults to 15 and is capped at 100. The response includes `data.data` and `data.pagination`. Missing payouts and payouts outside the caller's scope return 404 even if pagination is invalid. For accessible payouts, invalid pagination returns 422 with field errors.

## Vendor statement detail

`GET /api/vendor/v1/settlements/{settlement}` requires `settlements.show`, an approved `X-Tenant-ID` workspace and a statement owned by the authenticated vendor in that store. The response includes lines by default. Use `include_lines=0` to omit lines while keeping payouts and currency. Both `include_lines` and `includeLines` accept `1/0`, `true/false`, `yes/no` or `on/off`. Invalid flags return 422 only after the same workspace and ownership checks as a valid request.

[HTTP regression tests](Tests/Feature/SettlementReadQueryTest.php) cover both roles for history, payment scope, pagination, and vendor statement fields.
