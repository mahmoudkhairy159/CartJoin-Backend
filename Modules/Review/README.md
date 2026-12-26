# Customer reviews

## Review and question detail

Controllers resolve the actor and workspace before calling `ReviewServiceInterface`. The review and product question repositories load the relationships each response needs. Platform and tenant review detail include images, replies and up to 50 moderation events from the review's own tenant, newest revision first. Approval, rejection and question publication responses load product translations and the author's display name without fetching the moderation log.

Vendor detail requires both the current store and the seller that owns the product. Review replies and question answers use the same ownership checks as their corresponding detail reads. Vendor detail excludes the moderation history. A missing record or a record outside the workspace returns HTTP 404.

## Paginated reads

The storefront checks the current store and product publication rules before
validating the question list. Unavailable products return HTTP 404. Only
published questions appear. Questions, a buyer's reviews and eligible items
default to 15 rows. Reminder lists and attempt history default to 20.

Use positive integers for `page` and `per_page` (or `perPage`). The page size
is capped at 100. Open review reports keep their fixed 25-row pages and
accept `review_id` or `reviewId` within the authenticated tenant. Invalid
paging or review identifiers return HTTP 422. A missing or foreign reminder
returns HTTP 404 even when the requested attempt page is invalid.

## Decision and delivery consistency

Moderation locks the tenant's review and commits its revision, decision history and rating summary together. If a write is rejected, the previous revision remains current. A report resolution must persist before the audit entry is recorded, and a helpful vote must persist before the counter changes.

Reminder requests must persist before channel work is scheduled. If a channel cannot record acceptance, its transaction rolls back and the work remains eligible for retry according to the existing attempt limit. The reminder dashboard shows the last error class without including customer details.

## Media and scheduled work

Review photos enter private storage and are rendered by the `maintenance` queue. Staff can preview sanitized WebP derivatives once processing succeeds. Tenant approval publishes eligible derivatives. Creating, processing, and moderating attachments can change the review revision, so reopen the review after a stale revision response. URLs for approved derivatives expire after five minutes.

Deploy the review schema before the application and restart the queue workers with the application. Keep the Laravel scheduler and `maintenance` worker active. The review image sweep starts from active tenants every fifteen minutes and picks up processing rows that are at least fifteen minutes old, as well as older managed image records. The sweep sends at most 100 image jobs per tenant per pass.

Legacy managed images with a validated, stored derivative manifest can keep their existing approval. Newly generated legacy derivatives are ready for staff review. An operator can reject a published review that needs another decision, after which the author can resubmit it. External legacy image URLs remain private and the worker does not fetch them.

The cleanup job removes the quarantined source after successful processing. Failed and removed media can be purged with their derivatives. Older records that share a storage key retain objects still referenced by live media. Check failed jobs for the `maintenance` queue if storage deletion exhausts retries. Review text analytics and the prior moderation status are preserved when legacy media moves through the sweep.

Each active tenant gets a daily rating reconciliation pass on the maintenance queue. The job recomputes a bounded batch from approved reviews and follows up until it reaches the last affected product. It also reconciles summaries with no remaining approved reviews.

Set `REVIEW_INBOX_INVITATIONS_ENABLED=true` in a deployed environment to make inbox invitations available. Each store must enable inbox invitations in Review settings, and the customer must opt into purchase feedback for that storefront inbox. Workers recheck the store setting and customer consent before delivery. Work already recorded for the local test adapter remains in its original delivery mode. The inbox acceptance and work status commit together. Operators can inspect attempts and eligible retries in the existing reminder dashboard.
