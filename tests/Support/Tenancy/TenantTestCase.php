<?php

declare(strict_types=1);

namespace Tests\Support\Tenancy;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Models\Vendor;
use Tests\TestCase;

abstract class TenantTestCase extends TestCase
{
    use RefreshDatabase;

    protected Tenant $tenant;

    protected Tenant $otherTenant;

    protected Tenant $pendingTenant;

    protected Tenant $rejectedTenant;

    protected Vendor $vendor;

    protected function setUp(): void
    {
        parent::setUp();

        $fixtures = TenantFixtures::vendorWorkspaceMatrix();

        $this->tenant = $fixtures['tenant'];
        $this->otherTenant = $fixtures['otherTenant'];
        $this->pendingTenant = $fixtures['pendingTenant'];
        $this->rejectedTenant = $fixtures['rejectedTenant'];
        $this->vendor = $fixtures['vendor'];
    }
}
