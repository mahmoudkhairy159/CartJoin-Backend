<?php

declare(strict_types=1);

namespace Modules\BaseModule\Tests\Feature;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Exceptions\HttpResponseException;
use Modules\Admin\App\Http\Requests\Admin\ListRolesRequest;
use Modules\Commission\App\Http\Requests\Tenant\ListCommissionRulesRequest;
use Modules\GiftCard\App\Http\Requests\Tenant\ListGiftCardsRequest;
use Modules\Notification\App\Http\Requests\Admin\ListNotificationsRequest;
use Modules\Order\App\Http\Requests\Admin\ListOrdersRequest as AdminOrders;
use Modules\Order\App\Http\Requests\Tenant\ListOrdersRequest as TenantOrders;
use Modules\Order\App\Http\Requests\Vendor\ListOrdersRequest as VendorOrders;
use Modules\Refund\App\Http\Requests\Admin\ListRefundsRequest as AdminRefunds;
use Modules\Refund\App\Http\Requests\Tenant\ListRefundsRequest as TenantRefunds;
use Modules\Refund\App\Http\Requests\User\ListRefundsRequest as BuyerRefunds;
use Modules\Seo\App\Http\Requests\Admin\ListMetaRequest;
use Modules\Seo\App\Http\Requests\Admin\ListRedirectsRequest as AdminRedirects;
use Modules\Seo\App\Http\Requests\Tenant\ListRedirectsRequest as TenantRedirects;
use Tests\TestCase;

final class ListInputContractTest extends TestCase
{
    public function test_calendar_end_includes_the_last_day_in_each_list(): void
    {
        $model = new class extends Model {};
        foreach ([
            \Modules\Cms\App\Filters\CmsPageFilter::class,
            \Modules\Product\App\Filters\ProductFilter::class,
            \Modules\ShippingProvider\App\Filters\ShippingProviderFilter::class,
            \Modules\Order\App\Filters\OrderFilter::class,
            \Modules\Seo\App\Filters\SeoRedirectFilter::class,
            \Modules\Seo\App\Filters\SeoMetaOverrideFilter::class,
            \Modules\GiftCard\App\Filters\GiftCardFilter::class,
            \Modules\Commission\App\Filters\CommissionRuleFilter::class,
        ] as $type) {
            $query = $model->newQuery();
            (new $type($query))->dateRange(['2026-04-30', '2026-04-30']);
            self::assertSame(['2026-04-30', '2026-05-01'], $query->getBindings(), $type);
            self::assertStringContainsString('< ?', $query->toSql());
        }

        $query = $model->newQuery();
        $notifications = new \Modules\Notification\App\Filters\NotificationFilter($query);
        $notifications->createdAtRange(['to' => '2026-04-30']);
        $notifications->createdAtRange(['2026-03-01', '2026-04-30 12:00:00']);
        self::assertSame(['2026-05-01', '2026-03-01', '2026-04-30 12:00:00'], $query->getBindings());
    }

    public function test_boolean_text_maps_to_database_booleans(): void
    {
        $query = (new class extends Model {})->newQuery();
        (new \Modules\Notification\App\Filters\NotificationFilter($query))->isBroadcast('true');
        (new \Modules\Seo\App\Filters\SeoMetaOverrideFilter($query))->noindex('false');
        self::assertSame([true, false], $query->getBindings());
    }

    private function filters(string $type, array $query): array
    {
        $request = $type::create('/', 'GET', $query);
        $request->setContainer($this->app)->setRedirector($this->app['redirect']);
        $request->validateResolved();

        return $request->filters();
    }

    public function test_list_inputs_preserve_supported_aliases_and_drop_foreign_scope(): void
    {
        $query = ['tenant_id' => '7', 'order_id' => '9', 'search' => 'order', 'page' => 2];
        self::assertEquals(['tenantId' => '7', 'orderId' => '9', 'search' => 'order'], $this->filters(AdminRefunds::class, $query));
        foreach ([TenantRefunds::class, BuyerRefunds::class] as $type) {
            self::assertEquals(['orderId' => '9', 'search' => 'order'], $this->filters($type, $query));
        }
        $orders = AdminOrders::create('/', 'GET', ['sort_by' => 'grandTotal']);
        $orders->setContainer($this->app)->setRedirector($this->app['redirect']);
        $orders->validateResolved();
        self::assertSame('grand_total', $orders->validated('sortBy'));
        $scope = ['user_id' => '2', 'product_id' => '7', 'vendor_id' => '4'];
        self::assertEquals(['productId' => '7'], $this->filters(VendorOrders::class, $scope));
        self::assertEquals(['productId' => '7', 'userId' => '2', 'vendorId' => '4'], $this->filters(TenantOrders::class, $scope));
        self::assertEquals(['status' => ['sent', 'failed'], 'topicId' => ['2']], $this->filters(ListNotificationsRequest::class, [
            'status' => ['sent', 'failed'], 'topic_id' => ['2'],
        ]));
        self::assertSame('active', $this->filters(ListGiftCardsRequest::class, ['status' => 'active'])['status']);
        self::assertSame('0', $this->filters(TenantRedirects::class, ['is_active' => '0'])['isActive']);
    }

    public function test_list_requests_reject_malformed_query_values_before_model_filters(): void
    {
        foreach ([
            [ListRolesRequest::class, 'search', ['text']],
            [ListCommissionRulesRequest::class, 'vendor_id', ['bad']],
            [ListGiftCardsRequest::class, 'status', 'invalid'],
            [ListNotificationsRequest::class, 'channel', [['push']]],
            [AdminOrders::class, 'sortDirection', ['asc']],
            [AdminOrders::class, 'sort_by', 'unknown_column'],
            [TenantOrders::class, 'search', ['x']],
            [VendorOrders::class, 'productId', ['1']],
            [AdminRefunds::class, 'status', 'invalid'],
            [TenantRefunds::class, 'search', ['x']],
            [BuyerRefunds::class, 'paymentId', ['1']],
            [ListMetaRequest::class, 'entityId', ['1']],
            [AdminRedirects::class, 'dateRange', ['2026-04-01', ['x']]],
            [TenantRedirects::class, 'per_page', ['5']],
        ] as [$type, $field, $invalid]) {
            try {
                $this->filters($type, [$field => $invalid]);
                self::fail($type.' accepted malformed '.$field);
            } catch (HttpResponseException $e) {
                self::assertSame(422, $e->getResponse()->getStatusCode());
                self::assertFalse($e->getResponse()->getData(true)['success']);
            }
        }
    }
}
