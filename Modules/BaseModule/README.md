# Shared Laravel infrastructure

## Tenant page requests

Coupon batches and staff invitations use the same tenant-only page contract. Bosta
remittances extend it with an optional positive line ID, looked up in the staff
member's store. An unknown or foreign line produces an empty list.

Use positive integers for page and page size. Both snake case and camel case
are accepted for the size. Omitted sizes default to 15 and sizes above 100 are
capped. Malformed input returns the standard 422 validation response. Only
authenticated context determines the store and staff permissions.

## Shared repository contract

BaseService uses CrudRepositoryInterface for paginated reads, lookup, creation, update and deletion. CustomBaseRepository implements this contract with Eloquent and applies the existing tenant predicate. A domain repository can extend the contract with specific operations and bind that interface in its own provider. The shared contract has no global default model. Bindings for different aggregate types must stay distinct.

The create path returns a model or false, lookup returns a model or null, and write failures retain their previous false or null outcomes. BaseService translates those outcomes at the service boundary.
