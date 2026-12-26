# Order detail reads

Tenant order detail includes the invoice number after tenant and branch checks. A linked invoice that does not resolve in the current tenant produces null invoice fields. The lookup used for mutations omits the invoice relation. After a transition, the tenant response keeps items, addresses and history. It returns only the invoice ID after checking that the invoice belongs to the same store. Vendor actions reload the vendor projection with the workspace and seller predicates.

`OrderRepositoryInterface` owns these queries. `OrderControllerTest` covers invoice scoping and branch denial, and `VendorOrderScopingTest` covers seller ownership.

## Order cancellation

Staff cancel a scoped order through `POST /api/tenant/v1/orders/{id}/cancel` with the order cancellation permission. Buyers use `POST /api/user/v1/invoices/{invoice}/orders/{order}/cancel`. Each request resolves the order in the authenticated store before validating the optional reason. The buyer route checks that the invoice and child order belong to that buyer. Out-of-scope records return 404. A non-text reason or more than 1,000 characters returns 422 without changing the order. Omitting the reason or sending null remains supported. The order service enforces the transition rules.

Buyer change history and the per-order buyer and staff lists accept a positive integer `page`. They return 15 records per page. An inaccessible order still returns 404 when the page is invalid.
