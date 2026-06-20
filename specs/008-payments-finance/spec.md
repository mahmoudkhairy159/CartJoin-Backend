# Payments & Finance

> **Status**: Draft
> **Phase**: 5
> **Feature ID**: 008

## Overview

This feature governs the full financial lifecycle of the platform: payment processing through an abstracted gateway layer (starting with Cash on Delivery and card payments), webhook-driven payment state management with idempotency, tax calculation and application at checkout, full and partial refunds that can be issued as cash or store credit, vendor commission calculation from confirmed order items, and settlement payout aggregation per vendor per period. All financial calculations use exact decimal arithmetic to prevent precision errors.

## Actors

| Actor | Guard | Primary Goal |
|-------|-------|--------------|
| Platform Admin | auth:admin | View cross-tenant payment health and financial summaries |
| Tenant Admin | auth:tenant-admin | Configure payment gateways, view transactions, initiate refunds, manage tax |
| Vendor Admin | auth:vendor | View their commission records and settlement payouts for the current tenant |
| Customer | auth:api | Initiate and complete payment for their orders |

## User Stories

- As a **Customer**, I want to pay for my order using the available payment method so that my order is confirmed.
- As a **Tenant Admin**, I want to configure which payment gateway my store uses so that customers can pay in the method I support.
- As a **Tenant Admin**, I want to initiate a full or partial refund for an order so that I can resolve customer complaints fairly.
- As a **Tenant Admin**, I want to view a breakdown of taxes collected per period so that I can comply with tax reporting requirements.
- As a **Vendor Admin**, I want to view my commission earnings and settlement payouts so that I know what I am owed.
- As a **Platform Admin**, I want to see a cross-tenant summary of payment activity so that I can monitor the platform's financial health.

## Functional Requirements

### Payment Gateway Abstraction

**REQ-008-001**: The payment system uses a provider-agnostic abstraction so that new payment gateways can be added without changing business logic. The initial supported gateways are Cash on Delivery and card payments via a major online payment provider.
- Acceptance: A Tenant Admin can switch their store from COD to card payments in their settings; checkout immediately uses the newly selected gateway without any code change required.

**REQ-008-002**: Each tenant configures their active payment gateway in their settings, including storing their gateway credentials in an encrypted form.
- Acceptance: A Tenant Admin enters their gateway API key; the key is stored encrypted and never returned in plaintext in any API response.

**REQ-008-003**: Raw card data, bank account numbers, and other sensitive payment credentials are never stored on the platform. Only provider-issued transaction references and identifiers are stored.
- Acceptance: Looking at any database table or API response reveals no card numbers, CVVs, or full bank account details — only provider transaction IDs and masked references.

### Cash on Delivery (COD)

**REQ-008-004**: For COD orders, payment is marked as pending at the time of order placement. A Tenant Admin manually confirms payment once the cash is collected at delivery.
- Acceptance: A COD order shows "payment pending" status. When the Tenant Admin marks delivery confirmed, the payment status changes to "paid" and the order lifecycle continues normally.

### Card Payment Flow

**REQ-008-005**: At checkout, the payment system creates a payment intent with the configured gateway and returns the necessary information to the customer's client to complete payment.
- Acceptance: A customer who clicks "Pay Now" receives a response containing the information needed to show a payment form or redirect to the payment provider's hosted page.

**REQ-008-006**: Payment state changes are processed exclusively through signed webhook notifications from the payment provider. Redirect callbacks from the payment page are never used to update payment status.
- Acceptance: A customer completing payment who closes the browser before the redirect completes still has their order confirmed correctly when the webhook arrives.

**REQ-008-007**: Webhook endpoints verify the provider's cryptographic signature on every incoming notification before processing any changes. Notifications with invalid signatures are rejected immediately.
- Acceptance: A test webhook sent without the correct signature is rejected with a 403 response and no order status is changed.

**REQ-008-008**: Webhook events are deduplicated using a unique event identifier stored with the payment event record. A duplicate webhook notification returns a successful response without reprocessing.
- Acceptance: The same "payment succeeded" webhook delivered twice by the provider results in the order being confirmed exactly once.

**REQ-008-009**: Payment webhooks are queued for processing and not handled synchronously; the webhook endpoint returns a 200 response immediately to the provider.
- Acceptance: A webhook request is acknowledged within one second regardless of how long the actual payment processing takes.

**REQ-008-010**: When payment confirmation is received, the system confirms the order, reduces on-hand inventory, confirms any coupon redemption, and sends the order confirmation communication to the customer.
- Acceptance: After a successful payment webhook, the order status changes to "confirmed," the reserved inventory is converted to sold, and the customer receives a confirmation email.

**REQ-008-011**: When payment failure is received, reservations are released, the coupon redemption is cancelled, and the order status is updated to reflect the failed payment.
- Acceptance: A failed payment webhook results in the cart items' inventory reservations being released and the order marked as "payment failed."

### Tax Calculation

**REQ-008-012**: Tenant Admins can define tax classes (such as Standard Rate, Reduced Rate, Zero Rate, and Exempt) and assign each product to a tax class.
- Acceptance: A Tenant Admin assigns food products to "Reduced Rate" and electronics to "Standard Rate"; checkout calculates different tax percentages for items in each category.

**REQ-008-013**: Tenant Admins can configure tax zones mapping geographic areas (countries, states, or cities) to tax rates, with different rates per tax class per zone.
- Acceptance: A Tenant Admin configures a 14% VAT rate for Egyptian customers and a 20% VAT rate for UK customers; orders to each destination are taxed at the correct rate.

**REQ-008-014**: Tax is calculated at checkout by resolving the delivery address to a tax zone, then applying the applicable rate for each item's tax class. Tax amounts are captured in the immutable order snapshot.
- Acceptance: An order containing a Standard Rate item and a Zero Rate item in the same tax zone shows tax only on the Standard Rate item; the Zero Rate item shows zero tax.

**REQ-008-015**: Tenants can configure tax as either inclusive (price shown includes tax) or exclusive (tax is added to the price at checkout). The display mode affects both storefront pricing and checkout totals.
- Acceptance: A tenant with inclusive tax mode shows "price includes VAT" on product pages; a tenant with exclusive tax shows a subtotal, then adds tax as a separate line at checkout.

**REQ-008-016**: Customers with a recorded tax exemption (for B2B use cases) pay zero tax on all order items regardless of the product tax class.
- Acceptance: A Tenant Admin creates a tax exemption for a business customer; that customer's checkout shows zero tax and the invoice displays their VAT registration number.

### Refunds

**REQ-008-017**: Tenant Admins can initiate a full or partial refund for any paid order. The refund amount cannot exceed the net paid amount minus any previously processed refunds.
- Acceptance: An order paid for $100 with a prior $20 partial refund can only have a further refund of up to $80; attempting to refund $90 returns a validation error.

**REQ-008-018**: Refunds can be issued back to the original payment method (for card payments, processed via the gateway) or as store credit added to the customer's wallet.
- Acceptance: A Tenant Admin initiates a $30 refund as store credit; the customer sees $30 added to their store credit balance immediately; no gateway transaction is needed.

**REQ-008-019**: Cash refunds via payment gateway are processed by submitting a refund request to the gateway and are finalized when the gateway's refund webhook arrives.
- Acceptance: A Tenant Admin initiates a $50 gateway refund; the refund shows "pending" until the gateway webhook confirms the refund, at which point it shows "completed" and the customer's bank receives the funds.

### Vendor Commission

**REQ-008-020**: When an order is confirmed, the system calculates a commission record for each vendor-sold item using the commission rate from the tenant-vendor relationship or its category/product overrides.
- Acceptance: An order containing one item from Vendor A at a 15% commission rate and one item from Vendor B at a 12% commission rate generates two separate commission records with the correct amounts.

**REQ-008-021**: Commission is calculated from the immutable order item price snapshot, not the current product price at the time of settlement.
- Acceptance: If a product price is lowered after an order is placed, the commission for that order item reflects the original order price, not the reduced current price.

**REQ-008-022**: Commission records are adjusted (not deleted and recreated) when a refund or return affects the associated order item.
- Acceptance: A partial refund for one item in a vendor's order creates an adjustment commission record reducing the vendor's earnings by the proportional commission amount; the original commission record remains unchanged.

### Settlement Payouts

**REQ-008-023**: Platform Admins or Tenant Admins can initiate a settlement that aggregates all confirmed commission records for a specific vendor within a defined accounting period into a payout record.
- Acceptance: A monthly settlement run for Vendor X on Tenant A aggregates all confirmed commissions from the month, deducts any adjustments from returns, and produces a single payout record showing the net amount owed.

**REQ-008-024**: Vendor Admins can view their settlement history and payout records for the current tenant.
- Acceptance: A Vendor Admin sees a list of monthly settlements showing the period, number of orders, gross commission, adjustments, and net payout amount for each period.

## Success Criteria

- A successful payment webhook results in the order being confirmed, inventory reduced, and the customer notified within 30 seconds of webhook receipt.
- A duplicate payment webhook does not double-confirm any order or double-reduce any inventory level.
- A payment gateway signature mismatch results in zero changes to any order, payment, or inventory record.
- Tax is calculated correctly per item based on the delivery address and product tax class, verified against known expected values for at least two different tax zones.
- A refund amount exceeding the available refundable balance is rejected before any gateway call is made.

## Tenant Isolation Rules

- All payment records, refunds, tax rates, commissions, and settlements are scoped to the tenant.
- Vendor commission records are dual-scoped: vendor identity AND tenant. A Vendor Admin can view only their own commissions on the current tenant.
- Payment gateway credentials are stored per tenant and encrypted; no cross-tenant credential sharing occurs.
- Tax zones, tax classes, and tax rates are defined per tenant and never shared.
- Refunds are validated against the specific tenant's order records; a Tenant Admin cannot initiate refunds for orders on a different tenant.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| PaymentGateway | Gateway configuration and encrypted credentials for a tenant | Yes |
| PaymentIntent | A pending payment attempt linked to an order | Yes |
| Payment | A confirmed payment record | Yes |
| PaymentEvent | A raw webhook payload with idempotency key | Yes |
| TaxClass | A category of tax treatment (Standard, Reduced, Zero) | Yes |
| TaxZone | A geographic area with associated tax rates | Yes |
| TaxRate | The applicable rate for a tax class in a tax zone | Yes |
| TaxExemption | A B2B customer exemption from tax | Yes |
| Refund | A record of a refund request and its status | Yes |
| Commission | A vendor earnings record per order item | Yes |
| Settlement | An aggregated payout record for a vendor over a period | Yes |

## Edge Cases

- A COD order that reaches "delivered" status without the Tenant Admin manually confirming payment must be flagged in a report; it does not auto-confirm.
- If the gateway refund API call fails, the refund record stays in "pending" state and a retry is attempted; the order is not marked refunded until the gateway confirms.
- A settlement that includes items from returned orders automatically includes the negative adjustment rather than requiring manual correction.
- Removing a tax zone that has associated orders in the archive does not delete historical tax records; the zone is deactivated, not deleted.

## Assumptions

- All monetary values are stored as exact decimal values (10 digits, 2 decimal places) and all arithmetic uses exact decimal operations to prevent floating-point errors.
- The platform supports COD as the default gateway for new tenants; additional gateways are configured by the Tenant Admin.
- Webhook retry behavior: failed webhooks are retried up to three times with exponential backoff; permanently failed events are moved to a dead-letter queue for manual review.
- A default tax class (Standard Rate with zero rate) is seeded for every new tenant; Tenant Admins configure actual rates in their tax zones.
- Settlement periods are calendar months by default; custom periods can be defined by agreement (not self-service in Phase 1).

## Dependencies

- **Requires**: 001-platform-multitenancy, 002-auth-authorization, 007-orders-inventory (orders must exist before payment), 004-vendor-marketplace (vendor commission rates from tenant-vendor relationship)
- **Enables**: 009-shipping-fulfillment (payment confirmation triggers fulfillment), 011-reporting-analytics (payment and revenue reports), 012-reviews-returns (refunds linked to returns), 013-gift-cards-loyalty (store credit issued as refund alternative)

## Out of Scope

- Multi-currency transactions (display conversion covered in 015-multi-currency-i18n; transaction-level multi-currency is out of scope)
- Cryptocurrency payment gateways
- Installment payment plans
- Automatic tax filing or remittance to tax authorities
