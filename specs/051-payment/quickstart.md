# Verifying payment processing

The August 2026 gateway split introduced separate manual and online payment flows. Cash on delivery (COD) and bank transfer use staff confirmation. Paymob uses verified provider evidence. The test suite uses isolated records, simulated gateway responses and local HTTP requests.

Use a test environment with an isolated database. Confirm that no cached Laravel configuration overrides the test connection. Run these commands from the backend root.

## REQ-051-002 — Invoice checkout

Follow the [order checkout fixture](../050-order/quickstart.md). The authenticated buyer submits `POST /api/user/v1/checkout` with an idempotency key. Use `payment_method` to select the configured provider. The checkout response groups child orders under an invoice.

- With `cod`, the payment and affected orders await confirmation. The buyer has no hosted redirect.
- For a hosted payment, use the test adapter. Check the pending payment and intent before applying the simulated outcome. Never send fixture payment details to a live gateway.
- A failed manual intent or payment insert must leave no partial attempt. A new attempt after recovery records the full amount once.

## REQ-051-006 — Manual capture

Use a tenant operator with the relevant payment grant and a buyer who owns the invoice.

| Action | Local HTTP operation | Expected result |
| --- | --- | --- |
| Confirm COD | `POST /api/tenant/v1/payments/{payment}/approve` | The payment becomes paid. A repeat approval creates no second payment. |
| Upload bank proof | `POST /api/user/v1/payments/{payment}/proof` with a multipart `proof` file | The payment awaits approval. The stored path stays private. |
| Accept the proof | `POST /api/tenant/v1/payments/{payment}/approve` | The payment becomes paid. Check the related order states and queued settlement. |
| Reject a separate proof | `POST /api/tenant/v1/payments/{payment}/reject` with a `reason` | The payment awaits confirmation again and the previous proof is cleared. The buyer can upload a replacement. |
| Attempt manual approval of a hosted payment | `POST /api/tenant/v1/payments/{payment}/approve` | HTTP 409 for an unavailable manual action. A payment outside the caller's store returns 404. |

## REQ-051-003/004 — Webhook receipts and retries

Use [WebhookProcessingTest](../../Modules/Payment/Tests/Feature/WebhookProcessingTest.php) for the local Paymob fixtures. The public endpoint is `POST /api/webhooks/payments/paymob`.

- A matched payment with invalid verification returns HTTP 400. An empty payload returns 422.
- A verified delivery can return 200 before the queued state transition finishes. Check the stored event, the payment and the related orders after processing. A replay must leave one receipt and one dispatch.
- An unmatched event stays quarantined without a tenant or dispatch. Repeating it returns 200 while retaining the same unprocessed record.
- Only a unique receipt collision counts as a duplicate. Other integrity errors must fail the request so a later delivery can retry. A recovered payment must be stored before any handler can use it.

## REQ-051-008 — Zero total

Check the zero-total fixture in [PaymentServiceTest](../../Modules/Payment/Tests/Feature/PaymentServiceTest.php). The resulting payment uses `system_credit` with amount `0.00` and status `paid`. No external collection is necessary.

## REQ-051-001 — Private credentials

Use `GET /api/tenant/v1/payment-gateways` with an authorized test operator. Verify that gateway resources omit the stored configuration and credential values.

## REQ-051-005 — Currency mismatch

Use the unsupported-currency case in the payment service tests. The service raises the currency mismatch before contacting a hosted provider. Manual gateways do not require a hosted provider currency list.

## Regression checks

```bash
php vendor/bin/phpunit Modules/Payment/Tests/Feature/WebhookProcessingTest.php Modules/Payment/Tests/Feature/PaymentServiceTest.php
php vendor/bin/phpunit --testsuite Payment,Invoice,Order
```

Checkout orchestration lives in [Invoice](../../Modules/Invoice/Tests/Feature/CheckoutServiceTest.php). Include the invoice and child order suites when changing payment publication or settlement.
