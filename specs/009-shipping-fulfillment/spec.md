# Shipping & Fulfillment

> **Status**: Draft
> **Phase**: 6
> **Feature ID**: 009

## Overview

This feature enables tenants to configure shipping zones, methods, and rates so that customers can receive shipping cost estimates during cart review and select a shipping option at checkout. Shipments are created as separate records from orders, supporting split fulfillment. Carrier integration provides an abstraction layer for connecting third-party delivery providers to automate label creation, rate fetching, and tracking status updates via carrier webhooks. Each tenant can configure their own carrier credentials.

## Actors

| Actor | Guard | Primary Goal |
|-------|-------|--------------|
| Platform Admin | auth:admin | View cross-tenant shipping configuration and shipment activity |
| Tenant Admin | auth:tenant-admin | Configure zones, methods, rates, carrier integrations, and manage shipments |
| Vendor Admin | auth:vendor | Create shipments and manage tracking for their vendor's fulfillment items |
| Customer | auth:api | View shipment status and tracking information for their orders |

## User Stories

- As a **Tenant Admin**, I want to define shipping zones by country, state, or city so that different regions get appropriate shipping options.
- As a **Tenant Admin**, I want to set flat rate and weight-based shipping methods within each zone so that shipping costs are accurate and predictable.
- As a **Tenant Admin**, I want to integrate with my preferred carrier so that I can generate shipping labels and receive live tracking updates automatically.
- As a **Customer**, I want to see available shipping options and costs at cart stage so that I know the total cost before committing to checkout.
- As a **Customer**, I want to track my shipment so that I know where my order is.
- As a **Vendor Admin**, I want to create a shipment and enter a tracking number for my items so that the order fulfillment record is complete.

## Functional Requirements

### Shipping Zones

**REQ-009-001**: Tenant Admins can define shipping zones by mapping geographic regions (countries, states, or cities) to a named zone. A destination address is matched to the most specific zone available.
- Acceptance: An address in Cairo, Egypt matches the "Egypt - Cairo" zone rather than the broader "Egypt" zone when both exist.

**REQ-009-002**: Zone matching follows a cascade: city match first, then state match, then country match. If no zone matches the delivery address, shipping is unavailable for that destination.
- Acceptance: A customer entering a city not mapped to any shipping zone sees a message that no shipping is available to their location.

### Shipping Methods and Rates

**REQ-009-003**: Each shipping zone can contain one or more named shipping methods (such as Standard Delivery, Express, and Free Shipping). Each method has one or more rate rules.
- Acceptance: The "Egypt" zone contains two methods: "Standard Delivery" and "Express"; each has its own price that appears as a separate option at checkout.

**REQ-009-004**: Rate rules can be flat-rate, weight-based, or conditional based on order subtotal range (minimum and maximum order amount).
- Acceptance: A shipping method configured as "free for orders over $100" shows a zero rate at checkout when the order subtotal exceeds $100 and a normal rate when it is below.

**REQ-009-005**: When a "free shipping" method is applicable (either as a configured method or triggered by a coupon), it overrides all other shipping costs for the order.
- Acceptance: A customer with a free-shipping coupon applied sees zero shipping cost regardless of the normally applicable zone and method rates.

### Shipping Estimation from Cart

**REQ-009-006**: Customers can request a shipping estimate from the cart by providing a destination (at minimum a country). Available methods and their rates are returned.
- Acceptance: A customer entering "Egypt" as their destination country sees the list of shipping methods available for Egypt with their respective costs before beginning checkout.

**REQ-009-007**: The shipping rate selected at the estimation stage is not locked in; the rate is recalculated server-side at checkout based on the confirmed delivery address.
- Acceptance: A customer who changes their delivery city between cart estimation and checkout receives the rate applicable to the new city, not the previously estimated rate.

### Shipments Lifecycle

**REQ-009-008**: A shipment record is created separately from the order record. One order can have multiple shipment records to support split fulfillment across different vendors or warehouses.
- Acceptance: An order with items from two vendors can have two shipment records — one created by each vendor's admin — each with its own tracking number and carrier.

**REQ-009-009**: Shipments follow a lifecycle: pending (created, awaiting dispatch), picked, packed, dispatched, in transit, delivered, and returned.
- Acceptance: A Tenant Admin creates a shipment at "pending" status, advances it through picked and packed as items are prepared, and marks it dispatched when handed to the carrier; the customer's order tracking updates at each stage.

**REQ-009-010**: Every shipment status transition is recorded as a shipment event with the timestamp and the actor who triggered the change.
- Acceptance: The shipment event history for an order shows a chronological log of each status change with date and staff member responsible.

**REQ-009-011**: Tenant Admins and Vendor Admins can add tracking numbers and carrier references to shipment records manually.
- Acceptance: A Tenant Admin enters a tracking number for a shipment; the customer can view this tracking number in their order detail and use it to track their delivery.

**REQ-009-012**: Customers can view the current status and tracking information for all shipments associated with their orders.
- Acceptance: A customer viewing their order sees each shipment's current status, tracking number, and carrier name.

### Carrier Integration

**REQ-009-013**: Carrier integration uses a provider-agnostic abstraction. All carriers implement the same interface regardless of their specific API.
- Acceptance: A Tenant Admin switching from Carrier A to Carrier B does not require any changes to the order or shipment workflow; only the tenant's carrier configuration is updated.

**REQ-009-014**: Tenant Admins can configure their credentials for one or more carrier providers. Each tenant manages their own carrier accounts independently.
- Acceptance: Tenant A's FedEx account credentials are completely separate from Tenant B's; changing one tenant's credentials does not affect the other.

**REQ-009-015**: When an integrated carrier is configured, the system can request real-time shipping rates from that carrier during cart estimation and checkout.
- Acceptance: A customer in the checkout flow sees live carrier rates retrieved from the configured carrier's API rather than static pre-configured rates.

**REQ-009-016**: When carrier tracking webhooks arrive, shipment events are created automatically and the shipment status is updated to reflect the carrier's latest tracking update.
- Acceptance: A carrier sends a "delivered" tracking event; the customer's shipment status changes to "delivered" automatically and the customer receives a notification.

**REQ-009-017**: Carrier webhooks use the same signature verification and idempotency pattern as payment webhooks. Duplicate or tampered webhook events are safely rejected.
- Acceptance: A duplicate "in transit" tracking event delivered twice results in exactly one shipment event record and no duplicate status notifications to the customer.

## Success Criteria

- A shipping estimate request from the cart returns applicable zone methods and rates within one second.
- Checkout correctly applies the shipping rate from the server-calculated zone and method, not from any client-submitted value.
- A shipment created manually with a tracking number becomes immediately visible in the customer's order view.
- A carrier tracking webhook updates the shipment status in under 30 seconds and notifies the customer.

## Tenant Isolation Rules

- All shipping zones, methods, rates, and shipments are fully scoped to the tenant. Tenants configure their own shipping infrastructure independently.
- Carrier credentials are stored per tenant in encrypted form; one tenant's carrier configuration cannot be accessed or used by another tenant.
- Vendor Admin shipment operations are dual-scoped: vendor identity AND current tenant. A Vendor Admin can only create and manage shipments for their vendor's items on the current tenant.
- Customer shipment views are scoped to their tenant and their user account; they cannot view shipments from orders placed on other tenants.

## Key Entities

| Entity | Description | Tenant-Scoped? |
|--------|-------------|----------------|
| ShippingZone | A named geographic area with delivery availability | Yes |
| ShippingZoneRegion | A geographic mapping (country/state/city) for a zone | Yes |
| ShippingMethod | A named delivery service within a zone (Standard, Express) | Yes |
| ShippingRate | Pricing rules for a method (flat, weight-based, conditional) | Yes |
| Shipment | A physical dispatch record linked to an order | Yes |
| ShipmentEvent | A log entry for each shipment status change | Yes |
| ShippingProvider | A carrier integration configuration with encrypted credentials | Yes |

## Edge Cases

- An order where all items are virtual or digital products should skip shipping selection entirely at checkout.
- A shipment in "dispatched" or later status cannot be reverted to an earlier status.
- When a carrier returns an error during rate fetching, the system falls back to the manually configured static rates for that zone.
- If a carrier webhook references a tracking number that does not match any shipment record, the event is logged but silently discarded.

## Assumptions

- Phase 1 supports manual tracking entry; automatic carrier API integration is Phase 2 within this feature.
- Flat-rate per-order shipping is the default rate type; weight-based rates require variant weight data to be populated in the product catalog.
- A "free shipping threshold" for a method is set as a minimum order amount rate condition with a zero rate; it is not a separate concept.
- Carrier credential encryption uses the same application-level encryption used for payment gateway credentials.
- Split fulfillment (multiple shipments per order) is supported from the data model but the UI for creating multiple shipments in one workflow is a Phase 2 enhancement.

## Dependencies

- **Requires**: 001-platform-multitenancy, 002-auth-authorization, 007-orders-inventory (orders must exist for shipments to be created)
- **Enables**: 008-payments-finance (shipping cost applied to order total), 012-reviews-returns (return shipments tracked as a separate shipment record type)

## Out of Scope

- Same-day or on-demand delivery integrations
- Route optimization or dispatch scheduling
- Customs and international duties calculation
- Shipping label generation and printing (may be added as a carrier-specific Phase 2 feature)
