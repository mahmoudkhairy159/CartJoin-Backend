# Coupon redemption history

`GET /coupons/{id}/redemptions` checks access to the coupon before validating filters. Tenant staff receive 404 for coupons outside their store. Admins can access coupons across stores.

`search`, `userId`, `orderId`, `invoiceId`, `status`, `amountRange` and `dateRange` support camel case and snake case. Status is `pending`, `confirmed` or `released`. Ranges contain two ordered bounds. A date without a time covers the whole last day. Positive `page` and `per_page` values are accepted, with a default page size of 10 and a maximum of 100.
