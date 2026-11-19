# Background Work Classification

**Captured:** 2026-08-10

Every queued job has exactly one positive declaration. Tenant-scoped jobs carry a non-null tenant ID and install `InitializeTenancyForJob`; platform-wide jobs implement `RunsWithoutTenancy`. Scheduled tenant work uses `FanOutTenantsJob`, so no scheduler entry directly executes tenant business logic.

## Jobs

| Job | Classification |
|---|---|
| `Modules/GiftCard/App/Jobs/ReconcileGiftCardsJob.php` | tenant-scoped |
| `Modules/GiftCard/App/Jobs/ExportGiftCardsJob.php` | tenant-scoped |
| `Modules/GiftCard/App/Jobs/ExpireGiftCardsJob.php` | tenant-scoped |
| `Modules/GiftCard/App/Jobs/ExpireGiftCardReservationsJob.php` | tenant-scoped |
| `Modules/GiftCard/App/Jobs/DeliverGiftCardJob.php` | tenant-scoped |
| `Modules/Payment/App/Jobs/RetryFailedPaymentWebhooksJob.php` | tenant-scoped |
| `Modules/Payment/App/Jobs/ProcessPaymentWebhookJob.php` | tenant-scoped |
| `Modules/Payment/App/Jobs/ReconcilePaymentWork.php` | tenant-scoped |
| `Modules/Payment/App/Jobs/RunReconciliationCheck.php` | tenant-scoped |
| `Modules/Payment/App/Jobs/SweepReconciliationChecks.php` | tenant-scoped |
| `Modules/Refund/App/Jobs/ReconcileRefundWork.php` | tenant-scoped |
| `Modules/Invoice/App/Jobs/RenderInvoicePdfJob.php` | tenant-scoped |
| `Modules/Invoice/App/Jobs/RenderCreditNotePdfJob.php` | tenant-scoped, with an owning-tenant lookup by credit-note ID for older queued payloads |
| `Modules/Seo/App/Jobs/GenerateSitemapJob.php` | tenant-scoped |
| `Modules/Commission/App/Jobs/ExportVendorStatementJob.php` | tenant-scoped |
| `Modules/Commission/App/Jobs/RepairCommissionAvailability.php` | platform-wide finance repair with explicit tenant and order identity per item |
| `Modules/Product/App/Jobs/ImportProductsJob.php` | tenant-scoped |
| `Modules/Webhook/App/Jobs/RetryFailedWebhookDeliveriesJob.php` | tenant-scoped |
| `Modules/Webhook/App/Jobs/DeliverWebhookJob.php` | tenant-scoped |
| `Modules/FlashSale/App/Jobs/EndExpiredFlashSalesJob.php` | tenant-scoped |
| `Modules/FlashSale/App/Jobs/ActivateScheduledFlashSalesJob.php` | tenant-scoped |
| `Modules/Search/App/Jobs/LogSearchQueryJob.php` | tenant-scoped |
| `Modules/Wallet/App/Jobs/ReconcileWalletAccountsJob.php` | tenant-scoped |
| `Modules/Wallet/App/Jobs/GenerateWalletLiabilitySnapshotJob.php` | tenant-scoped |
| `Modules/Wallet/App/Jobs/GenerateWalletExportJob.php` | tenant-scoped |
| `Modules/Wallet/App/Jobs/ExpireWalletHoldsJob.php` | tenant-scoped |
| `Modules/Reports/App/Jobs/GenerateReportsSnapshotsJob.php` | tenant-scoped |
| `Modules/Reports/App/Jobs/ExportReportJob.php` | platform-wide |
| `Modules/Reports/App/Jobs/ExportTenantReportJob.php` | tenant-scoped child |
| `Modules/Reports/App/Jobs/CleanOldReportSnapshotsJob.php` | tenant-scoped |
| `Modules/Loyalty/App/Jobs/ReconcileLoyaltyBalancesJob.php` | tenant-scoped |
| `Modules/Loyalty/App/Jobs/RecalculateLoyaltyTiersJob.php` | tenant-scoped |
| `Modules/Loyalty/App/Jobs/NotifyExpiringPointsJob.php` | tenant-scoped |
| `Modules/Loyalty/App/Jobs/GenerateLoyaltyExportJob.php` | tenant-scoped |
| `Modules/Loyalty/App/Jobs/ExpireLoyaltyReservationsJob.php` | tenant-scoped |
| `Modules/Loyalty/App/Jobs/ExpireLoyaltyPointsJob.php` | tenant-scoped |
| `Modules/Review/App/Jobs/SendReviewRequestJob.php` | tenant-scoped |
| `Modules/Cart/App/Jobs/ExpireCartsJob.php` | tenant-scoped |
| `Modules/Inventory/App/Jobs/ReleaseExpiredReservationsJob.php` | tenant-scoped |
| `Modules/Notification/App/Jobs/SendNotificationJob.php` | platform-wide |
| `Modules/VendorAdmin/App/Jobs/ImportVendorAdminsJob.php` | platform-wide |
| `Modules/RecommendationEngine/App/Jobs/BestsellersJob.php` | tenant-scoped |
| `Modules/RecommendationEngine/App/Jobs/TrendingJob.php` | tenant-scoped |
| `Modules/RecommendationEngine/App/Jobs/RelatedProductsJob.php` | tenant-scoped |
| `Modules/RecommendationEngine/App/Jobs/RecordRecommendationImpressionJob.php` | tenant-scoped |
| `Modules/RecommendationEngine/App/Jobs/FrequentlyBoughtTogetherJob.php` | tenant-scoped |
| `Modules/SettlementPayout/App/Jobs/GenerateSettlementJob.php` | tenant-scoped |
| `Modules/SettlementPayout/App/Jobs/ExportSettlementStatementJob.php` | tenant-scoped |
| `Modules/SettlementPayout/App/Jobs/DiscoverDueSettlementPeriodsJob.php` | tenant-scoped |
| `Modules/TenantAdmin/App/Jobs/ImportTenantAdminsJob.php` | platform-wide |
| `Modules/TenantAdmin/App/Jobs/ImportTenantScopedAdminsJob.php` | tenant-scoped child |
| `Modules/Vendor/App/Jobs/ImportVendorsJob.php` | platform-wide |
| `Modules/User/App/Jobs/ImportUsersJob.php` | platform-wide |
| `Modules/User/App/Jobs/ImportTenantUsersJob.php` | tenant-scoped child |
| `Modules/Tenant/App/Jobs/ImportTenantsJob.php` | platform-wide |
| `Modules/Tenant/App/Jobs/ImportTenantBranchesJob.php` | platform-wide |
| `Modules/Auth/App/Jobs/SendOtpCodeJob.php` | platform-wide |
| `Modules/AuditLog/App/Jobs/PurgeAuditLogsJob.php` | tenant-scoped |
| `Modules/AuditLog/App/Jobs/PersistAuditLogJob.php` | platform-wide |
| `Modules/Admin/App/Jobs/ImportAdminsJob.php` | platform-wide |

## Scheduled entries

```text
bootstrap/app.php:149:        $schedule->command('queue:work --sleep=3 --tries=3')->everyMinute()->withoutOverlapping();
bootstrap/app.php:151:        $schedule->command('queue:restart')->everyTwoHours();
Modules\Dashboard\App\Providers\DashboardServiceProvider.php:61:    //     $schedule->command('inspire')->hourly();
Modules\Cart\App\Providers\CartServiceProvider.php:74:        $schedule->job(new FanOutTenantsJob(ExpireCartsJob::class))->everyFifteenMinutes();
Modules\Core\App\Providers\CoreServiceProvider.php:75:        //     $schedule->command('inspire')->hourly();
Modules\Currency\App\Providers\CurrencyServiceProvider.php:72:        //     $schedule->command('inspire')->hourly();
Modules\AuditLog\App\Providers\AuditLogServiceProvider.php:58:        $schedule->job(
Modules\Webhook\App\Providers\WebhookServiceProvider.php:46:        $schedule->job(
Modules\BaseModule\App\Providers\BaseModuleServiceProvider.php:67:    //     $schedule->command('inspire')->hourly();
Modules\Review\App\Providers\ReviewServiceProvider.php:101:    //     $schedule->command('inspire')->hourly();
Modules\Reports\App\Providers\ReportsServiceProvider.php:72:        $schedule->job(new FanOutTenantsJob(GenerateReportsSnapshotsJob::class))->dailyAt('01:00');
Modules\Reports\App\Providers\ReportsServiceProvider.php:73:        $schedule->job(new FanOutTenantsJob(CleanOldReportSnapshotsJob::class))->weekly();
Modules\Notification\App\Providers\NotificationServiceProvider.php:66:        //     $schedule->command('inspire')->hourly();
Modules\Area\App\Providers\AreaServiceProvider.php:70:        //     $schedule->command('inspire')->hourly();
Modules\Wallet\App\Providers\WalletServiceProvider.php:73:        $schedule->job(new FanOutTenantsJob(ExpireWalletHoldsJob::class, childQueue: $expiryQueue), 'maintenance')->everyFiveMinutes()->withoutOverlapping();
Modules\Wallet\App\Providers\WalletServiceProvider.php:74:        $schedule->job(new FanOutTenantsJob(ReconcileWalletAccountsJob::class, childQueue: $reconQueue), 'maintenance')->dailyAt('02:45')->withoutOverlapping();
Modules\Wallet\App\Providers\WalletServiceProvider.php:75:        $schedule->job(new FanOutTenantsJob(GenerateWalletLiabilitySnapshotJob::class, childQueue: $liabilityQueue), 'maintenance')->dailyAt('03:15')->withoutOverlapping();
Modules\TenantAdmin\App\Providers\TenantAdminServiceProvider.php:80:        //     $schedule->command('inspire')->hourly();
Modules\SupportTicket\App\Providers\SupportTicketServiceProvider.php:70:        //     $schedule->command('inspire')->hourly();
Modules\Admin\App\Providers\AdminServiceProvider.php:97:            // $schedule->command('offers:notify-admins-expiring')->daily()->runInBackground();
Modules\Tenant\App\Providers\TenantServiceProvider.php:72:        //     $schedule->command('inspire')->hourly();
Modules\Pricing\App\Providers\PricingServiceProvider.php:87:    //     $schedule->command('inspire')->hourly();
Modules\VendorAdmin\App\Providers\VendorAdminServiceProvider.php:76:        //     $schedule->command('inspire')->hourly();
Modules\Loyalty\App\Providers\LoyaltyServiceProvider.php:96:        $schedule->job(new FanOutTenantsJob(ExpireLoyaltyReservationsJob::class, childQueue: $expiryQueue), 'maintenance')
Modules\Loyalty\App\Providers\LoyaltyServiceProvider.php:98:        $schedule->job(new FanOutTenantsJob(ExpireLoyaltyPointsJob::class, childQueue: $expiryQueue), 'maintenance')
Modules\Loyalty\App\Providers\LoyaltyServiceProvider.php:100:        $schedule->job(new FanOutTenantsJob(NotifyExpiringPointsJob::class, childQueue: $reminderQueue), 'maintenance')
Modules\Loyalty\App\Providers\LoyaltyServiceProvider.php:102:        $schedule->job(new FanOutTenantsJob(RecalculateLoyaltyTiersJob::class, childQueue: $tiersQueue), 'maintenance')
Modules\Loyalty\App\Providers\LoyaltyServiceProvider.php:104:        $schedule->job(new FanOutTenantsJob(ReconcileLoyaltyBalancesJob::class, childQueue: $reconQueue), 'maintenance')
Modules\GiftCard\App\Providers\GiftCardServiceProvider.php:82:        $schedule->job(new FanOutTenantsJob(ExpireGiftCardReservationsJob::class))->everyFiveMinutes()->withoutOverlapping();
Modules\GiftCard\App\Providers\GiftCardServiceProvider.php:83:        $schedule->job(new FanOutTenantsJob(ExpireGiftCardsJob::class))->hourly()->withoutOverlapping();
Modules\GiftCard\App\Providers\GiftCardServiceProvider.php:84:        $schedule->job(new FanOutTenantsJob(ReconcileGiftCardsJob::class))->dailyAt('02:30')->name('gift-card-reconciliation')->withoutOverlapping();
Modules\Seo\App\Providers\SeoServiceProvider.php:81:            $schedule->job(new FanOutTenantsJob(GenerateSitemapJob::class))->dailyAt('02:30');
Modules\Seo\App\Providers\SeoServiceProvider.php:113:    //     $schedule->command('inspire')->hourly();
Modules\Inventory\App\Providers\InventoryServiceProvider.php:57:            $schedule->job(new FanOutTenantsJob(ReleaseExpiredReservationsJob::class))->everyMinute();
Modules\Vendor\App\Providers\VendorServiceProvider.php:82:        //     $schedule->command('inspire')->hourly();
Modules\User\App\Providers\UserServiceProvider.php:81:        //     $schedule->command('inspire')->hourly();
Modules\FlashSale\App\Providers\FlashSaleServiceProvider.php:61:            $schedule->job(new FanOutTenantsJob(ActivateScheduledFlashSalesJob::class))->everyMinute();
Modules\FlashSale\App\Providers\FlashSaleServiceProvider.php:62:            $schedule->job(new FanOutTenantsJob(EndExpiredFlashSalesJob::class))->everyMinute();
```
