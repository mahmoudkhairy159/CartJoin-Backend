# Product reads

The public product list uses the resolved store and published catalog. Query parameters cannot override either scope. Product cards and details accept a scalar currency ID. Price filters use the same currency and exchange rate as the displayed product cards. The list accepts text search, stock state, price bounds, sort order, and category, vendor or brand IDs as individual values, comma lists or flat arrays. The default page size is 12 and the maximum is 100. The Storefront shop endpoint retains its own limit of 48.

The tenant variant list resolves the parent product before validating page numbers. Its default page size is 15 and its maximum is 100. Missing and foreign products return 404 even when paging input is malformed. See the guest access and variant ownership feature tests for these contracts.
