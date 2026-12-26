# Recommendations

Public product rails accept a positive `limit` capped at 48. Related products also accept a placement. An unavailable product returns 404 before reporting malformed filters.

Tenant curation lists use `page` and `per_page` (15 by default, 100 maximum per page). Performance queries accept a known rail and a positive number of days, defaulting to 30.

## Serving a recommendation

The relation repository sorts curated pins ahead of computed matches. Pins
win when both rows name the same product. The ranking repository reads
trending products across the store and bestsellers within selected categories.
Personalization uses paid, uncancelled purchases by that buyer in that store.
Without purchase categories it tries recently viewed categories, then trending.

Only candidate IDs and scores are cached. On every request the catalog and
exclusion repositories recheck publication, vendor approval, exclusions and
stock. The optional stock resolver can allow backorders. The displayed price
is the lowest positive price of an active variant in that store, independent
of variant display order. Stock eligibility is checked separately.
Personalization and cold-start ranking use categories owned by the active
store. Category bestseller requests check ownership before cache lookup.

Pin and exclusion writes run in transactions. The service invalidates that
tenant's candidate cache after each successful change. See the
[ranking and price tests](Tests/Feature/RelatedProductsTest.php) and
[curation tests](Tests/Feature/CurationTest.php).
