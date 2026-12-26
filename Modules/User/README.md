# Customer identity and store relationships

[Central registration](App/Services/CentralCustomerRegistrationService.php) manages the customer identity. [TenantCustomerService](App/Services/TenantCustomerService.php) manages the relationship to one store. Store access changes must preserve the customer’s relationships with other stores.

[Profile and relationship tests](Tests/Feature/CustomerWriteIntegrityTest.php) cover rejected writes and image cleanup after commit. [Account disposition](App/Services/CustomerAccountDispositionService.php) requires persisted case evidence before resolving the request. [Disposition tests](Tests/Feature/CustomerDispositionIntegrityTest.php) cover rejected proof, resolution and erasure. Use the protected [Auth](../Auth/README.md) account path for customer requests.
