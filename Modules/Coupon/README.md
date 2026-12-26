# Coupon redemption history

`GET /coupons/{id}/redemptions` checks access to the coupon before validating filters. Tenant staff receive 404 for coupons outside their store. Admins can access coupons across stores.

`search`, `userId`, `orderId`, `invoiceId`, `status`, `amountRange` and `dateRange` support camel case and snake case. Status is `pending`, `confirmed` or `released`. Ranges contain two ordered bounds. A date without a time covers the whole last day. Positive `page` and `per_page` values are accepted, with a default page size of 10 and a maximum of 100.

## Checkout and replay

Coupon services coordinate reservation and settlement through separate coupon and redemption repositories. Confirming or releasing a pending receipt requires the same tenant, coupon and receipt ID. A repeated order must match the original buyer. An invoice replay also checks any recorded currency. Payment evidence falls back to the order link only for legacy attempts without an invoice ID.

See [checkout revalidation](Tests/Feature/CouponCheckoutRevalidationTest.php) and [redemption lifecycle tests](Tests/Feature/CouponRedemptionLifecycleTest.php).
