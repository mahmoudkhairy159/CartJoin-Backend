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

## Document retention and billing persistence

The application repository scopes document reads and changes by application
and reference. Reviewer lists omit file keys and digests. The service checks
reviewer assignment or applicant proof and rechecks each locked retention
candidate before deleting its private file. A legal hold prevents deletion.

The billing repository locks the tenant before subscription changes and the
capacity pack family before publishing a higher version. Payment sessions and
renewal mandates share the session repository. Revocation clears the saved
token and increments its revision so an older charge cannot be authorized.

The finance repository keeps the central provider inbox separate from
tenant-scoped refund reviews. A capture must match both the tenant and invoice.
The service verifies the second reviewer and processor evidence before locking
and approving the review. A replay returns the recorded approval. A partial
refund preserves any existing review flag on the original capture.

Owner setup, application corrections and store launch commit only after the
required records and their audit entries have been saved. A rejected write
rolls back the change so the operator can retry it.

Collection requires an invoice for the current tenant and subscription.
Payment evidence, invoice status and changes to the paid term commit together.
If a provider callback cannot be marked processed, the retained observation
can be replayed. An attempt that a callback already resolved cannot be reopened
by a late redirect or transport error.

An in-app billing notice and its delivery receipt share a transaction.
A rejected receipt rolls back the inbox entry and records a failed attempt.
Retrying the failed delivery then creates a single inbox entry.
