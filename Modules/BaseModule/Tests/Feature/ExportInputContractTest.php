<?php

declare(strict_types=1);

namespace Modules\BaseModule\Tests\Feature;

use Illuminate\Http\Exceptions\HttpResponseException;
use Modules\Coupon\App\Http\Requests\Admin\ExportCouponsRequest as AdminCoupons;
use Modules\Coupon\App\Http\Requests\Tenant\ExportCouponsRequest as TenantCoupons;
use Modules\User\App\Http\Requests\Tenant\ExportUsersRequest;
use Tests\TestCase;

final class ExportInputContractTest extends TestCase
{
    private function filters(string $type, array $input): array
    {
        $request = $type::create('/?page=8', 'POST', $input);
        $request->setContainer($this->app)->setRedirector($this->app['redirect']);
        $request->validateResolved();

        return $request->validated();
    }

    public function test_only_supported_criteria_reach_export_jobs(): void
    {
        foreach ([
            \Modules\Admin\App\Http\Requests\Admin\ExportAdminsRequest::class,
            \Modules\Area\App\Http\Requests\Admin\ExportCitiesRequest::class,
            \Modules\Area\App\Http\Requests\Admin\ExportCountriesRequest::class,
            \Modules\Area\App\Http\Requests\Admin\ExportStatesRequest::class,
            \Modules\Brand\App\Http\Requests\Admin\ExportBrandsRequest::class,
            \Modules\Category\App\Http\Requests\Admin\ExportCategoriesRequest::class,
            \Modules\Faqs\App\Http\Requests\Admin\ExportFaqCategoriesRequest::class,
            \Modules\Faqs\App\Http\Requests\Admin\ExportFaqsRequest::class,
            \Modules\Tax\App\Http\Requests\Admin\ExportTaxesRequest::class,
            \Modules\Tenant\App\Http\Requests\Admin\ExportTenantsRequest::class,
            \Modules\Tenant\App\Http\Requests\Admin\ExportTenantBranchesRequest::class,
            \Modules\TenantAdmin\App\Http\Requests\Admin\ExportTenantAdminsRequest::class,
            \Modules\User\App\Http\Requests\Admin\ExportUsersRequest::class,
            \Modules\Vendor\App\Http\Requests\Admin\ExportVendorsRequest::class,
            \Modules\Coupon\App\Http\Requests\Admin\ExportCouponsRequest::class,
            \Modules\Coupon\App\Http\Requests\Tenant\ExportCouponsRequest::class,
            \Modules\User\App\Http\Requests\Tenant\ExportUsersRequest::class,
            \Modules\TenantAdmin\App\Http\Requests\Tenant\ExportTenantAdminsRequest::class,
        ] as $type) {
            self::assertSame(['search' => 'needle'], $this->filters($type, [
                'search' => 'needle', 'unrelated' => 'discard', 'sortBy' => 'ignored',
            ]), $type);
        }
    }

    public function test_tenant_exports_ignore_client_scope_and_preserve_zero_filters(): void
    {
        $input = ['tenant_id' => 9, 'type' => 'fixed', 'first_order_only' => 'false', 'value_range' => [0, 3]];
        $filters = ['type' => 'fixed', 'firstOrderOnly' => 0, 'valueRange' => [0, 3]];
        self::assertEquals($filters, $this->filters(TenantCoupons::class, $input));
        self::assertEquals($filters + ['tenantId' => 9], $this->filters(AdminCoupons::class, $input));
        self::assertSame(['verified' => false], $this->filters(ExportUsersRequest::class, [
            'customer_tenant_id' => 9, 'userGroupId' => 3, 'verified' => false,
        ]));
    }

    public function test_legacy_lists_do_not_parse_an_invalid_calendar_day_as_a_cutoff(): void
    {
        $query = (new class extends \Illuminate\Database\Eloquent\Model {})->newQuery();
        (new \Modules\Coupon\App\Filters\CouponFilter($query))->dateRange(['2026-01-01', '2026-13-01']);
        self::assertSame(['2026-01-01', '2026-13-01'], $query->getBindings());
        self::assertStringContainsString('<= ?', $query->toSql());
    }

    public function test_invalid_ranges_and_conflicting_aliases_never_start_an_export(): void
    {
        foreach ([
            [AdminCoupons::class, ['tenant_id' => 1, 'tenantId' => 3]],
            [TenantCoupons::class, ['valueRange' => [[1], 2]]],
            [TenantCoupons::class, ['date_range' => ['2026-04-01']]],
            [TenantCoupons::class, ['date_range' => ['2026-04-01', '2026-13-01']]],
            [ExportUsersRequest::class, ['createdBetween' => ['2026-05-10', '2026-04-01']]],
        ] as [$type, $query]) {
            try {
                $this->filters($type, $query);
                self::fail($type.' accepted invalid criteria');
            } catch (HttpResponseException $e) {
                self::assertSame(422, $e->getResponse()->getStatusCode());
            }
        }
    }
}
