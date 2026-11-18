# Global customer registration and recovery

The CartJoin Platform offers a phone-first customer account independent of any store. A verified central account can subsequently use its credentials at eligible tenant storefronts. This feature does not add cross-domain browser SSO, automatically join stores, or merge guest purchases.

## Registration flow

```mermaid
sequenceDiagram
    participant Customer
    participant Platform
    participant Auth
    participant Worker
    participant User
    Customer->>Platform: Phone number
    Platform->>Auth: POST registration/challenges
    Auth->>Auth: Normalize, throttle, lock destination, create opaque challenge
    Auth-->>Platform: 202 challenge ID and timing
    Auth->>Worker: Encrypted job containing challenge database ID only
    Worker->>Auth: Generate transient code and retain its HMAC
    Worker-->>Customer: Explicit local test delivery
    Customer->>Platform: Code, name, strong password
    Platform->>Auth: POST register
    Auth->>Auth: Lock challenge and verify purpose, expiry, attempts, delivery
    Auth->>User: Create verified global customer with null origin
    Auth->>Auth: Consume proof and issue central JWT in same transaction
    Auth-->>Platform: 201 display name, token and lifetime
```

No usable `users` row exists before successful proof. Registration creates no `tenant_customers` relationship. `users.tenant_id` remains null permanently for this signup source, including after later store visits; `registered_from=platform` records the source. First-registration statistics must report these customers as Platform-origin rather than attributing their first purchase or later sign-in to a registration store.

The verified phone and normalized phone are identical. Email and user-selected username are not accepted during this phone-first flow; a random central username is generated. The name is 2–120 characters. Passwords are 8–128 characters with uppercase/lowercase Latin letters, a digit and a symbol, and confirmation is required. Password hashing uses the existing User model setter.

## API contract

All paths below are beneath `/api/platform/v1/customer`; they are intentionally tenant-neutral and use the standard API envelope. Responses carry `Cache-Control: no-store`. Supply `Accept-Language: en` or `ar` for messages; the challenge retains that language for queued delivery and the initial customer preference.

| Method and path | Request | Success |
|---|---|---|
| POST `/registration/challenges` | `{phone}` | 202 `data:{challenge_id, expires_in_seconds:300, resend_after_seconds:60}` |
| POST `/register` | `{challenge_id,code,name,password,password_confirmation}` | 201 `data:{name,token,expires_in_minutes}` |
| POST `/forgot-password` | `{identity}` where identity is phone or email | 200 generic message, including unknown/ineligible accounts, cooldown and unavailable delivery |
| POST `/reset-password` | `{identity,code,password,password_confirmation}` | 200 success message; no JWT; customer signs in again |

The existing `/login` and `GET/DELETE /session` endpoints remain available. Platform recovery does not require or infer a tenant. Do not spoof a store header to enable recovery. Body `tenant_id` is prohibited. Registration completion also prohibits body phone/email, so callers cannot change the proved destination.

Invalid/expired/exhausted/replayed proofs return 422 with `errors.code`. An existing identity is never overwritten: after valid phone proof, unavailable registration returns 422 with `errors.phone` directing the customer to sign in or recover. Validation failures use the existing field-error envelope. Signup unavailable delivery returns 503. Signup cooldown and request abuse return 429 with `Retry-After`. Recovery request identity existence is not disclosed; request rate limits apply independently of account existence.

## Proof, concurrency and abuse rules

- Six-digit cryptographically generated codes expire 300 seconds after challenge issuance. Five wrong guesses exhaust the proof. Failed guesses commit their counters before the rejection response.
- Resending uses the same request endpoint after 60 seconds. It rotates the opaque public ID and code, invalidating previous registration challenges and recovery codes for that destination/purpose.
- Request limits are five per destination/purpose/hour and twenty per IP/purpose/hour, plus endpoint minute limits. Destination keys are normalized and HMACed. Rotating opaque IDs does not reset these limits.
- `customer_verification_challenges` is central, with a unique `(destination_hash,purpose)` row. Database row locks serialize resends and completion. Code validation, account/password mutation and proof consumption share one transaction. Concurrent completions therefore cannot consume the same proof twice; global phone uniqueness independently prevents duplicate accounts.
- Destination is encrypted at rest; only HMACs are stored for destination lookup and code comparison. OTP/password are never returned by public endpoints or retained in queued payloads.
- Signup and password-reset purposes are separate. An existing guest, blocked, deleted or merchant-created identity is not overwritten by registration. Recovery does not reactivate a blocked/deleted account or alter tenant attribution, memberships, balances or purchases.
- Recovery retains the target customer ID and credential token version. A changed password, blocked/deleted state or changed destination invalidates the old proof. Successful reset revokes prior JWTs and deletes legacy user OTPs in the same transaction.
- Delivery jobs carry only an integer challenge ID, run on `critical`, and attempt delivery once. Failure clears the code hash and never leaves usable proof. Retry is an explicit resend after the cooldown; a provider exception is not retained/logged with a code-bearing cause. Duplicate jobs cannot send a second code for the same issued challenge.
- Queued delivery restores the challenge language temporarily and restores the worker's prior language in `finally`, preventing locale leakage between jobs.
- Hourly `auth:prune-customer-challenges` removes challenges expired for more than one day. Outbox retention is shorter and independent.

## Delivery is explicitly simulated until provider access is ready

New global registration/recovery does not activate live SMS or SMTP merely because credentials exist. SMS uses the existing private `SmsTransportInterface` test adapter only in `local`/`testing`, with `notification.test_sms_enabled` and the customer SMS OTP setting enabled. Production rejects test delivery even when flags are accidentally enabled.

Email recovery uses a separate encrypted five-minute local test outbox only when `AUTH_TEST_CUSTOMER_EMAIL_ENABLED=true` and the application environment is `local`/`testing`. It does not call SMTP, SES or a public email service. Default is disabled. No HTTP outbox reader exists.

Authorized local development can inspect synthetic messages using `notifications:read-test-sms {phone}` or `auth:read-test-customer-email {email}`. Both are explicitly marked simulations. Use a private persistent cache when the worker and reader are separate processes. Never publish code-reader output, credentials or verification codes in client guides/screenshots. Live provider activation is a separate reviewed feature.

## Later store access

Existing `InitializeCurrentTenant` and `TenantCustomerService` resolve the trusted storefront and create the relationship idempotently. They never use signup origin as the commerce scope and never reset existing local restrictions. The same central credentials can sign in at two stores; orders, addresses, payments, wallet, loyalty and notifications remain independently authorized by store/customer. Wrong or conflicting context and local denial remain 404.

Existing guest-purchase claiming remains a separate ownership-verified operation. Merely registering a matching phone does not disclose or transfer guest purchases.

## Implementation boundaries and verification

Auth owns challenge persistence, purpose checks, delivery jobs/adapters, public lifecycle requests/controllers and abuse limits. User owns the central registration/recovery port, identity writes and password/token-version mutation. Storefront owns global purchase discovery; its routes and tenant storefront design are unchanged.

Focused coverage lives in `GlobalCustomerRegistrationTest` and `GlobalCustomerRecoveryTest`: no account before proof; null origin; no eager membership; two-store enrollment/local denial; destination/purpose/replay/expiry/attempt/rate limits; real rollback after identity/password writes; credential revocation; stale proofs; production test-adapter denial; encrypted expiring outboxes; and actual Arabic worker delivery/preference/locale restoration. Existing central login, User and guest-shopping regressions verify integration boundaries.
