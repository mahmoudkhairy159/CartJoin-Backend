# [BUG] Queued capture uses mutable product ownership and category

**Module:** Commission
**Category:** bug
**Severity:** high
**Priority:** P1
**Status:** open
**Confidence:** high

**Location(s):**
- `Modules/Commission/App/Actions/CreateOrderItemCommissionAction.php:35-52`
- `Modules/Commission/App/Listeners/OnOrderConfirmedListener.php:54-67`

**Related specs:**
- `specs/057-commission/spec.md:141-168`

## Description

The queued capture derives vendor and category from the current Product row rather than a frozen order-item ownership/category snapshot.

## Evidence

Product deletion causes capture to skip; reassignment before the queued listener executes attributes the historic sale to the new vendor/category and resolves a different rule.

## Expected behavior

Commission is calculated from immutable sale-time vendor, product, category, price, discount, and tax evidence.

## Actual behavior

Mutable catalog state decides whether revenue exists and who receives or owes it after the order is confirmed.

## Why it matters

Vendor liability can be misdirected, historic reports drift, and catalog edits become financial mutations.

## Root cause

OrderItem does not snapshot all commission attribution fields, so Commission performs a live product hop.

## Reproduction / Failure scenario

Confirm an order, change the product's vendor before the listener runs, then process the job. The commission is written for the new vendor.

## Suggested direction

Freeze attribution on OrderItem/order financial evidence at checkout and make Commission consume only those trusted snapshots. Define a recovery policy for legacy rows lacking them.

## Tests required

- Product vendor/category changes after confirmation do not affect capture.
- Product deletion does not erase commission eligibility.
- Legacy missing snapshots produce an explicit recovery case.

## Affected modules

- Order, Product, Vendor, and Reports.

## Dependencies / Related findings

- `BUG-011-category-reports-rewrite-history-from-current-products.md`

## Recommendation

Move vendor/category attribution into immutable Order evidence.

## Acceptance criteria

- Capture performs no mutable Product lookup for financial attribution.
- Replayed capture produces the same vendor, rule, base, and amount.
