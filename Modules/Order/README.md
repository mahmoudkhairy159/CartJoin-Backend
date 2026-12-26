# Order detail reads

Tenant order detail includes the invoice number after tenant and branch checks. A linked invoice that does not resolve in the current tenant produces null invoice fields. The lookup used for mutations omits the invoice relation. After a transition, the tenant response keeps items, addresses and history. It returns only the invoice ID after checking that the invoice belongs to the same store. Vendor actions reload the vendor projection with the workspace and seller predicates.

`OrderRepositoryInterface` owns these queries. `OrderControllerTest` covers invoice scoping and branch denial, and `VendorOrderScopingTest` covers seller ownership.
