<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class VendorAdminRequestBoundaryTest extends TestCase
{
    public static function protectedRoutes(): iterable
    {
        foreach ([
            'admin' => ['vendor-admins', 'vendor-roles', 'vendor-permissions'],
            'vendor' => ['vendor-staff', 'vendor-roles', 'permissions'],
        ] as $guard => $resources) {
            foreach ($resources as $resource) {
                yield $guard.' '.$resource => ["/api/{$guard}/v1/{$resource}"];
            }
        }
    }

    #[DataProvider('protectedRoutes')]
    public function test_vendor_read_query_does_not_consume_controller_config_before_authentication(string $path): void
    {
        $this->getJson($path.'?_config=bad')->assertUnauthorized();
    }
}
