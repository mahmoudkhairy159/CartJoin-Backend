<?php

declare(strict_types=1);

namespace Modules\OrderReturn\Tests\Feature;

use Illuminate\Http\Exceptions\HttpResponseException;
use Modules\OrderReturn\App\Http\Requests\Admin\OrderReturn\ListAdminReturnsRequest;
use Modules\OrderReturn\App\Http\Requests\Tenant\OrderReturn\ListTenantReturnsRequest;
use Modules\OrderReturn\App\Http\Requests\User\OrderReturn\ListMyReturnsRequest;
use Tests\TestCase;

final class OrderReturnListFiltersTest extends TestCase
{
    public function test_query_aliases_preserve_allowed_filters_and_exclude_owner_overrides(): void
    {
        $filters = $this->filters(ListAdminReturnsRequest::class, [
            'tenant_id' => '7', 'order_id' => '9', 'refund_method' => '2',
            'date_range' => ['2026-01-01', '2026-01-02 23:00:00.123456'],
        ]);
        self::assertSame('7', $filters['tenantId']);
        self::assertSame('9', $filters['orderId']);
        self::assertSame('2', $filters['refundMethod']);
        self::assertSame('2026-01-02 23:00:00.123456', $filters['dateRange'][1]);
        self::assertSame(['userId' => 3], $this->filters(ListTenantReturnsRequest::class, ['tenantId' => 5, 'user_id' => 3]));
        self::assertSame(['orderId' => 4], $this->filters(ListMyReturnsRequest::class, ['orderId' => 4, 'userId' => 3, 'tenantId' => 5]));
    }

    public function test_malformed_filter_shapes_return_validation_errors(): void
    {
        foreach ([
            [ListAdminReturnsRequest::class, 'tenant_id', ['1'], 'tenantId'],
            [ListTenantReturnsRequest::class, 'dateRange', ['2026-05-02', '2026-05-01'], 'dateRange.1'],
            [ListMyReturnsRequest::class, 'refund_method', 99, 'refundMethod'],
        ] as [$class, $key, $value, $field]) {
            foreach ([[$key, $value, $field], ['search', ['invalid'], 'search'], ['page', 'bad', 'page']] as [$name, $input, $error]) {
                try {
                    $this->filters($class, [$name => $input]);
                    self::fail("Accepted malformed $name on $class");
                } catch (HttpResponseException $e) {
                    self::assertSame(422, $e->getResponse()->getStatusCode());
                    self::assertArrayHasKey($error, $e->getResponse()->getData(true)['errors']);
                }
            }
        }
    }

    private function filters(string $class, array $query): array
    {
        $request = $class::create('/', 'GET', $query);
        $request->setContainer($this->app)->setRedirector($this->app['redirect']);
        $request->validateResolved();

        return $request->validated();
    }
}
