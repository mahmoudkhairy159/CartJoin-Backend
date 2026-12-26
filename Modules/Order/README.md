# Order detail reads

Tenant order detail includes the invoice number after tenant and branch checks. A linked invoice that does not resolve in the current tenant produces null invoice fields. The lookup used for mutations omits the invoice relation. After a transition, the tenant response keeps items, addresses and history. It returns only the invoice ID after checking that the invoice belongs to the same store. Vendor actions reload the vendor projection with the workspace and seller predicates.

`OrderRepositoryInterface` owns these queries. `OrderControllerTest` covers invoice scoping and branch denial, and `VendorOrderScopingTest` covers seller ownership.

## Order cancellation

Staff cancel a scoped order through `POST /api/tenant/v1/orders/{id}/cancel` with the order cancellation permission. Buyers use `POST /api/user/v1/invoices/{invoice}/orders/{order}/cancel`. Each request resolves the order in the authenticated store before validating the optional reason. The buyer route checks that the invoice and child order belong to that buyer. Out-of-scope records return 404. A non-text reason or more than 1,000 characters returns 422 without changing the order. Omitting the reason or sending null remains supported. The order service enforces the transition rules.

Buyer change history and the per-order buyer and staff lists accept a positive integer `page`. They return 15 records per page. An inaccessible order still returns 404 when the page is invalid.

## Settlement, amendments and private exports

The order service owns transaction boundaries and transition rules. It locks the tenant and order before changing the order. The order and item repositories scope lines, reservations and coupon redemptions to that store and order, including recovery without an active store context. Inventory confirms or compensates the locked reservations.

The quantity-reduction repository checks both the requested revision and any later abandonment revision. Reconciliation rechecks that the receipt is still pending under lock before crediting stock. A retry keeps the same receipt identifier for refund and stock compensation.

The export repository records the requesting staff member, allowed branches and maximum order ID. The worker checks the actor and branch scope before and after writing the private CSV. Only the worker holding the current lease may publish the file. Download checks access again, and expiry reconciliation removes the file.

`OrderStatusTransitionTest` covers repository bindings, tenant isolation during recovery, export replay, access revocation and expiry. `BuyerOrderChangeRequestTest` covers amendment review and reconciliation.
