# Flash sales

The tenant product list checks access to the sale before validating `search`, `variantId`, `isActive` and positive pagination. Snake case and camel case are accepted. `isActive=false` selects inactive rows. The default page size is 10, capped at 100.

## Storefront and proposal pagination

Active and upcoming sales use a positive page number and default to 10 rows, capped at 30.
A detail request accepts the slug or numeric ID and uses separate `products_page` and `products_per_page`
fields, with 24 products by default and a maximum of 50. The selected currency is optional.
The host or trusted tenant context selects the store. A query parameter cannot change it.

Staff and seller proposal pages default to 15 rows and allow up to 50. A seller can read
only its own proposals. Page arrays and nonpositive values return the standard validation
response. Missing stores and inaccessible campaigns still return 404. Both valid and
invalid lookups use the same visibility checks.

## Removing an enrollment

A tenant can delete an unsold product from a draft campaign that has never been published if the product has no seller proposal. Other removals deactivate and archive the enrollment, preserving its sales history. Withdrawing an approved proposal archives the offer and changes the proposal status in the same transaction. If removal fails, the offer and the proposal keep their previous state. See the [marketplace tests](Tests/Feature/FlashSaleMarketplaceTest.php).
