# Subscription list queries

Plan, merchant application and invoice lists accept positive `page` and
`per_page` query parameters. The default page size is 20, capped at 100.
The requests also accept camelCase aliases such as `perPage`.

Plan lists accept `id`, `search`, `slug`, `currency_code`, `marketplace_enabled`,
`is_active`, `is_published` and `is_test`. Boolean flags accept 1/0, true/false,
yes/no and on/off. Searches use the first 100 characters after trimming.
An explicit false still filters results. The Admin plan
catalogue alone accepts `acquirable`. Public plans support `group_family` and
always apply the acquisition rules, as do Tenant plans and application offers.

The Admin application list accepts an `ApplicationStatus` value. Invoice
scope comes from the Admin tenant route or the authenticated Tenant workspace.
Invalid supported filters return HTTP 422 after access checks.

See `Tests/Feature/SubscriptionApiAndOnboardingTest.php` for HTTP coverage.
