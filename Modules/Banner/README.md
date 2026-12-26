# Banner publication

The [destination picker](App/Services/BannerDestinationService.php) uses the current workspace. An unavailable target produces a field error on save. If a previously available target disappears, the storefront must not send customers to an old saved URL.

See [destination checks](Tests/Feature/BannerDestinationTest.php), [publication rules](Tests/Feature/BannerPublicationTest.php), [scheduling](Tests/Feature/BannerSchedulingTest.php) and [measurement](Tests/Feature/BannerMeasurementTest.php). The [storefront](../Storefront/README.md) records views and clicks.
