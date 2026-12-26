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
