# Guest shopping and phone-first accounts

Guest baskets and cash-on-delivery checkout are available on the explicit `/api/user/v1/guest` surface. Tenant storefront settings expose `guest_checkout_enabled`, enabled by default for existing and new stores. Disabling it prevents new guest purchases but does not revoke existing receipts. Signed-in purchasing retains its existing payment methods.

## Ownership and access

`POST guest/session` returns a random 256-bit capability, valid for seven days. Only its SHA-256 hash is stored. Every lookup requires the resolved storefront tenant, unexpired session, and unregistered buyer. The token is sent as `X-Guest-Token`; it is never a JWT or accepted by account, wallet, loyalty, or administrative endpoints. Unknown, expired, or wrong-tenant capabilities return 404. Guest routes are rate limited.

An explicitly marked `users.is_guest` record owns the basket and purchase ledger without reserving an email/phone login identity or having a password. Contact details are separate `guest_phone`/`guest_email` fields. The existing checkout orchestration still calculates prices and taxes, validates stock, reserves inventory, splits orders by vendor and issues one invoice atomically. Orders persist `is_guest_checkout` for fulfillment and reporting even after account claiming. Vendor buyer-contact redaction remains in force.

## Eligibility

A valid shipping phone is required at checkout; email is optional. Only cash on delivery is eligible for guests. Wallet, loyalty, coupons, and gift cards require sign-in. Guest orders do not earn loyalty points, including after they are later claimed. Guest receipts and PDFs are accessible only through the owning guest capability for its lifetime. Save the PDF or claim purchases before the capability expires; cross-device SMS receipt recovery is not included in this release.

## Sign-in and claiming

Authenticated `POST cart/merge-guest` resolves the same-tenant guest capability, locks the source session/cart, adds its variants through CartService stock/pricing checks, then clears the source inside one transaction. Repeating a merge cannot duplicate source quantities. It does not attach purchases; that requires phone proof.

After a purchase, `POST guest/claim/request` issues a purpose-isolated, hashed phone OTP using the configured SMSMisr notification channel. `POST guest/claim` accepts the code and, for a new account, a confirmed password of at least ten characters. A verified phone links these session-owned orders/invoices to an existing account or converts the unregistered buyer to a phone-only account. Existing passwords are never changed by claiming. The guest capability is revoked and the buyer signs in normally. Invalid codes cannot transfer purchases. Claims require the owning capability as well as phone proof.

## Staff identities

Platform admins, tenant admins and vendor admins accept phone/password sign-in, with email and existing identifiers retained for compatibility. New/edited staff require a valid phone; email is optional. Tenant identity lookups stay scoped to the resolved store. Vendor staff phones are globally unique, matching the existing global vendor-staff login model. Existing email-only vendor staff retain login access until updated. Recovery accepts phone/email and dispatches SMS to accounts with a phone; email-only legacy accounts retain email recovery. Email invitations still require an email destination.

## Deployment and validation

Run additive migrations dated `2026_11_17` from Cart, VendorAdmin, TenantAdmin and Order before deploying the new clients. Configure SMSMisr and run the notification queue for real phone verification. No application bypass or demo OTP is added. The local MySQL service was unavailable during development; the new schema was applied to an isolated SQLite preview database. Focused PHPUnit tests cover tenant-bound tokens, account-route denial, expiry, phone-only sign-in, verified claims and checkout idempotency. Local preview screenshots must be labeled as seeded demonstration data, not production evidence.

```mermaid
flowchart LR
  Browse[Browse without account] --> Basket[Tenant-bound guest basket]
  Basket --> Choice{Sign in?}
  Choice -->|Yes| Merge[Merge basket into account]
  Choice -->|No| Contact[Delivery address and required phone]
  Contact --> COD[Eligible cash-on-delivery checkout]
  COD --> Invoice[Invoice and vendor orders]
  Invoice --> Receipt[Private browser receipt / PDF]
  Invoice --> Optional[Optional phone verification]
  Optional --> Claim[Attach purchases or create phone-only account]
```
