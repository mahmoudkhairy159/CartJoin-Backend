# Research: Review Module Implementation

> **Revised 2026-08-06** — R2 (and its relaxation of verified-purchase)
> has been **retracted**: `Order` is fully implemented. New R6/R7/R8
> cover the now-required verification lookup, post-delivery email, and
> notifications.

## R1 — Confirming the missing `auto_approve` column

**Decision**: Add `tenant_settings.review_auto_approve` (boolean,
default `false`) via a new migration.

**Evidence**: `grep -n "auto_approve"
Modules/Tenant/Database/migrations/2026_06_20_010000_create_tenant_settings_table.php`
returns no match — the doc's claimed column doesn't exist. The only
comparable column present is `vendor_product_auto_publish`.

**Rationale**: Mirrors the naming convention of the already-real
`vendor_product_auto_publish` column — consistent per-tenant boolean-
flag naming across the codebase.

## R2 — [RETRACTED 2026-08-06] Relaxing verified-purchase enforcement

**Original decision (2026-07-11)**: relax `is_verified_purchase` to
always `false` because "`Order` (050) has zero real data."

**Why retracted**: The premise was never verified against the codebase.
Direct inspection shows `Order` is fully implemented:

- `Modules/Order/App/Models/OrderItem.php` — real model; the model's own
  docblock documents the `order_items.product_id → products.vendor_id`
  join, and the row carries `tenant_id`, `product_id`, `order_id`,
  `user_id` (via the parent order).
- `Modules/Order/App/Enums/OrderStatus.php` — real enum with
  `DELIVERED = 'delivered'`.
- `Modules/Order/App/Events/OrderDelivered.php` — real event.
- Full `Controller → ServiceInterface → Service → Repository → Model`
  stack, factories, and 7 migrations including `order_items`.

**Lesson for future specs**: "build what's real, defer what isn't" only
works if "what's real" is actually confirmed by reading the module
folder — not inferred from the roadmap phase or a backlog tier. The
prior draft inferred `Order`'s absence from Tier ordering instead of
checking `Modules/Order/`. This revision corrects the downstream
requirement (R6), the post-delivery email (R7), and notifications (R8)
that the false premise had suppressed.

**Replacement decision**: Enforce verified-purchase for real (see R6);
set `is_verified_purchase = true` on every successfully submitted
review.

## R3 — Vendor dual-scoping via join, no denormalized column

**Decision**: A Vendor Admin's own-product reply capability resolves
`vendor_id` via `reviews.product_id → products.vendor_id`, not a
denormalized `vendor_id` column on `reviews` itself.

**Evidence**:
`Modules/OrderReturn/App/Repositories/ReturnRequestRepository.php::whereOwnedByVendor()`
already does exactly this join (`order_items → products` on
`products.vendor_id`) for returns. The same pattern applies here via
`reviews.product_id → products.vendor_id`.

**Rationale**: Avoids adding a denormalized FK when the relationship is
already derivable via an existing join, keeping schema changes to the
true gap (the missing `auto_approve` column) rather than adding
convenience columns unprompted by the doc.

## R4 — Pre-moderation as the safer default

**Decision**: `tenant_settings.review_auto_approve` defaults to `false`
(pre-moderation).

**Evidence**: The `reviews.status` column itself already defaults to
`pending`, per the existing migration — consistent with treating
moderation as the default posture.

**Rationale**: Resolves the doc's own open decision #1 ("default
moderation mode?") toward the option that's both safer (prevents
unmoderated content from appearing immediately) and consistent with the
schema's own existing default.

## R5 — No anonymous display names in this MVP

**Decision**: Reviews show the reviewer's real display name; no
anonymization feature is built.

**Rationale**: Resolves the doc's own open decision #2. Internal
identity is already fully retained via the `user_id` FK regardless of
what's shown publicly — anonymization would be a presentation-layer
addition, not a data-model requirement, and isn't needed to close the
confirmed implementation gap this spec addresses.

## R6 — Verified-purchase enforcement query (new)

**Decision**: On `submit()`, validate the supplied `order_item_id` by a
single join: `order_items` (on `id = order_item_id`, `user_id`-bound
through `orders.user_id`, `tenant_id`-bound, `product_id`-bound) joined
to `orders` requiring `orders.status = 'delivered'`. Only then set
`is_verified_purchase = true`.

**Evidence**:
- `order_items` has `order_id`, `tenant_id`, `product_id`, `variant_id`
  (`Modules/Order/.../create_order_items_table.php`).
- `orders` carries `user_id` and `status`; `OrderStatus::DELIVERED` is
  the string `'delivered'`.
- The `OrderItem::product()` relation and the model docblock confirm
  `order_items.product_id` is the right join key for the reviewed
  product.

**Rationale**: This is exactly the doc's verified-purchase rule
(*"`order_item_id IS NOT NULL` AND order status = delivered"*) and its
MVP acceptance criterion (*"review requires a delivered order line
reference; one review per line; verified badge automatic"*),
implemented against real data. No fabrication.

**Edge handling**: If `order_item_id` is missing → 422 "verified
purchase required". If the line's order isn't `delivered`, or belongs to
another user/tenant, or is for a different product → 422 with a
specific reason. The `(tenant_id, product_id, user_id)` unique
constraint still backstops "one review per line/product".

## R7 — Post-delivery review-request email (new)

**Decision**: Listen on `Modules\Order\App\Events\OrderDelivered` with a
queued listener that schedules a `SendReviewRequestJob`, delayed by 3
days (doc's Business Rules: *"Minimum 3 days after delivery before
review request email fires"*). The job is idempotent per order
(re-dispatch of `OrderDelivered` does not duplicate the reminder) and
skips lines the user has already reviewed (by `order_item_id`).

**Evidence**: `OrderDelivered` is a real `Dispatchable` event already
raised on the delivered transition; the `Modules/Notification` module
is real and is the documented channel for the reminder.

**Alternatives considered**:
- Send at request time of delivery — rejected; the doc mandates a 3-day
  delay, so a delayed queued job is the only correct mechanism.
- Poll via a scheduled task — rejected; the event is already dispatched,
  so an event-listener + delayed job is cleaner than a periodic sweep.

**Rationale**: Restores a capability the prior draft wrongly deferred.
Goes on the `default` queue with a 3-day release delay; tracks a guard
(e.g. a `review_request_reminder_sent` flag on the order, or a
deduplication check against existing dispatched jobs) so a retry of
`OrderDelivered` is a no-op.

## R8 — Moderation/reply notifications wiring (new)

**Decision**: Wire the doc's Notifications table through
`Modules/Notification`:

| Trigger | Recipient | Channel |
|---|---|---|
| Review submitted (pending) | Tenant admin | database, push |
| Review approved / rejected | Reviewer | database |
| Merchant/vendor replies | Reviewer | email |
| Post-delivery review request | Reviewer | email (3 days after delivery) |

**Evidence**: `Modules/Notification` is real and already the platform's
notification surface; the doc's Notifications table specifies these
triggers/channels directly.

**Rationale**: Restores the notification capability the prior draft left
unbuilt. Notifications are dispatched from the Service layer (not the
controller) so they fire identically across surfaces and tests.
