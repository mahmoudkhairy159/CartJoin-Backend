# Review reminder transport and operations

## Release boundary

Review owns durable post-delivery requests, channel work and operator recovery. Notification owns a dedicated no-network acceptance adapter and the actual transactional inbox write. This does not activate automatic fulfillment, live email, live SMS, marketing campaigns, provider delivery receipts or review-attributed revenue.

`REVIEW_REMINDERS_ENABLED` defaults false. Durable scheduling from new delivery publications continues while processing is off; this differs deliberately from Cart's disabled activity observation. Processing and reasoned retry require the flag and a local/testing environment. `NOTIFICATION_REVIEW_REMINDER_TEST_ENABLED` additionally guards the adapter, including inbox simulation. Production fails closed even if both flags are accidentally enabled. No reminder calls generic `SendNotificationJob`, `EmailDriver` or a live SMS transport.

## Source timing and legacy compatibility

New requests store `source_version=2`, baseline provenance (receipt, supplied event, or scheduling-only baseline), original recipient user ID, originally eligible verified-phone HMAC, consent-notice version, original due time and fixed deadline. All are immutable. The due time is at least three days after the baseline. The deadline is exactly seven days after the original due time; requeue, late events, outages and retries cannot extend it. A scheduling baseline does not claim knowledge of historical physical delivery.

The additive migration does not backfill original rows. A pre-existing `sent_at` proves only that the old producer acknowledged Notification work; its external transport remains **unknown**. These rows are displayed as `legacy_transport_unknown`, and unsent legacy rows as `legacy_pending_unknown`. Neither is automatically replayed or eligible for operator retry. New channel acceptance never populates historical `sent_at`. Old serialized Review jobs cannot create new source snapshots or replay old email.

## Eligibility and channels

Delivery uses store → order → frozen global customer → request/channel locking. It rechecks active tenant, still-delivered order, unchanged order owner, active registered/unblocked/not-self-deleted customer and active/unblocked local tenant relationship. First-registration `users.tenant_id` remains attribution only. Any retained test delivery receipt **or** delivered test-history observation suppresses processing, even if a later editable status says delivered.

The owning Settings capability port must currently permit `customer.reviews.create`. This is purchase servicing: new-sales billing restrictions, catalog visibility and storefront maintenance are not borrowed from Cart. Query failures never imply permission. Products already reviewed by this tenant/customer are excluded regardless of review status or which order supplied that review. Duplicate order lines/variants for one product produce one invitation, matching the actual unique review rule.

- **IN_APP:** writes a real customer-owned, tenant-stamped transactional inbox notification through Notification's repository, in the same transaction as durable acceptance and work acknowledgement. It does not imply external delivery. The buyer's current English/Arabic preference determines localized copy; worker locale is unchanged.
- **SMS_TEST:** additionally requires explicit current `purchase_feedback` + SMS permission, matching notice, originally eligible and currently verified phone, and unchanged normalized contact HMAC. A phone verified only after scheduling cannot retarget old work. An original guest becoming registered does not manufacture an originally eligible phone snapshot. No email proof is inferred from generic `verified_at` or a non-null email.

`purchase_feedback=3` is a new independent consent purpose. Existing offer/cart choices and the notice version for their unchanged copy remain intact; no old choice grants the new purpose. The new purpose starts false until explicitly granted. Withdrawal before processing suppresses SMS while leaving the independently justified transactional inbox channel available.

## Acceptance, deduplication and privacy

Channel work is unique per tenant/request/channel. Notification acceptance keys are SHA-256 digests of the Review-specific versioned tenant/request/channel namespace. Existing `marketing_test_acceptances.channel` acts as a permanent acceptance-kind discriminator: 1=email test, 2=Cart SMS test, 3=Review transactional inbox, 4=Review SMS test. The Notification enum declares this closed set. A dedup collision must match the tenant and exact purpose/channel kind; an unexpired encrypted payload must also match purpose. A receipt from another feature is never accepted as Review success.

Receipt insertion, inbox write (when applicable), channel acceptance timestamp and attempt acknowledgement commit atomically. Post-insertion failure rolls back all those writes. Retrying does not create another inbox notification or test acceptance. Encrypted payloads retain no public contact surface and expire after one day through the existing central privacy cleanup, including inactive stores. Recipient-free tenant/key/kind tombstones remain after payload expiry.

## Recovery and operations API

Every request has a shared maximum of **five processing attempts across both channels**, not five new attempts per operator click. Channel work retains its own count and safe outcome/reason. Transient failures back off exponentially, capped at one hour, within the original fixed deadline. Exhausted work needs attention; terminal acceptance, suppression, expiry or exhausted budget cannot be reset. Expiry wins over a future backoff, and reconciliation finds expired active work even when its retry time has not arrived.

The existing five-minute tenant-aware reconciliation now repairs the dedicated channel workflow. New channel jobs carry tenant/work IDs only. Source scheduling dispatch failures leave committed work available for reconciliation. Default-off processing performs no transport work.

All tenant APIs require `auth:tenant-api`:

| Endpoint | Permission | Result |
| --- | --- | --- |
| `GET /api/tenant/v1/review-reminders` | `review-reminders.show` | Paginated safe request/channel summaries, enabled/test-only flags. |
| `GET /api/tenant/v1/review-reminders/{id}` | `review-reminders.show` | Safe summary, channel states and paginated attempt outcomes. |
| `POST /api/tenant/v1/review-reminders/{id}/retry` | `review-reminders.retry` | Reasoned retry of currently retryable failed channels; every eligibility rule runs again. |

IDs are request IDs. Standard `page`/`per_page` pagination caps page size at 100. Retry accepts a trimmed 3–500-character reason and prohibits submitted tenant/user, channel, budget or deadline overrides. Wrong-tenant IDs return 404. Staff without permission receive 403. Operator reasons are stored for audit but not echoed in public attempt histories because free text may contain sensitive information.

Summaries distinguish pending, retry, attention, expired, suppressed, completed and legacy-unknown states. `completed` means channel processing ended, not that an external message reached a recipient. Channels separately expose `in_app_available` or `accepted_test`. Neither is a conversion metric. APIs omit recipient IDs, contacts, content, hashes, raw exceptions and provider response bodies.

## Validation and activation

Focused coverage exercises real customer inbox reads and read/unread state, English/Arabic copy, tenant isolation, current consent/contact/owner checks, historical preservation, prior-product reviews and deduplication, broker loss, post-acceptance rollback/replay, shared attempt exhaustion, expiry during backoff, policy failure and production guards. Independent SQLite schema tests enforce the composite request/work/tenant foreign keys and prove reversible migration preserves original requests/purchases.

Working database migration and browser acceptance are separate reviewed steps. No reset/reseed is required. Live provider credentials, verified email transport, delivery-feedback processing and any future legacy replay policy remain outside this release.
