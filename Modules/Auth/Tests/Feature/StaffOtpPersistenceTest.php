<?php

declare(strict_types=1);

namespace Modules\Auth\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\AdminOTP;
use Modules\Auth\App\Services\Admin\PasswordResetService as AdminReset;
use Modules\Auth\App\Services\Tenant\PasswordResetService as TenantReset;
use Modules\Auth\App\Services\Vendor\PasswordResetService as VendorReset;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantOTP;
use Modules\Vendor\App\Models\Vendor;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Modules\VendorAdmin\App\Models\VendorAdminOtp;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class StaffOtpPersistenceTest extends TestCase
{
    use RefreshDatabase;

    public static function guards(): array
    {
        return [
            'platform' => [AdminReset::class, AdminOTP::class],
            'tenant' => [TenantReset::class, TenantOTP::class],
            'vendor' => [VendorReset::class, VendorAdminOtp::class],
        ];
    }

    #[DataProvider('guards')]
    public function test_rejected_reset_code_is_never_sent(string $service, string $model): void
    {
        Notification::fake();
        $owner = $this->staff($service);
        $this->reject($model, 'creating', fn () => app($service)->dispatchResetOtp($owner));
        Notification::assertNothingSent();
        self::assertSame(0, $model::count());
    }

    #[DataProvider('guards')]
    public function test_cancelled_attempt_is_reported_and_preserves_the_counter(string $service, string $model): void
    {
        $owner = $this->staff($service);
        $reset = app($service);
        $reset->storeOtpRecord($owner->id, '123456', now()->addMinutes(5));
        $record = $reset->getLatestOtpRecord($owner->id);
        $this->reject($model, 'updating', fn () => $reset->incrementOtpAttempts($record));
        self::assertSame(0, (int) $record->fresh()->attempts);
        $reset->incrementOtpAttempts($record->fresh());
        self::assertSame(1, (int) $record->fresh()->attempts);
    }

    #[DataProvider('guards')]
    public function test_lookups_expire_at_the_deadline_and_never_purge_another_owners_record(string $service, string $model): void
    {
        $this->freezeSecond();
        $owner = $this->staff($service);
        $other = $this->staff($service);
        $reset = app($service);
        $reset->storeOtpRecord($other->id, '234567', now()->subSecond());
        $otherCode = $model::firstOrFail();
        $reset->storeOtpRecord($owner->id, '123456', now());
        self::assertNull($reset->getLatestOtpRecord($owner->id));
        self::assertFalse($reset->hasValidOtpRecord($owner->id));
        self::assertNotNull($otherCode->fresh());
    }

    private function staff(string $service): Admin|TenantAdmin|VendorAdmin
    {
        return match ($service) {
            AdminReset::class => Admin::factory()->create(),
            TenantReset::class => TenantAdmin::factory()->create(['tenant_id' => Tenant::factory()->create()->id]),
            VendorReset::class => VendorAdmin::factory()->create(['vendor_id' => Vendor::factory()->create()->id]),
        };
    }

    private function reject(string $model, string $event, callable $operation): void
    {
        $events = $model::getEventDispatcher();
        $model::setEventDispatcher(clone $events);
        try {
            $model::$event(static fn () => false);
            $operation();
        } catch (\RuntimeException $error) {
            self::assertStringContainsString('not saved', $error->getMessage());

            return;
        } finally {
            $model::setEventDispatcher($events);
        }
        self::fail('The reset code operation accepted a rejected write.');
    }
}
