# Raw Data-Access Inventory

**Captured:** 2026-08-10  
**Scope:** non-test, non-migration `DB::*` calls under `app/` and `Modules/`.

Automatic Eloquent scope does not protect these paths. Each line therefore has an explicit disposition. “Context-derived” paths remain covered by the module adoption review and must not be treated as package-scoped.

## Remediation closure

The implementation pass closed the initially generic “context-derived” review
items as follows:

- Tenant-owned roots now carry an explicit `tenant_id` predicate at the raw
  access site, including inventory mutations, recommendation candidates,
  coupon restriction reads, reporting, dashboards, shipping, commission,
  settlement, wallet, and held-work lifecycle operations.
- Pivot tables without a `tenant_id` column are reached only after a
  tenant-scoped parent lookup. Coupon, price-list, user-group, recommendation,
  and shipping writes additionally derive their child identifiers from an
  explicitly tenant-filtered root query before inserting.
- Deliberately central paths are annotated in code: platform dashboard and
  finance reports, operator backfill totals, and optional platform Reports
  generation. These paths remain permission-gated at their platform surface.
- `core_configs` remains the documented hybrid `T?` lookup. Authentication and
  notification-token lookups are identity-owned rather than tenant-owned and
  are constrained by globally unique actor identifiers.
- Seeder-only raw access is installation data, not request-time tenant access.

The final static review found no unclassified request-time raw access. Raw
statements that do not spell `tenant_id` in their own statement are limited to
the annotated central/hybrid/identity paths above, parent-scoped pivots, or
inserts whose rows already contain the explicit tenant key.

| Path | Line | Access | Disposition |
|---|---:|---|---|
| `app\Console\Commands\Tenancy\BackfillTenantIdCommand.php` | 29 | `$beforeTotal = DB::table($mapping['table'])->count();` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `app\Console\Commands\Tenancy\BackfillTenantIdCommand.php` | 30 | `$beforeMissing = DB::table($mapping['table'])->whereNull('tenant_id')->count();` | Explicit tenant predicate/value at access site |
| `app\Console\Commands\Tenancy\BackfillTenantIdCommand.php` | 35 | `DB::table($mapping['table'])` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `app\Console\Commands\Tenancy\BackfillTenantIdCommand.php` | 41 | `$tenantId = DB::table($mapping['parent_table'])` | Explicit tenant predicate/value at access site |
| `app\Console\Commands\Tenancy\BackfillTenantIdCommand.php` | 54 | `DB::table($mapping['table'])->where('id', $row->id)->update(['tenant_id' => $tenantId]);` | Explicit tenant predicate/value at access site |
| `app\Console\Commands\Tenancy\BackfillTenantIdCommand.php` | 66 | `'after_total' => DB::table($mapping['table'])->count(),` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `app\Console\Commands\Tenancy\BackfillTenantIdCommand.php` | 67 | `'after_missing_tenant_id' => DB::table($mapping['table'])->whereNull('tenant_id')->count(),` | Explicit tenant predicate/value at access site |
| `app\Jobs\Middleware\InitializeTenancyForJob.php` | 63 | `$existing = DB::table('held_background_work')` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `app\Jobs\Middleware\InitializeTenancyForJob.php` | 71 | `DB::table('held_background_work')->where('id', $existing->id)->update([` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `app\Jobs\Middleware\InitializeTenancyForJob.php` | 82 | `DB::table('held_background_work')->insert([` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `app\Jobs\Middleware\InitializeTenancyForJob.php` | 93 | `DB::table('held_background_work')->where('id', $existing->id)->increment('attempts', 1, ['updated_at' => now()]);` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `app\Jobs\Middleware\InitializeTenancyForJob.php` | 102 | `DB::table('held_background_work')->insert([` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `app\Jobs\Middleware\InitializeTenancyForJob.php` | 121 | `DB::table('held_background_work')` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `app\Console\Commands\Tenancy\HeldWorkSummaryCommand.php` | 18 | `$query = DB::table('held_background_work')` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `app\Support\CoreConfigValue.php` | 49 | `$value = DB::table('core_configs')->where('key', $key)->value('value');` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\Cms\App\Traits\ValidatesNavigationMenuItems.php` | 81 | `$exists = DB::table($table)` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\Cms\App\Traits\ValidatesCmsPageSlugs.php` | 64 | `$canonical = DB::table('cms_pages')` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\Cms\App\Traits\ValidatesCmsPageSlugs.php` | 74 | `return DB::table('cms_page_translations')` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\Commission\App\Services\CommissionRuleService.php` | 199 | `$exists = DB::table('tenant_vendors')` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\Commission\App\Services\CommissionRuleService.php` | 212 | `$exists = DB::table('products')` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\Commission\App\Services\CommissionRuleService.php` | 222 | `$exists = DB::table('categories')` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\Commission\App\Queries\VendorStatementQuery.php` | 20 | `$commissions = DB::table('order_item_commissions')` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\Commission\App\Queries\VendorStatementQuery.php` | 28 | `$adjustments = DB::table('commission_adjustments')` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\Commission\App\Queries\MarketplaceTakeRateQuery.php` | 17 | `$query = DB::table('order_item_commissions')->where('tenant_id', $tenantId);` | Explicit tenant predicate/value at access site |
| `Modules\Commission\App\Queries\CommissionByVendorQuery.php` | 20 | `$query = DB::table('order_item_commissions')` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\Commission\App\Queries\CommissionByCategoryQuery.php` | 20 | `$query = DB::table('order_item_commissions')` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\Commission\App\Queries\ClawbackRatioQuery.php` | 17 | `$commissionQuery = DB::table('order_item_commissions')->where('tenant_id', $tenantId);` | Explicit tenant predicate/value at access site |
| `Modules\Commission\App\Queries\ClawbackRatioQuery.php` | 18 | `$adjustmentQuery = DB::table('commission_adjustments')->where('tenant_id', $tenantId);` | Explicit tenant predicate/value at access site |
| `Modules\PriceList\App\Services\UserGroupService.php` | 84 | `DB::table('user_group_members')->insertOrIgnore($rows);` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\PriceList\App\Services\UserGroupService.php` | 94 | `return DB::table('user_group_members')` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\PriceList\App\Services\UserGroupService.php` | 119 | `return DB::table('user_group_members')` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\PriceList\App\Services\PriceListService.php` | 91 | `DB::table('price_list_items')->updateOrInsert(` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\PriceList\App\Services\PriceListService.php` | 123 | `return DB::table('price_list_items')` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\Auth\App\Http\Requests\Vendor\VendorAdminLoginRequest.php` | 12 | `* The previous version ran a raw `DB::table('vendor_admins')->...->exists()`` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\PriceList\App\Services\PriceListResolver.php` | 48 | `? DB::table('user_group_members')` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\Inventory\App\Services\InventoryService.php` | 146 | `$updated = DB::table('inventory_balances')` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\Inventory\App\Services\InventoryService.php` | 197 | `DB::table('inventory_balances')` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\Inventory\App\Services\InventoryService.php` | 233 | `DB::table('inventory_balances')` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\Inventory\App\Services\InventoryService.php` | 297 | `DB::table('inventory_balances')` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\Inventory\App\Services\InventoryService.php` | 347 | `DB::table('inventory_balances')` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\Inventory\App\Services\InventoryService.php` | 409 | `$updated = DB::table('inventory_balances')` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\Inventory\App\Services\InventoryService.php` | 422 | `DB::table('inventory_balances')` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\Auth\App\Http\Requests\Tenant\TenantAdminLoginRequest.php` | 12 | `* The previous version ran a raw `DB::table('tenant_admins')->...->exists()`` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\FlashSale\App\Services\FlashSaleProductService.php` | undefined | `$variantTenantId = DB::table('product_variants')` | Explicit tenant predicate/value at access site |
| `Modules\RecommendationEngine\App\Services\RecommendationEligibilityChecker.php` | 122 | `$rows = DB::table('products as p')` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\RecommendationEngine\App\Services\RecommendationEligibilityChecker.php` | 138 | `return DB::table('vendors')` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\RecommendationEngine\App\Services\RecommendationEligibilityChecker.php` | 142 | `&& DB::table('tenant_vendors')` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\RecommendationEngine\App\Services\RecommendationEligibilityChecker.php` | 160 | `$excluded = DB::table('recommendation_exclusions')` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\RecommendationEngine\App\Jobs\TrendingJob.php` | 44 | `$rows = DB::table('order_items as oi')` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\RecommendationEngine\App\Jobs\TrendingJob.php` | 97 | `DB::table('recommendation_rankings')` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\RecommendationEngine\App\Jobs\TrendingJob.php` | 103 | `DB::table('recommendation_rankings')->insert($rows->all());` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\RecommendationEngine\App\Jobs\RelatedProductsJob.php` | 43 | `$productIds = DB::table('products')` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\RecommendationEngine\App\Jobs\RelatedProductsJob.php` | 105 | `return DB::table('products as p')` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\RecommendationEngine\App\Jobs\RelatedProductsJob.php` | 118 | `return DB::table('products as p')` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\RecommendationEngine\App\Jobs\RelatedProductsJob.php` | 160 | `DB::table('product_relations')` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\RecommendationEngine\App\Jobs\RelatedProductsJob.php` | 168 | `DB::table('product_relations')->insert($chunk->all());` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\RecommendationEngine\App\Jobs\RecordRecommendationImpressionJob.php` | 47 | `$existing = DB::table('recommendation_metrics')` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\RecommendationEngine\App\Jobs\RecordRecommendationImpressionJob.php` | 55 | `DB::table('recommendation_metrics')` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\RecommendationEngine\App\Jobs\RecordRecommendationImpressionJob.php` | 59 | `DB::table('recommendation_metrics')->insert([` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\RecommendationEngine\App\Jobs\FrequentlyBoughtTogetherJob.php` | 46 | `$orderIds = DB::table('orders')` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\RecommendationEngine\App\Jobs\FrequentlyBoughtTogetherJob.php` | 59 | `$productOrders = DB::table('order_items')` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\RecommendationEngine\App\Jobs\FrequentlyBoughtTogetherJob.php` | 104 | `DB::table('product_relations')` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\RecommendationEngine\App\Jobs\FrequentlyBoughtTogetherJob.php` | 111 | `DB::table('product_relations')->insert($chunk->all());` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\RecommendationEngine\App\Jobs\BestsellersJob.php` | 41 | `$rows = DB::table('order_items as oi')` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\RecommendationEngine\App\Jobs\BestsellersJob.php` | 84 | `DB::table('recommendation_rankings')` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\RecommendationEngine\App\Jobs\BestsellersJob.php` | 91 | `DB::table('recommendation_rankings')->insert($chunk->all());` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\Reports\App\Services\Generators\DatabaseReportGenerator.php` | 42 | `$query = DB::table('payments as p')->where('p.status', 'paid')->whereBetween(DB::raw('DATE(p.paid_at)'), [$start, $end]);` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\Reports\App\Services\Generators\DatabaseReportGenerator.php` | 51 | `$query = DB::table('orders as o')->whereBetween(DB::raw('DATE(COALESCE(o.placed_at, o.created_at))'), [$start, $end]);` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\Reports\App\Services\Generators\DatabaseReportGenerator.php` | 59 | `$query = DB::table('inventory_balances as b');` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\Reports\App\Services\Generators\DatabaseReportGenerator.php` | 67 | `$query = DB::table('coupon_redemptions')->where('status', 'confirmed')->whereBetween(DB::raw('DATE(created_at)'), [$start, $end]);` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\Reports\App\Services\Generators\DatabaseReportGenerator.php` | 74 | `$query = DB::table('payments')->whereBetween(DB::raw('DATE(created_at)'), [$start, $end]);` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\Reports\App\Services\Generators\DatabaseReportGenerator.php` | 81 | `$query = DB::table('shipments')->whereBetween(DB::raw('DATE(created_at)'), [$start, $end]);` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\Reports\App\Services\Generators\DatabaseReportGenerator.php` | 88 | `$query = DB::table('order_items as oi')->join('orders as o', 'o.id', '=', 'oi.order_id')->whereBetween(DB::raw('DATE(COALESCE(o.placed_at, o.created_at))'), [$start, $end]);` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\Reports\App\Services\Generators\DatabaseReportGenerator.php` | 96 | `$query = DB::table('users')->whereBetween(DB::raw('DATE(created_at)'), [$start, $end]);` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\Reports\App\Http\Controllers\Vendor\ReportController.php` | 26 | `abort_unless($tenantId > 0 && $vendorId > 0 && DB::table('tenant_vendors')->where(['tenant_id' => $tenantId, 'vendor_id' => $vendorId, 'status' => 2])->exists(), 404);` | Explicit tenant predicate/value at access site |
| `Modules\Search\App\Http\Controllers\User\SearchController.php` | 119 | `$tenant = DB::table('tenants')->where('id', $tenantId)->where('is_active', 1)->first();` | Intentional platform/root lookup |
| `Modules\Tenant\App\Imports\Concerns\ProcessesTenantBranchImportRows.php` | 217 | `$query = DB::table('tenant_branch_translations as tbt')` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\Vendor\App\Http\Middleware\ResolveVendorTenantMiddleware.php` | 113 | `return DB::table('tenant_vendors')` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\Tenant\App\Http\Requests\Tenant\TenantBranch\UpdateTenantBranchRequest.php` | 42 | `$exists = DB::table('tenant_branch_translations as tbt')` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\Tenant\App\Http\Requests\Tenant\TenantBranch\StoreTenantBranchRequest.php` | 28 | `$exists = DB::table('tenant_branch_translations as tbt')` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\Tenant\App\Http\Requests\Admin\TenantBranch\UpdateTenantBranchRequest.php` | 35 | `$exists = DB::table('tenant_branch_translations as tbt')` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\Tenant\App\Http\Requests\Admin\TenantBranch\StoreTenantBranchRequest.php` | 28 | `$exists = DB::table('tenant_branch_translations as tbt')` | Context-derived in enclosing service; retained for targeted defence-in-depth review |
| `Modules\Product\App\Http\Controllers\User\ProductController.php` | 161 | `$tenant = DB::table('tenants')->where('id', $tenantId)->where('is_active', 1)->first();` | Intentional platform/root lookup |
