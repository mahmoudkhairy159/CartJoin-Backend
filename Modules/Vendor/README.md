# Storefront vendor addresses

Guests can list addresses with `GET /api/user/v1/vendor-addresses?vendor_id=42` or read one with `GET /api/user/v1/vendor-addresses/{id}`. Both endpoints use the current storefront. The seller must be active and approved in that store, and marketplace sales must be available. Only office and returns addresses belonging to that store or shared across stores are visible.

| List parameter | Accepted input |
| --- | --- |
| `vendor_id` | Required positive integer |
| `search` | Up to 100 characters. Matches literal text in `line1`, `line2` or `postal_code`, including literal `%`, `_` and `!`. |
| `type` | Vendor address type ID. Office (3) and returns (4) can match. Legal (1) and warehouse (2) remain private. |
| `page` and `per_page` | Positive integers. The service caps each page at 100 rows. |

The list returns an empty page for a valid seller ID with no visible addresses. Missing and inaccessible details return HTTP 404. Invalid list inputs, including array values, return HTTP 422 with field errors. Unexpected failures return a generic HTTP 500 response.

`VendorAddressRepository::listPublicByVendorForTenant` keeps public search separate from the staff filter. Searching by address phone, vendor contact information or store code would disclose private data through result counts. `Tests/Feature/PublicVendorAddressTest.php` covers this boundary, literal search, visibility rules and the error responses.
