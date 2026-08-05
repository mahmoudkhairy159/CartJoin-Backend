# Quickstart: Verifying the Commission Implementation

> Re-planned 2026-08-05. Each scenario maps to a requirement in spec.md.
> Run against a seeded local environment with at least: one tenant, one
> approved `tenant_vendors` row, one vendor-owned product, and one paid order.

## Scenario 1 — REQ-057-004/005: deterministic resolution and trace

```bash
curl -s "http://localhost:8000/api/tenant/v1/commissions/preview?vendor_id=7&product_id=12&category_id=3&amount=115.00&tax_amount=1.50&quantity=10&currency_id=1" \
  -H "Authorization: Bearer <tenant-admin-jwt>"
```

Expect: `data.resolution.source` names the winning tier, `data.resolution.rule_id`
is the matching rule, and `data.resolution.trace` lists every tier consulted
with a reason. Deactivate the product rule and repeat — the source must fall
back to `category_rule`, then `vendor_rule`, then `tenant_rule`, then
`vendor_contract`, then `platform_default`, in that order.

Ambiguity check (should fail loudly, not silently pick one):

```bash
php artisan tinker
>>> // two active tenant-wide rules, same priority
>>> app(\Modules\Commission\App\Contracts\CommissionServiceInterface::class)->resolveRate(1, 7);
# Expect: AmbiguousCommissionRuleException naming BOTH rule ids.
```

## Scenario 2 — REQ-057-006/007: base components and money

With defaults (`tax_treatment = exclusive`, `include_shipping = false`) and a
line of `line_total = 115.00`, `tax_amount = 1.50`, `quantity = 10`:

```bash
php artisan tinker
>>> $svc = app(\Modules\Commission\App\Contracts\CommissionServiceInterface::class);
>>> $svc->preview(1, 7, ['amount' => '115.00', 'tax_amount' => '1.50', 'quantity' => 10, 'currency_id' => 1]);
```

Expect: `line_tax = 15.00`, `line_net = 100.00`, `commission_base = 100.00`,
and at a 12.50% rate `commission_amount = 12.50` — as **strings**, never
floats. Set `commission.base.tax_treatment=inclusive` and repeat: the base
becomes `115.00`. A `fixed` rule of `50.00` against a base of `20.00` must
return `20.00` (capped), never a negative vendor position.

## Scenario 3 — REQ-057-009/010: capture and idempotency

```bash
php artisan tinker
>>> $order = \Modules\Order\App\Models\Order::find($orderId);
>>> event(new \Modules\Order\App\Events\OrderConfirmed($order));
>>> event(new \Modules\Order\App\Events\OrderConfirmed($order));   // replay
>>> \DB::table('order_item_commissions')->where('order_id', $orderId)->count();
# Expect: exactly one row PER VENDOR-OWNED order item — the replay adds nothing.
```

Then edit the winning `CommissionRule`'s `value` and re-query the row: every
snapshot column (`commission_value`, `commission_percentage`,
`commission_rule_id`, `resolution_source`, `resolution_trace`, `currency_id`,
`commission_base_amount`) must be unchanged. History is not rewritten.

Verify the constraint itself is doing the work:

```bash
php artisan tinker
>>> \DB::table('order_item_commissions')->insert([... duplicate tenant_id + order_item_id ...]);
# Expect: an SQL integrity-constraint violation — idempotency is enforced by the database,
# not only by an application check.
```

## Scenario 4 — REQ-057-012/013/014: refund clawback through the shipped port

```bash
php artisan tinker
>>> // Confirm the port Refund already calls is bound:
>>> app('commission.refund-clawback');
# Expect: a RefundClawbackHandler instance (before this feature, a BindingResolutionException).

>>> $refunds = app(\Modules\Refund\App\Contracts\RefundServiceInterface::class)
...     ->initiate($order, [['order_item_id' => $itemId, 'quantity' => 1]], '57.50');
>>> app(\Modules\Refund\App\Contracts\RefundServiceInterface::class)->markSucceeded($refunds[0]);

>>> \DB::table('commission_adjustments')->where('refund_id', $refunds[0]->id)->get();
```

Expect: one **negative** adjustment per refunded line, proportional to
`(refund_items.amount + refund_items.tax_amount) ÷ original.gross_amount`,
typed `refund`, carrying `order_item_commission_id` and a `metadata` trace.
The original `order_item_commissions` row must be byte-identical to before.

Idempotency and the cap:

```bash
>>> app(\Modules\Refund\App\Contracts\RefundServiceInterface::class)->markSucceeded($refunds[0]);
# Expect: rejected by Refund's own status machine; and even if replayed,
# UNIQUE (refund_id, order_item_id) blocks a second adjustment.

>>> // Repeated partial refunds totalling more than the line:
>>> \DB::table('commission_adjustments')->where('order_item_commission_id', $cid)->sum('amount');
# Expect: |sum| never exceeds the original commission_amount.
```

## Scenario 5 — REQ-057-016: manual adjustment

```bash
curl -X POST http://localhost:8000/api/tenant/v1/commission-adjustments \
  -H "Authorization: Bearer <tenant-admin-jwt>" -H "Content-Type: application/json" \
  -d '{"vendor_id": 7, "currency_id": 1, "amount": "-5.00", "type": "goodwill", "reason": "Late delivery goodwill"}'
# Expect: 201, actor_type/actor_id set to the acting tenant admin.

curl -X POST http://localhost:8000/api/tenant/v1/commission-adjustments \
  -H "Authorization: Bearer <tenant-admin-jwt>" -H "Content-Type: application/json" \
  -d '{"vendor_id": 7, "currency_id": 1, "amount": "0", "type": "goodwill"}'
# Expect: 422 — zero amount AND missing reason, in the {errors, message, statusCode} envelope.

curl -X POST http://localhost:8000/api/tenant/v1/commission-adjustments \
  -H "Authorization: Bearer <tenant-admin-jwt>" -H "Content-Type: application/json" \
  -d '{"vendor_id": 7, "currency_id": 1, "amount": "-5.00", "type": "refund", "reason": "x"}'
# Expect: 422 — `refund` is a system-only type.
```

## Scenario 6 — REQ-057-019: vendor dual scoping

```bash
curl -s http://localhost:8000/api/vendor/v1/commissions \
  -H "Authorization: Bearer <vendor-admin-jwt>" -H "X-Tenant-ID: 1"
# Expect: only this vendor's rows, in this tenant workspace only.

curl -s -o /dev/null -w "%{http_code}\n" http://localhost:8000/api/vendor/v1/commissions/<another-vendors-id> \
  -H "Authorization: Bearer <vendor-admin-jwt>" -H "X-Tenant-ID: 1"
# Expect: 404 (never 403).

curl -s -o /dev/null -w "%{http_code}\n" http://localhost:8000/api/vendor/v1/commissions \
  -H "Authorization: Bearer <vendor-admin-jwt>" -H "X-Tenant-ID: <tenant-not-approved-for-this-vendor>"
# Expect: 404 at ResolveVendorTenantMiddleware — not a filtered-empty 200.

curl -s -o /dev/null -w "%{http_code}\n" -X POST http://localhost:8000/api/vendor/v1/commissions \
  -H "Authorization: Bearer <vendor-admin-jwt>" -H "X-Tenant-ID: 1"
# Expect: 405 — no write route exists on the vendor surface.
```

Also confirm `resolution_trace` is **absent** from vendor payloads (it can
disclose other vendors' rule configuration) while `resolution_source` is present.

## Scenario 7 — REQ-057-021: settlement aggregation and immutability

```bash
php artisan tinker
>>> $svc = app(\Modules\Commission\App\Contracts\CommissionServiceInterface::class);
>>> $a = $svc->settlementTotals(1, 7, 1, '2026-08-01', '2026-08-31');
>>> $b = $svc->settlementTotals(1, 7, 1, '2026-08-01', '2026-08-31');
# Expect: $a == $b, and net == SUM(commission_amount) + SUM(adjustments.amount). No row changed.

>>> $svc->markSettled(1, 7, 1, '2026-08-01', '2026-08-31');
>>> $svc->markSettled(1, 7, 1, '2026-08-01', '2026-08-31');   // idempotent
>>> // attempt to mutate a settled row:
# Expect: SettledCommissionMutationException. A post-settlement correction must be
# a new compensating CommissionAdjustment.
```

## Scenario 8 — no regression in the modules Commission hooks into

```bash
php artisan test --testsuite=Commission
```

```bash
php artisan test --testsuite=Refund --testsuite=Order --testsuite=Payment
```

Both must be green: Commission adds a binding to a port Refund already calls
and a listener on an event Order already dispatches — neither shipped module's
code is modified, so neither suite may change behaviour.
