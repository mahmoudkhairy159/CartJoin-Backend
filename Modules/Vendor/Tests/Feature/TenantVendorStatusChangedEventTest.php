<?php

declare(strict_types=1);

namespace Modules\Vendor\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Events\TenantVendorStatusChanged;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Services\TenantVendorService;
use Tests\TestCase;

/**
 * Verifies the additive TenantVendorStatusChanged event (spec 073-storefront,
 * research R4) fires on every TenantVendorService status transition and
 * carries the correct payload. Additive — does not assert any pre-existing
 * Vendor behavior changed.
 */
class TenantVendorStatusChangedEventTest extends TestCase
{
    use RefreshDatabase;

    public function test_suspend_dispatches_event_with_correct_payload(): void
    {
        Event::fake([TenantVendorStatusChanged::class]);

        $association = $this->approvedAssociation();

        app(TenantVendorService::class)->suspend($association->id);

        Event::assertDispatched(TenantVendorStatusChanged::class, function (TenantVendorStatusChanged $e) use ($association): bool {
            return $e->tenantVendorId === (int) $association->id
                && $e->tenantId === (int) $association->tenant_id
                && $e->vendorId === (int) $association->vendor_id
                && $e->status === TenantVendorStatus::SUSPENDED
                && $e->previousStatus === TenantVendorStatus::APPROVED;
        });
    }

    public function test_event_not_dispatched_on_failed_transition(): void
    {
        Event::fake([TenantVendorStatusChanged::class]);

        $association = $this->pendingAssociation(); // pending -> suspended is illegal

        try {
            app(TenantVendorService::class)->suspend($association->id);
        } catch (\Throwable $e) {
            // expected: illegal transition
        }

        Event::assertNotDispatched(TenantVendorStatusChanged::class);
    }

    private function approvedAssociation(): TenantVendor
    {
        return $this->association(TenantVendorStatus::APPROVED);
    }

    private function pendingAssociation(): TenantVendor
    {
        return $this->association(TenantVendorStatus::PENDING);
    }

    private function association(TenantVendorStatus $status): TenantVendor
    {
        return TenantVendor::create([
            'tenant_id' => 1,
            'vendor_id' => 1,
            'status' => $status,
        ]);
    }
}
