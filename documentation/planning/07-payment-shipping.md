# 07 — Payment Integration & Shipping Strategy

> **Project Context Note:** This project is a Laravel Modular Monolith Multitenancy E-commerce Marketplace using a Single Shared Database. Vendor admins have their own guard and can manage only their assigned vendor and tenant data. Vendors and vendor admins can belong to multiple tenants. All architecture, workflows, permissions, and module planning must respect these relationships and enforce strict tenant isolation.

## Payment Architecture Principles

1. **Never store sensitive payment data** in this system. Store only:
   - Provider transaction IDs and references
   - Payment status and metadata
   - Raw webhook payloads (for audit and replay)
2. **All financial calculations happen server-side** before payment intent creation.
3. **Idempotency keys** prevent duplicate charges from webhook retries.
4. **All payment state changes arrive via webhooks**, not redirect callbacks
   (which can be spoofed or missed).

---

## Payment Gateway Integration Strategy

### Supported Gateway Abstraction

Create a `PaymentGatewayInterface` contract:

```php
interface PaymentGatewayInterface
{
    public function createIntent(PaymentIntentDTO $dto): PaymentIntentResult;
    public function confirmPayment(string $providerIntentId): PaymentResult;
    public function refund(string $providerTransactionId, int $amountCents): RefundResult;
    public function handleWebhook(Request $request): WebhookEvent;
    public function verifyWebhookSignature(Request $request): bool;
}
```

Implement a driver per gateway:
- `StripeGateway implements PaymentGatewayInterface`
- `PayPalGateway implements PaymentGatewayInterface`
- `TapGateway implements PaymentGatewayInterface` (popular in MENA)
- `PaymobGateway implements PaymentGatewayInterface` (popular in Egypt)
- `CodGateway implements PaymentGatewayInterface` (cash on delivery — no-op)

### Gateway Selection
Tenant chooses their payment gateway in `payment_gateways` table.
`PaymentService` resolves the correct driver via:
```php
app(PaymentGatewayFactory::class)->driver($tenant->paymentGateway->provider)
```

### Credentials Storage
Gateway credentials (API keys, webhook secrets) must NEVER be stored in plain
text. Options:
- Encrypt at application level using Laravel's `Crypt::encrypt()` before storing
  in `payment_gateways.config` (json column)
- OR store references to a secrets manager (AWS Secrets Manager, HashiCorp Vault)
  and resolve at runtime

---

## Payment Flow

### 1. Payment Intent Creation
```
POST /api/user/orders/{order}/pay
  → PaymentService::createIntent($order, $gateway)
  → Gateway::createIntent(dto)
  → Store payment_intent record (status: pending)
  → Return {provider_specific_client_data} to frontend
```

### 2. Frontend Payment Confirmation
- Stripe: frontend uses `stripe.js` to confirm the intent with the `client_secret`
- Tap/Paymob: frontend redirects to hosted payment page; returns via redirect
- COD: no external step; order moves to confirmed immediately

### 3. Webhook Processing
```
POST /webhooks/{provider}
  → Verify webhook signature (reject if invalid → 403)
  → Store raw event in payment_events (with idempotency_key = provider_event_id)
  → If already processed (idempotency_key exists + processed=true) → return 200 (safe replay)
  → Dispatch ProcessPaymentWebhookJob (queued)
  → Return 200 immediately
```

### 4. Webhook Job Processing
```
ProcessPaymentWebhookJob
  → Parse event type
  → payment.succeeded:
      - Update payment_intents.status = succeeded
      - Create payments record (status = paid)
      - Confirm inventory reservations (reduce on_hand)
      - Confirm coupon redemption
      - Update order.status = confirmed, payment_status = paid
      - Fire OrderConfirmed event
  → payment.failed:
      - Update payment_intents.status = failed
      - Update order.payment_status = failed
      - Release inventory reservations
      - Fire OrderPaymentFailed event
  → refund.succeeded:
      - Update refunds.status = succeeded
      - Update order.payment_status = refunded (or partial_refund)
      - Fire RefundProcessed event
```

---

## Webhook Security

1. **Signature verification is mandatory** before any processing. Each gateway
   uses HMAC or RSA to sign webhook payloads.
2. **Webhook endpoint is public** (no auth guard) but must:
   - Verify signature
   - Accept only HTTPS
   - Apply `throttle:500,1` rate limiting
3. **Idempotency**: The `payment_events.idempotency_key` column has a UNIQUE
   constraint. Duplicate events return 200 without reprocessing.
4. **Retry handling**: If the job fails, it retries up to 3 times with backoff.
   Dead-letter queue captures permanently failed events for manual review.

---

## Refund Workflow

```
Tenant admin triggers refund
  → RefundService::initiate($order, $amount, $reason)
  → Validate: order.payment_status = paid
  → Validate: refund amount ≤ paid amount - already_refunded_amount
  → Create refunds record (status = pending)
  → Call Gateway::refund(provider_transaction_id, amount_cents)
  → Webhook confirms refund → update status, update order
```

Partial refunds are supported (for returns of specific items).

---

## Shipping Architecture

### Zone → Method → Rate Hierarchy

```
Tenant
  └── ShippingZone (e.g., "Egypt - Cairo", "UAE")
        └── ShippingMethod (e.g., "Standard Delivery", "Express")
              └── ShippingRate (e.g., flat_rate: EGP 30, or weight: EGP 5/kg)
```

Zone is matched by User's delivery address:
1. Check `shipping_zone_regions` for city match
2. Fallback to state match
3. Fallback to country match
4. If no zone matches → no shipping available for this address

### Rate Calculation

```php
ShippingCalculatorService::calculate($cart, $address):
  zone  = resolveZone($address)
  methods = zone->activeMethods()
  for each method:
    rate = method->rates
             ->where('min_order <=', cart.subtotal)
             ->where('max_order >=', cart.subtotal) // or null
             ->where('min_weight <=', cart.totalWeight)
             ->first()
    if is_free or cart.subtotal >= free_shipping_threshold:
        rate = 0
  return ShippingOptionCollection
```

### Carrier Integration

Phase 1: Manual tracking (tenant admin enters tracking number).
Phase 2: Carrier API integration (Aramex, FedEx, DHL, Bosta, etc.) via a
`CarrierInterface` abstraction:

```php
interface CarrierInterface
{
    public function createShipment(ShipmentDTO $dto): ShipmentResult;
    public function trackShipment(string $trackingNumber): TrackingStatus;
    public function cancelShipment(string $providerShipmentId): bool;
}
```

### Shipment Lifecycle

```
Order confirmed
    ↓
Shipment created (status: pending)
    ↓
Items picked and packed (status: picked → packed)
    ↓
Carrier pickup (status: dispatched)
    ↓
In transit — tracking events arrive (status: in_transit)
    ↓
Delivered (status: delivered)
    OR
    ↓
Returned (status: returned) → triggers return/refund flow
```

Each status change creates a `shipment_events` record.

### Tracking Webhook
Carriers send tracking updates to:
```
POST /webhooks/shipping/{carrier}
```
Following the same idempotency and queuing pattern as payment webhooks.

---

## Cash on Delivery (COD)

COD is a special payment method with no external gateway:
- `payment_gateways.provider = cod`
- On order placement: order.payment_status = `cod_pending`
- On delivery confirmation: tenant admin marks `payment_status = paid`
- `CodGateway::createIntent()` returns a no-op result immediately
- No webhook needed

---

## Multi-Currency (Future)

Phase 1: single currency per tenant (configured in `tenant_settings.currency`).
Phase 2: store all monetary values in the tenant's base currency; convert at
display time using exchange rates from a `currency_rates` table or external API.
