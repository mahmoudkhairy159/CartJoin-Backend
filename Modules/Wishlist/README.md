# Wishlist page reads

Wishlist reads, additions and removals return a page selected by positive `page` and `per_page` (or `perPage`) query parameters. Page size defaults to 15 and is capped at 100. The response retains variant membership across pages. Invalid pagination leaves saved items unchanged. A missing variant or an item outside the signed-in customer’s list still returns 404 when applicable.

Moving a saved item to the cart uses only its numeric route ID and the authenticated customer and store.
