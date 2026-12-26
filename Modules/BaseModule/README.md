# Shared Laravel infrastructure

## Tenant page requests

Coupon batches and staff invitations use the same tenant-only page contract. Bosta
remittances extend it with an optional positive line ID, looked up in the staff
member's store. An unknown or foreign line produces an empty list.

Use positive integers for page and page size. Both snake case and camel case
are accepted for the size. Omitted sizes default to 15 and sizes above 100 are
capped. Malformed input returns the standard 422 validation response. Only
authenticated context determines the store and staff permissions.
