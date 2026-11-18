# Business Rules

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

## Platform Rules

- Platform admins require roles and permissions for every protected platform action.
- Authorized platform admins can access cross-tenant data through the central TenantContextInterface boundary and explicit repository predicates.
- Tenant admins require tenant-scoped permissions for every protected tenant action.
- Customer identities are global. `users.tenant_id` is immutable nullable first-registration attribution only. Each store resolves its own context and private customer relationship; global login never shares another tenant's commerce records.
- Support tickets use a polymorphic creator model and can be reviewed by platform admins.
- Notification delivery can target users, tenant admins, platform admins, topics, or broadcasts.

## Tenant Rules

- Platform tenant suspension follows the existing suspended-tenant allowlist. Subscription delinquency separately restricts new sales and expansion while preserving authorized servicing; it never changes the tenant's active flag.
- Tenant admins inherit only the permissions explicitly granted by their tenant role.
- A tenant admin cannot grant permissions they do not themselves hold.
- Tenant branches map to physical locations and are used by inventory locations and shipping origin resolution.
- `tenant_settings` defines per-tenant commerce behavior (currency, tax, payment gateway, guest checkout toggle).

## Vendor Rules

- **Vendors are global organizations** with no `tenant_id`. A vendor can associate with multiple tenants via `tenant_vendors` pivot.
- **Vendor admins** use the dedicated `auth:vendor-api` guard with their own `vendor_admins` table. They are NOT Users and NOT tenant admins.
- A vendor admin can manage multiple tenants. Each request is scoped by `X-Tenant-ID` header, validated against an approved `tenant_vendors` row.
- A vendor's products are storefront-visible on a tenant only when `tenant_vendors.status = approved` (status int `2`).
- A tenant admin controls vendor approval, suspension, and commission per `tenant_vendors` row — independent of the vendor's global active flag.
- A platform admin can deactivate a vendor globally (`vendors.is_active = 0`), removing visibility from all tenants simultaneously. (Note: `vendors` uses `is_active`, **not** a `status` column — only the `tenant_vendors` pivot carries a status, an int enum: `1=pending, 2=approved, 3=suspended, 4=rejected`.)
- `tenant_vendors` status transitions are state-machine-guarded (`pending→approved|rejected`, `approved→suspended`, `suspended→approved|pending`); illegal transitions return **422**, never silently no-op.
- `vendor_documents` status (`1=pending|2=approved|3=rejected`) is admin-only — the vendor portal uploads documents but cannot set their verification status.
- Vendor products require tenant admin approval before publication when `tenant_settings.vendor_product_auto_publish = false`.
- A vendor admin can never approve their own vendor application on any tenant.
- `vendor_payout_accounts` is scoped per `(vendor_id, tenant_id)` — different payout configs per tenant relationship. The pair is unique; a duplicate (even under a validation/insert race) returns **422**. The settlement reference is masked in list responses and on the tenant read-only surface; `is_verified` is admin-only.
- Vendor admin data queries are always dual-scoped: `WHERE vendor_id = auth.vendor_id AND tenant_id = current_tenant`.

## Catalog Rules

- Category trees support up to 5 levels of nesting.
- Product SKUs must be unique within a tenant: `UNIQUE(tenant_id, sku)`.
- Product slugs must be unique within a tenant: `UNIQUE(tenant_id, slug)`.
- A product is only storefront-visible when: `status = active`, `published_at <= NOW()`, at least one active variant with `price > 0` exists.
- When vendor features are enabled: additionally `tenant_vendors.status = approved` for the product's vendor.
- A product is only purchasable when additionally: at least one variant has `available > 0` in inventory (or `allow_backorder = true`).
- Flash sale prices must be lower than the variant's regular price.
- Only one active flash sale can apply to a given variant at any moment.
- When a flash sale `sold_count` reaches `stock_limit`, the sale price no longer applies even if the campaign window is still active.
- Banners only display between `starts_at` and `ends_at` for the configured placement.

## Pricing & Promotion Rules

- All catalog, cart, checkout, refund, and settlement amounts are calculated server-side.
- Price resolution order is: base variant price, price list, flash sale, automatic promotion, coupon, tax.
- Promotion stacking is tenant-configured and must be explicit: exclusive, priority, best discount, or combinable.
- Vendor-funded promotions require vendor approval and must record commission impact.
- Public price cache keys include tenant, locale, currency, User segment, product/variant, and promotion state.

## Cart Rules

- A cart can contain products from one tenant only. Mixed-tenant carts are forbidden.
- Cart items reference `product_variants`, never parent products.
- Price snapshots are recorded at add-time but must always be re-validated server-side at checkout.
- Cart expiry: 7 days for authenticated Users (configurable).
- Only authenticated Users can have a cart — there is no guest/session cart support (`carts.user_id` is NOT NULL, no `session_id` column).

## Coupon Rules

- Coupon codes are unique per tenant: `UNIQUE(tenant_id, code)`.
- All coupon eligibility checks must be performed server-side at checkout, regardless of any client-submitted discount values. Client values are ignored.
- Eligibility checks: active flag, validity window, global usage limit, per-user usage limit, minimum order amount, product/category restrictions, first-order-only flag.
- Discount types: percentage (capped at `max_discount_amount`), fixed amount, free shipping.
- `used_count` is incremented atomically using `DB::table()->increment()` to prevent race conditions.
- Coupon redemption is marked `pending` at order placement and `confirmed` only after payment succeeds.

## Checkout & Order Rules

- Checkout requires an authenticated User and an `Idempotency-Key` header; the idempotency identity lives on the **invoice** (`UNIQUE(tenant_id, user_id, idempotency_key)`) — a replay returns the original invoice without re-charging.
- One checkout creates **one order per vendor group** under **one umbrella invoice** (`orders.invoice_id`), issued in the same transaction; per-order totals are allocated so they always sum exactly to the cart total. The buyer has no direct order surface — history is the invoice surface and cancellation runs through it.
- Each order belongs to at most one vendor: checkout stamps `orders.vendor_id` from the vendor group (2026-09-05). `NULL` means the order holds tenant/platform-owned products. Vendor-surface order visibility is decided by `orders.vendor_id` (not derived through order items or live product ownership); `order_items.vendor_id` / `invoice_items.vendor_id` are always populated and only govern line-level redaction.
- Inventory reservations are created atomically at checkout using a DB-level UPDATE. If any reservation fails due to insufficient stock, checkout is aborted.
- Reservation TTL is 15 minutes. Expired reservations are released by a scheduled job.
- Orders are created with `status = pending`. They become `confirmed` only after payment is confirmed.
- Order totals are calculated server-side at checkout time. They are **immutable** after the order is placed.
- Every order status transition is recorded in `order_status_history` with the actor reference.
- Orders cannot be cancelled after `shipped` status without triggering a return/refund workflow.
- Cancelling a `paid`/`partial_refund` order triggers a refund initiation automatically (idempotent, gateway call after commit).
- Wallet/gift-card/loyalty tenders are cart-level authorisations that checkout splits into **per-order legs**, proportional to each vendor order's payable remainder and exact to the cent, so `gift_card_total + wallet_total + external_payment_due = payable_total` on every order. Capture/consume, release, refund restoration, commission and settlement all act on that order's own leg. A stale Wallet hold that no longer fits the orders' remainders is refused (tender-mismatch) rather than silently truncated.
- Guest checkout is **not** supported — every cart and checkout requires an authenticated User.

## Inventory Rules

- Inventory balances are tracked per `(variant, location)`.
- `available = on_hand - reserved`. Oversell prevention is enforced at the DB level.
- Every stock change (in, out, adjustment, transfer, return) creates an `inventory_movements` record for the audit log.
- Manual adjustments require an `inventory_adjustments` record with reason and admin actor reference.
- Low-stock threshold alerts fire when `available` drops at or below `low_stock_threshold`.

## Payment Rules

- Sensitive payment data (card numbers, bank account details) is never stored in this system.
- Only provider references, event metadata, statuses, and raw webhook payloads are stored.
- Payment state changes are confirmed by the authority appropriate to the gateway's kind, never by a redirect callback:
  - **Online** gateways (Paymob) — a signature-verified webhook, and nothing else.
  - **Manual** gateways (COD, bank transfer) — an authenticated Tenant Admin action, with `confirmed_by` recorded. There is no webhook to wait for.
- Webhooks must pass signature verification before any processing (Paymob HMAC is computed over the provider's documented field concatenation, not the raw body).
- Webhook events are deduplicated using `payment_events.idempotency_key` (UNIQUE) — tenant-scoped (`{tenant}:{provider}:{event}`) for matched events, `orphan:`-prefixed for quarantined ones.
- A checkout charges the **umbrella invoice once** (`payments.invoice_id`, `order_id` NULL); every approve/reject/webhook transition mirrors `payment_status` onto **all** child orders. `orders.status` is only ever moved by the PaymentSucceeded/PaymentFailed listeners calling `confirmOrder()`/`failOrder()` per order.
- COD orders move to `payment_status = paid` only after a tenant admin marks the cash collected.
- Bank-transfer orders require the buyer to upload proof (`pending_approval`), then a tenant admin approves or rejects it; a rejection returns the payment to `awaiting_confirmation` and permits a re-upload (the buyer is notified with the invoice number and reason).
- An invoice with zero external payment due (fully covered by coupon, gift card, loyalty, or store credit) is settled by a synthetic `system_credit` capture so it still reaches `paid` through the normal path. The distinct gateway label keeps phantom cash collections out of revenue reports.

## Refund, Returns & RMA Rules

- A return request is tenant-scoped and may include only order items from the requesting User's order.
- Vendor admins can view or respond only to return/refund lines for their own vendor and current tenant.
- Refund amount cannot exceed captured amount minus **all non-failed** prior refunds — `pending` and `manual_pending` rows reserve their amount, so an in-flight refund cannot be double-spent.
- On a shared invoice payment, the refund can never exceed the **order's own** remaining total (`grand_total − reserved`), even when the shared payment is larger; sibling orders never see each other's own order-linked payments.
- A shared payment reports `refunded` only after **every** sibling order is fully refunded — until then it stays `partial_refund`.
- Refunds allocate against the order's payments (order-linked and invoice-level) oldest-first, under `lockForUpdate()`, one refund header per payment leg; each allocation is split pro-rata across lines with a separate `amount` (net) and `tax_amount`, rounding distributed only to lines with headroom.
- Refunds against a manual gateway are committed `manual_pending` and settled by an explicit tenant admin action with `settled_by` recorded — requiring webhook confirmation for COD or bank transfer would make those refunds impossible to complete.
- Partial refunds and partial returns are allowed only up to the remaining refundable quantity and amount.
- Return refunds use **inspected** quantities, never requested ones.
- Restocking after return approval creates inventory movements and preserves the original sale movement.
- Refund-to-wallet creates append-only wallet ledger entries; online gateway refunds are confirmed through webhooks.
- **Refund dispatch and its downstream cascade are deliberately not one transaction.** Money that has already moved externally cannot be rolled back locally; a cascade failure after a successful dispatch raises a `Log::critical` reconciliation incident rather than reverting local state into disagreement with reality.
- A placed order's totals are never mutated to reflect a refund. `refunded_total` and per-line `refunded_amount`/`refunded_qty` carry the correction; the frozen totals remain contractual history.

## Shipping Rules

- Shipping rates are resolved from: tenant config → shipping zone (matched by address) → shipping method → rate conditions.
- Shipping rate conditions can filter by min/max order amount and min/max cart weight.
- A `free_shipping` method rate overrides all other methods when the cart qualifies.
- Shipment records are created separately from order records. A single order may have multiple shipments (split fulfillment).
- Tracking numbers and carrier references are stored per `shipments` record.
- Every shipment status change creates a `shipment_events` record.

## Marketplace Finance Rules

- Commission is calculated from immutable order item snapshots, not current product price.
- Default vendor commission comes from `tenant_vendors`; category/product overrides must be priority ordered.
- Settlements group one vendor and one tenant relationship for one accounting period.
- Refunds, chargebacks, returns, and manual corrections create adjustment rows instead of rewriting closed settlements.
- Vendor payout credentials are encrypted and scoped to `(vendor_id, tenant_id)`.
- Vendor admins can view settlements and payouts only for their vendor in the active tenant.

## Search, CMS & Recommendation Rules

- Search indexes never mix visible documents across tenants without tenant filters.
- Vendor products are indexed and recommended only when the vendor is approved for the tenant.
- Public CMS responses return only published content for the resolved tenant and locale.
- Draft CMS preview requires tenant-admin authentication.
- Recommendations use tenant-local signals only and must exclude inactive, unpublished, suspended-vendor, or restricted products.

## Support, Media & Import/Export Rules

- Support tickets are tenant-scoped and actor-scoped; vendor admins see only tickets involving their vendor and active tenant.
- Media attached to tenant-owned records includes `tenant_id`; private media uses signed URLs.
- Vendor uploads validate both current tenant and `vendor_id` before attachment.
- Imports validate each row with tenant-aware and vendor-aware rules.
- Export files are generated asynchronously, stored privately, and delivered through expiring signed URLs.

## Reporting Rules

- Report queries must read from finalized transactional tables only.
- Report endpoints never mutate business records.
- Report data is always tenant-scoped for tenant admin endpoints.
- Platform admin report endpoints return aggregate data across tenants.
- Heavy aggregation queries are pre-computed by daily scheduled jobs into `commerce_report_snapshots`.
- Dashboard widget data is cached for 5 minutes per tenant.
- Vendor dashboards are dual-scoped by vendor and tenant.
- Audit logs record actor guard, actor ID, tenant ID, vendor ID where applicable, action, target, IP, user agent, and safe before/after metadata.

## Store/Marketplace capabilities and platform billing

`tenant_settings.vendor_marketplace_enabled` is the canonical persisted mode switch. Store mode sells tenant-owned offers; Marketplace requires an eligible package and approved active tenant–vendor relationships. Public offers, cart writes, checkout and vendor approvals enforce these rules server-side. Downgrading cannot bypass approved vendors, published vendor catalog or unsettled order, return, refund, commission and payout obligations. See [Subscription](modules/subscription.md) for versioned contracts, quotas, billing exceptions and assisted onboarding.

- Vendor-document expiry is independent of verification. Expired evidence cannot be newly approved. File/type/expiry changes require re-review; generic create/update rights do not grant approve/reject rights, and vendor identity cannot be reassigned on an existing evidence row. No expiry means unknown, never permanent validity.
