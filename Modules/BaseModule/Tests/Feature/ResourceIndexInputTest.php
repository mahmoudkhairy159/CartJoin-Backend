<?php

declare(strict_types=1);

namespace Modules\BaseModule\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\App\Models\Admin;
use Tests\TestCase;

final class ResourceIndexInputTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_resource_accepts_only_its_own_filter_set(): void
    {
        $guards = [];
        foreach (app('router')->getRoutes() as $route) {
            $class = $route->getControllerClass();
            if (! $class || ! defined($class.'::INDEX_FILTERS') || ! method_exists($class, $route->getActionMethod())) {
                continue;
            }
            $method = new \ReflectionMethod($class, $route->getActionMethod());
            $type = $method->getParameters()[0] ?? null;
            $name = (string) $type?->getType();
            if (! is_subclass_of($name, \Modules\BaseModule\App\Http\Requests\ResourceIndexRequest::class)) {
                continue;
            }
            // This nested action also requires a bound owner. UserControllerTest
            // covers its successful, malformed and foreign requests over HTTP.
            if ($name === \Modules\User\App\Http\Requests\Tenant\User\ListTenantUsersRequest::class) {
                continue;
            }
            $guards[$name] = true;
            $products = str_ends_with($class, '\\ProductController');
            $request = $name::create('/', 'GET', [
                'search' => 'needle', 'unrelated' => 'drop', 'tenant_id' => '7', 'vendor_id' => $products ? '3,4' : '3',
                'brandId' => $products ? ['1', '2'] : '1', 'category_id' => $products ? '5,6' : '5',
                'perPage' => 11, 'sort_by' => 'id', 'isActive' => 'false',
            ]);
            $request->setRouteResolver(static fn () => $route);
            $request->setContainer($this->app)->setRedirector($this->app['redirect']);
            $request->validateResolved();
            $filters = $request->filters();
            self::assertSame('needle', $filters['search'], $class);
            self::assertSame(11, $request->validated('per_page'), $class);
            self::assertSame([], array_diff(array_keys($filters), $class::INDEX_FILTERS), $class);
            if ($products) {
                self::assertSame(['1', '2'], $filters['brandId']);
                self::assertSame(['5', '6'], $filters['categoryId']);
            }
            if (in_array('isActive', $class::INDEX_FILTERS, true)) {
                self::assertSame('0', $filters['isActive'], $class);
            }
            if (! str_contains($name, '\\Admin\\')) {
                self::assertArrayNotHasKey('tenantId', $filters, $class);
            }
            if (str_contains($name, '\\Vendor\\')) {
                self::assertArrayNotHasKey('vendorId', $filters, $class);
            }
        }
        self::assertCount(4, $guards);
    }

    public function test_country_filters_are_validated_before_the_list_query(): void
    {
        $this->actingAs(Admin::factory()->withPermissions(['countries.show'])->create(), 'admin-api');
        $this->getJson('/api/admin/v1/area/countries?search[]=bad&currency_id[]=1&perPage[]=10')
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors(['search', 'currencyId', 'per_page']);
    }
}
