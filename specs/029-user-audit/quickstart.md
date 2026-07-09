# Quickstart: Verifying the User Module Audit

## Scenario 1: Address CRUD

1. As a Customer, create an address — expect 201 and the new address in a subsequent list call.
2. List addresses — expect only this customer's own addresses.
3. Attempt to view/update/delete another customer's address ID — expect 404.

## Scenario 2: Default address selection and delete-cleanup

1. Set an address as default shipping — expect `User.default_shipping_address_id` to update.
2. Delete that same address — expect the delete to succeed and `User.default_shipping_address_id` to become `null`.
3. Set a different address as default billing, leave it in place — expect it to remain set after unrelated operations.

## Scenario 3: `setFcmToken` dead code resolved

1. Confirm no route in `Modules/User/routes/user-api.php` references `setFcmToken`.
2. Confirm `documentation/modules/user.md` accurately states FCM tokens are owned by the Auth module surface, with no lingering unreachable code in User.

## Scenario 4: No regression

1. Run `Modules/User/tests/Feature` (`php artisan test Modules/User`) — all cases pass.
2. Manually exercise User CRUD across all three guards, tenant-scoping/ownership 404 behavior, profile/image/language/preferences self-service endpoints, and export/import — confirm identical behavior to pre-audit.
