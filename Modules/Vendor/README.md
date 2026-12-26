# Vendor lists

List requests read the query string. Both camelCase and snake_case keys work. Supply positive integers for IDs, `page` and `per_page`. The API caps pages at 100 rows. Malformed filters return HTTP 422 with field errors after authentication and workspace checks. A query parameter cannot override the authenticated vendor or active store.

| Route under `/api` | Supported filters and scope |
| --- | --- |
| `user/v1/vendors` | `search` matches visible names and slugs using the first 100 characters after trimming. Only active sellers approved for the current store appear. |
| `tenant/v1/tenant-vendors` | `search`, `vendorId` and membership `status` (1 pending, 2 approved, 3 suspended, 4 rejected). |
| `vendor/v1/tenant-workspaces` | An authenticated vendor can select an approved workspace using `selected_tenant_id`, even outside the current page. Other IDs return a null selection. No workspace header is required for discovery. |
| `vendor/v1/vendor-documents` | `search`, document `type` (1–5), `status` (1 pending, 2 approved, 3 rejected) and `expiry` (`expired`, `expiring` or `undated`). Expiring includes today through 30 days ahead in UTC. |
| Tenant and vendor `v1/vendor-addresses` | `search`, address `type` (1–4) and `countryId`. Tenant staff can also filter by `vendorId`. |
| Tenant and vendor `v1/vendor-payout-accounts` | `search`, `provider` and `isVerified` (`1/0`, `true/false`, `yes/no` or `on/off`). Tenant staff can also filter by `vendorId`. |

Staff search accepts up to 500 characters. Vendor portal addresses and payouts require the approved workspace in `X-Tenant-ID` and match both the authenticated vendor and that store.

## Storefront vendor addresses

Guests can list addresses with `GET /api/user/v1/vendor-addresses?vendor_id=42` or read one with `GET /api/user/v1/vendor-addresses/{id}`. Both endpoints use the current storefront. The seller must be active and approved in that store, and marketplace sales must be available. Only office and returns addresses belonging to that store or shared across stores are visible.

| List parameter | Accepted input |
| --- | --- |
| `vendor_id` | Required positive integer |
| `search` | Up to 100 characters. Matches literal text in `line1`, `line2` or `postal_code`, including literal `%`, `_` and `!`. |
| `type` | Vendor address type ID. Office (3) and returns (4) can match. Legal (1) and warehouse (2) remain private. |
| `page` and `per_page` | Positive integers. The service caps each page at 100 rows. |

The list returns an empty page for a valid seller ID with no visible addresses. Missing and inaccessible details return HTTP 404. Invalid list inputs, including array values, return HTTP 422 with field errors. Unexpected failures return a generic HTTP 500 response.

`VendorAddressRepository::listPublicByVendorForTenant` keeps public search separate from the staff filter. Searching by address phone, vendor contact information or store code would disclose private data through result counts. `Tests/Feature/PublicVendorAddressTest.php` covers this boundary, literal search, visibility rules and the error responses.

## Seller applications and workspace selling settings

`VendorServiceProvider` binds the service and repository contracts. The services own validation decisions, transactions and audit events. The repositories own the queries, row locks and writes.

| Workflow | Persistence and scope |
| --- | --- |
| Seller applications | `SellerApplicationRepository` locks the global intake record by normalized email. Verification consumes one unexpired challenge. Only pending applications can be reviewed. The 25-row review list excludes credential hashes, and review clears the password hash. Mail runs after commit. |
| Sponsored placements | `SellerPlacementRepository` scopes placements by store and linked seller. Booking locks the store before checking availability and published product ownership. Payment references and overlapping slots are checked across that store. The creator cannot verify their own placement. |
| Fulfillment | `VendorFulfillmentRepository` locks the store and seller link before replacing the schedule. All branch IDs must belong to active branches in that store. The validated set of up to 100 assignments is inserted in one statement. An empty set restores the store policy. Inventory queries distinguish stock and fulfillment access. |

`GET /api/vendor/v1/vendors/me/commerce?page=2` requires an approved workspace and `my-vendor.show`. The active tenant and authenticated vendor determine the link. The response combines `fulfillment` with `placements.records` (20 per page, newest first) and `placements.last_page`. Missing or null hours mean always open. An empty hours array means closed. Weekly windows use ISO days 1–7 in the configured timezone and may run overnight.

`Tests/Feature/SellerCommercePersistenceTest.php` checks review replay, branch replacement query count, cross-store and cross-seller access, placement pagination, verification and cancellation. `VendorFulfillmentRulesTest.php` covers overnight hours and restricted warehouse access.

## Workspace and payout account access

Approved workspace lists and direct selection require an active vendor and
an active, unarchived store. A disabled store also hides its payment terms.
Changing an account destination invalidates the previous verification in the
same transaction. [Workspace tests](Tests/Feature/TenantWorkspacesEndpointTest.php)
cover a disabled or archived store alongside an active control.
