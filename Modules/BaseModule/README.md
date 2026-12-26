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

## Service and repository bindings

Register the service and its repository under their domain interfaces in
the module provider. Both `BaseServiceInterface` and `CrudRepositoryInterface`
are generic contracts. The container has no application-wide implementation
for either. [The binding test](Tests/Feature/ServiceRepositoryBindingTest.php)
checks repository dependencies throughout the module tree.

## Spreadsheet operations

[PlatformSpreadsheetJobRepository](App/Repositories/PlatformSpreadsheetJobRepository.php)
requires a positive administrator ID for both exports and import previews.
Status reads also check the operation type. A preview ID cannot retrieve a
workbook. User exports additionally check the requester guard and the resolved
store, with a separate path for personal data requests.

[The shared queue handler](App/Jobs/Concerns/ProcessesSpreadsheetRequests.php)
serializes work for each job ID, locks a matching operation, and checks writes
before declaring success. The workers recheck permissions before generating
files and clean up private workbooks on failure. A cancelled preview insert
leaves no staged file. See the [admin receipt tests](../Admin/Tests/Feature/AdminSpreadsheetOwnershipTest.php)
and [customer export tests](../User/Tests/Feature/UserSpreadsheetOwnershipTest.php).

## Module documentation

Start with the [application overview](../../README.md). For a domain change, check its service interface, provider, scoped repository and feature tests together. The domain notes below link directly to the relevant contracts and examples.

[Admin](../Admin/README.md) · [Area](../Area/README.md) · [AuditLog](../AuditLog/README.md) · [Auth](../Auth/README.md) · [Banner](../Banner/README.md)

[BaseModule](../BaseModule/README.md) · [Brand](../Brand/README.md) · [Cart](../Cart/README.md) · [Category](../Category/README.md) · [Cms](../Cms/README.md)

[Commission](../Commission/README.md) · [Core](../Core/README.md) · [Coupon](../Coupon/README.md) · [Currency](../Currency/README.md) · [Dashboard](../Dashboard/README.md)

[Faqs](../Faqs/README.md) · [FlashSale](../FlashSale/README.md) · [GiftCard](../GiftCard/README.md) · [Inventory](../Inventory/README.md) · [Invoice](../Invoice/README.md)

[Loyalty](../Loyalty/README.md) · [MarketplaceOps](../MarketplaceOps/README.md) · [Notification](../Notification/README.md) · [Order](../Order/README.md) · [OrderReturn](../OrderReturn/README.md)

[Payment](../Payment/README.md) · [PriceList](../PriceList/README.md) · [Pricing](../Pricing/README.md) · [Product](../Product/README.md) · [Promotion](../Promotion/README.md)

[RecommendationEngine](../RecommendationEngine/README.md) · [Refund](../Refund/README.md) · [Reports](../Reports/README.md) · [Review](../Review/README.md) · [Search](../Search/README.md)

[Seo](../Seo/README.md) · [Settings](../Settings/README.md) · [SettlementPayout](../SettlementPayout/README.md) · [Shipping](../Shipping/README.md) · [ShippingProvider](../ShippingProvider/README.md)

[Storefront](../Storefront/README.md) · [Subscription](../Subscription/README.md) · [SupportTicket](../SupportTicket/README.md) · [Tax](../Tax/README.md) · [Tenant](../Tenant/README.md)

[TenantAdmin](../TenantAdmin/README.md) · [User](../User/README.md) · [Vendor](../Vendor/README.md) · [VendorAdmin](../VendorAdmin/README.md) · [Wallet](../Wallet/README.md)

[Webhook](../Webhook/README.md) · [Wishlist](../Wishlist/README.md)

## Controller contracts

Inject domain service interfaces in routed constructors and actions. Declare the operations used by the caller, then bind the concrete service in its owning module. Static constants and inherited guard wrappers are distinct from injected dependencies. The [binding checks](Tests/Feature/ServiceRepositoryBindingTest.php) cover invokable routes, controller methods, contextual repository bindings and rejected global defaults.

## Spreadsheet failures

[Import and export services](App/Services/BaseService.php) return a localized message and a diagnostic reference if a workbook or job fails to start. The [shared controller](App/Http/Controllers/BaseController.php) sends HTTP 500 with that reference in `X-Error-Reference`. Support can match it to the service and exception type in the log. Validation, access denials, empty results, queued responses and downloads retain their own handling.

Row previews and completed imports retain the row number and actionable validation errors. Unexpected row failures use the general localized message. [Chunk logs](../../app/Support/ImportProgress.php) contain counts only. Preview mode writes no progress log. The [row tests](../../tests/Feature/ImportRowFailureTest.php) cover both preview and write mode. [Country export tests](../Area/Tests/Feature/CountriesExportPermissionTest.php) cover permissions, invalid filters, empty results, downloads and infrastructure failures.
