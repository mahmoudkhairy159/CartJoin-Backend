<?php

declare(strict_types=1);

namespace Modules\Review\Tests\Feature;

use Illuminate\Http\Exceptions\HttpResponseException;
use Modules\Review\App\Http\Requests\Admin\Review\ListAdminReviewsRequest;
use Modules\Review\App\Http\Requests\Tenant\Review\ListTenantQuestionsRequest;
use Modules\Review\App\Http\Requests\Tenant\Review\ListTenantReviewsRequest;
use Modules\Review\App\Http\Requests\User\Review\ListPublicReviewsRequest;
use Modules\Review\App\Http\Requests\Vendor\Review\ListVendorReviewsRequest;
use Tests\TestCase;

final class ReviewListFiltersTest extends TestCase
{
    public function test_query_aliases_preserve_allowed_filters_and_exclude_owner_overrides(): void
    {
        $filters = $this->filters(ListAdminReviewsRequest::class, [
            'tenant_id' => '7', 'product_id' => '9', 'is_verified_purchase' => '0',
            'date_range' => ['2026-01-01', '2026-01-02 23:00:00.123'],
        ]);
        self::assertSame('7', $filters['tenantId']);
        self::assertSame('9', $filters['productId']);
        self::assertSame('0', $filters['isVerifiedPurchase']);
        self::assertSame('2026-01-02 23:00:00.123', $filters['dateRange'][1]);

        $public = $this->filters(ListPublicReviewsRequest::class, [
            'tenantId' => 8, 'status' => 1, 'maximum_rating' => 3, 'has_photos' => '1',
        ]);
        self::assertEquals(['maximumRating' => 3, 'hasPhotos' => '1'], $public);
        self::assertEquals(['hasAnswer' => '0', 'userId' => 4], $this->filters(ListTenantQuestionsRequest::class, [
            'tenantId' => 7, 'has_answer' => '0', 'user_id' => 4,
        ]));
    }

    public function test_vendor_review_filters_preserve_reply_state_and_ignore_hidden_scope(): void
    {
        $dates = ['2026-02-01', '2026-02-28'];
        self::assertEquals([
            'search' => 'Delivery', 'status' => '2', 'productId' => '14', 'rating' => '4',
            'isVerifiedPurchase' => '1', 'hasResponse' => '0', 'dateRange' => $dates,
        ], $this->filters(ListVendorReviewsRequest::class, [
            'search' => 'Delivery', 'status' => '2', 'product_id' => '14', 'rating' => '4',
            'is_verified_purchase' => '1', 'has_response' => '0', 'date_range' => $dates,
            'userId' => 9, 'tenant_id' => 4, 'vendorId' => 5, 'hasPhotos' => '1', 'maximumRating' => 3,
        ]));
    }

    public function test_malformed_filter_shapes_return_validation_errors(): void
    {
        foreach ([
            [ListAdminReviewsRequest::class, 'tenant_id', ['1'], 'tenantId'],
            [ListTenantReviewsRequest::class, 'dateRange', ['2026-05-02', '2026-05-01'], 'dateRange.1'],
            [ListTenantQuestionsRequest::class, 'has_answer', 'bad', 'hasAnswer'],
            [ListPublicReviewsRequest::class, 'maximum_rating', 6, 'maximumRating'],
            [ListVendorReviewsRequest::class, 'date_range', ['2026-02-01', 'not-a-date'], 'dateRange.1'],
            [ListVendorReviewsRequest::class, 'has_response', ['0'], 'hasResponse'],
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
