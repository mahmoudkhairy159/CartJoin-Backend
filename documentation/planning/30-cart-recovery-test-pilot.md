# Bounded cart recovery test pilot

This is a default-off implementation slice of plan 26. It is not a live campaign engine, email delivery, conversion attribution or a recovered-revenue report. No working database migration or production activation is part of this checkpoint.

## Source facts

With `CART_RECOVERY_ENABLED=true`, successful signed-in buyer cart mutations record a monotonic `buyer_action_revision`, UTC action time and explicit test provenance. Existing carts are not backfilled. GET/list, price recalculation, shipping estimates, checkout clearing and lazy expiry do not record buyer activity. Mutations serialize store → cart; nested reorder/remove calls observe one outer action. First registration `users.tenant_id` is never used as merchant ownership or changed.

The tenant-aware maintenance scan runs every five minutes and considers new observed actions idle for at least 60 minutes. One immutable episode per tenant/cart/action/channel freezes the cart fingerprint, contact HMAC, consent notice and a deadline exactly 24 hours after the observed action. No plain recipient, product title, token or basket price is serialized into queued work. The SMS test message asks the buyer to check current prices and availability.

## Processing and suppression

Jobs contain tenant/work IDs only. Delivery retains store → cart → global buyer → work locks; buyer locking serializes against consent withdrawal. Checkout retains the same store/cart boundary before placing orders. The worker checks all of these again before acceptance:

- Recovery enabled; active store, sales entitlement and no storefront maintenance.
- Non-test source; existing unchanged/nonempty/unexpired cart and exact buyer ownership.
- Active published product/variant, positive current price, currently permitted vendor offer and enough stock at the exact oldest active checkout location, through Inventory’s read-only `CheckoutStockReadInterface`. Stock at inactive or secondary locations cannot make the basket eligible. Missing location/balance fails closed without creating either. Unknown stock or producer failures fail closed.
- Non-guest active global account, no global block/self-deletion, active/unblocked local tenant relationship.
- Current tenant + cart-recovery + channel consent at the same notice version.
- SMS-specific `phone_verified_at`, normalized current phone and unchanged contact HMAC. Generic `verified_at` is insufficient. Email has no supported explicit proof and is not scheduled.
- No retained tenant order attempt at or after the action, using Order's `CartRecoveryPurchaseReadInterface`; inclusive same-second/unknown timing is conservatively suppressive. Cancelled, unpaid or test attempts are suppression signals only, never marketing conversions.
- At most one accepted test per tenant/customer in a rolling 24 hours; at most three processing attempts per episode; immutable absolute deadline.

All unavailable facts and query/transport errors prevent acceptance. Transient errors use five-/ten-minute backoff and the same deadline. Exhausted work enters operator attention. Terminal suppression/expiry/acceptance cannot be forced through an operator retry. A reasoned retry only accelerates a retryable failed episode with remaining budget, and every check runs again.

## Guarded transport and retention

`NOTIFICATION_MARKETING_TEST_ENABLED=true` is additionally required. The dedicated Notification adapter is hard-disabled outside local/testing and never calls generic SMS, email, push or notification drivers. A unique tenant/delivery key and encrypted test payload are committed atomically with acceptance. A crash or duplicate queue job cannot create another acceptance. Payloads expire after one day; an hourly central privacy-cleanup job nulls encrypted recipient content, including inactive stores while retaining recipient-free dedup tombstones. Scheduler/queue operation is required for timely pruning.

The message language comes from the buyer's persisted preferred-language enum; unsupported languages fall back to English copy without changing worker locale. This mechanism records local test acceptance only. It makes no claim that an external provider accepted/delivered a message or that a later purchase came from it.

## Operator API and UI

- `GET /api/tenant/v1/cart-recovery` — `cart-recovery.show`, page size capped at 100.
- `POST /api/tenant/v1/cart-recovery/{work}/retry` — `cart-recovery.retry`, required 3–500-character reason; tenant/user body fields prohibited. Budget, source facts and deadline cannot be reset.

The response exposes current-store references/status/reasons/attempts/deadlines and test acceptance time. It omits global contact, customer identity, contact/cart hashes and first-signup attribution. Wrong-tenant IDs return 404. Custom ACL is used; owner flags are not a permission bypass. Tenant UI shows explicit empty/disabled/loading/error states and paginates rather than treating the first page as a full campaign report.

## Acceptance coverage and remaining work

Focused tests cover no historical/GET activity, real quantity/removal actions, immutable episodes, duplicate/dispatch repair, withdraw-before-worker, changed cart/contact, purchase-after-enqueue, local blocking, explicit contact proof, test sources, fixed deadlines, bounded errors/reasoned retries, billing/maintenance/vendor/stock suppression, buyer language, payload expiry, production transport rejection and tenant RBAC/isolation.

Live provider integration, verified email marketing, campaign authoring/audience previews, multi-step campaigns, transport delivery feedback/complaints, purpose-level retention policies, retained-fact funnels/cohorts and credible conversion attribution remain separate roadmap work. Do not enable this pilot in production or describe the whole growth phase as complete.

### Narrow privacy-cleanup exception

The test acceptance table retains tenant ownership. Only the Notification-owned expiry infrastructure job runs without tenancy and calls `TenantContextInterface::central`: it selects bounded ID-only chunks, nulls only already-expired encrypted payloads (rechecking expiry in each UPDATE), and retains dedup keys. It never decodes, returns or logs recipient content. Each 200-row batch is transactional and independently recoverable; retries safely resume after a failed batch. This exception prevents tenant suspension from holding personal test payloads indefinitely and does not authorize campaign reads or business writes across tenants. Active/inactive/deleted-store and batch-failure tests cover it.
