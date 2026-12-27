# Customer sessions

The platform and storefront expose the same signed-in customer's sessions through the user guard. Both list endpoints accept a positive integer `page`. Pages contain up to 20 sessions, newest first. The query is restricted to unexpired, unrevoked sessions for the authenticated user and current token version. Responses use `Cache-Control: no-store` and omit session hashes, tokens and account identifiers.

See [PlatformCustomerSessionTest](Tests/Feature/PlatformCustomerSessionTest.php) for both routes, pagination and private field checks.

## Contact validation

Storefront and platform recovery accept a phone number or email in `identity`. Older callers can send `phone` when `identity` is absent. Platform requests still prohibit `tenant_id`. Invalid contact fields return HTTP 422 before lookup or delivery. Messages follow the request language. An unsuccessful contact change prompts the customer to check their password and use a different contact. Administrators see separate guidance about verified contact changes.

[CustomerContactValidationTest](Tests/Feature/CustomerContactValidationTest.php) covers both surfaces, malformed fields, the legacy alias and localized feedback.
