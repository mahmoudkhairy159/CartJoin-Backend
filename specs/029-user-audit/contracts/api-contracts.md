# API Contract Deltas: User Module — Compliance Audit

## User surface (`api/user/v1/...`) — new endpoints

| Route name | Before | After |
|---|---|---|
| `GET /me/addresses` | Did not exist | Lists the authenticated customer's own addresses |
| `GET /me/addresses/{id}` | Did not exist | Shows one of the authenticated customer's own addresses; 404 if it belongs to another user |
| `POST /me/addresses` | Did not exist | Creates a new address for the authenticated customer |
| `PUT /me/addresses/{id}` | Did not exist | Updates one of the authenticated customer's own addresses; 404 for a foreign address |
| `DELETE /me/addresses/{id}` | Did not exist | Deletes the address; clears the owning user's default pointer if it referenced this address |
| `POST /me/addresses/{id}/set-default-shipping` | Did not exist | Sets this address as the customer's default shipping address |
| `POST /me/addresses/{id}/set-default-billing` | Did not exist | Sets this address as the customer's default billing address |
| `POST /me/fcm-token` (`setFcmToken`) | Controller method exists, unreachable (no route) | Removed entirely, per Clarifications — FCM tokens remain owned by the Auth module surface |

## Admin / Tenant surfaces

No changes — address management is self-service (`user-api`) only, per Clarifications.

## Existing User CRUD (all three guards)

No changes — confirmed already fully compliant.
