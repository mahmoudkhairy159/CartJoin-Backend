# Wishlist page reads

Wishlist reads, additions and removals return a page selected by positive `page` and `per_page` (or `perPage`) query parameters. Page size defaults to 15 and is capped at 100. The response retains variant membership across pages. Invalid pagination leaves saved items unchanged. A missing variant or an item outside the signed-in customer’s list still returns 404 when applicable.

Moving a saved item to the cart uses only its numeric route ID and the authenticated customer and store.

## Moving saved items

The buyer's wishlist belongs to one store. A saved variant from another store stays visible as unavailable without loading foreign product details. A move locks the saved item while adding the cart line and deleting the saved item within the same transaction. If a model listener rejects deletion, the API returns the standard failure response and neither list changes.
