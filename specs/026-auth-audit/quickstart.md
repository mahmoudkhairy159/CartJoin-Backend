# Quickstart: Verifying the Auth Module Audit

Manual/integration verification scenarios for a human running `/speckit.implement` on this spec later.

## Scenario 1: Enumeration parity (login)

1. For each of Admin/Tenant/Vendor guards: submit login with a nonexistent identity, then with a valid identity + wrong password.
2. Expect identical HTTP status, error shape, and message for both requests.
3. Confirm a valid identity + valid password still logs in successfully with the unchanged response shape.

## Scenario 2: Enumeration parity (forgot-password)

1. For each of the four guards: submit forgot-password with a nonexistent identity, then with a valid identity.
2. Expect identical response shape/status ("if this account exists...") for both.
3. Confirm the valid-identity case still results in an OTP/reset email being sent (verify via `Mail::fake()`/`Notification::fake()`).

## Scenario 3: Lockout normalization

1. For each of the four guards: submit 3 consecutive failed login attempts for the same account.
2. Expect the 4th attempt to be rejected with the lockout response, identical in shape across all four guards.
3. Confirm this is a change in behavior specifically for User (previously never locked) and a threshold change for Admin/Vendor (previously 5).

## Scenario 4: Route-level rate limiting

1. Exceed the configured request rate on `login`, `otp/verify`, `forgot-password`, and `otp/resend` for each guard.
2. Expect HTTP 429 once the limit is exceeded, independent of the account-level lockout state.

## Scenario 5: Layer-bypass fixes and OTP comparison

1. Trigger `SocialAuthController::callback()` for a new and an existing social-login user — expect identical outcome to before, confirm via test assertions that the Repository (not the model directly) was used.
2. Trigger `Vendor/PasswordResetService::resetPassword()` — expect identical outcome, confirm Repository usage.
3. Submit a correct OTP and an incorrect OTP — expect pass/fail outcomes unchanged; confirm `hash_equals()` is used in the diff.

## Scenario 6: No regression on unaffected flows

1. Run the new `Modules/Auth/tests/Feature` suite (`php artisan test Modules/Auth`) — all cases pass.
2. Manually exercise refresh, logout, profile show/update, FCM-token registration, and delete-account for all four guards — confirm identical behavior to pre-audit.
