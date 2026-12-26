<?php

declare(strict_types=1);

namespace Modules\Subscription\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Admin\App\Models\Admin;
use Modules\Auth\App\Support\OtpHash;
use Modules\Subscription\App\Contracts\ApplicationCorrectionInterface;
use Modules\Subscription\App\Contracts\MerchantOnboardingServiceInterface;
use Modules\Subscription\App\Contracts\MerchantOwnerSetupServiceInterface;
use Modules\Subscription\App\Enums\ApplicationStatus;
use Modules\Subscription\App\Jobs\DeliverMerchantOwnerSetupCode;
use Modules\Subscription\App\Jobs\SendApplicationCorrectionCode;
use Modules\Subscription\App\Models\MerchantApplication;
use Modules\Subscription\App\Models\MerchantOwnerSetup;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

final class MerchantPersistenceTest extends TestCase
{
    use RefreshDatabase;

    private function application(): MerchantApplication
    {
        Bus::fake();

        return app(MerchantOnboardingServiceInterface::class)->submit([
            'business_name' => 'Example Store', 'owner_name' => 'Example Owner',
            'phone' => '+201012345678', 'requested_mode' => 1, 'idempotency_key' => (string) Str::uuid(),
        ])->refresh();
    }

    private function rejected(callable $action, string $model): void
    {
        try {
            $action();
            self::fail('A refused persistence step must abort the operation.');
        } catch (\RuntimeException $error) {
            self::assertSame(class_basename($model).' write was rejected.', $error->getMessage());
        }
    }

    public function test_refused_review_decision_cannot_create_history_or_request_corrections(): void
    {
        $application = $this->application();
        $reviewer = Admin::factory()->create();
        MerchantApplication::updating(static fn () => false);
        $this->rejected(fn () => app(MerchantOnboardingServiceInterface::class)
            ->requestCorrections($application->id, $reviewer->id, $application->revision, 'Please correct the store name.'), MerchantApplication::class);
        self::assertSame(ApplicationStatus::SUBMITTED, $application->fresh()->status);
        $this->assertDatabaseMissing('merchant_application_reviews', ['application_id' => $application->id]);
    }

    #[TestWith(['challenge'])]
    #[TestWith(['attempt'])]
    #[TestWith(['resubmit'])]
    public function test_refused_correction_never_consumes_a_code_or_issues_a_new_one(string $action): void
    {
        $application = $this->application();
        $application->forceFill(['status' => ApplicationStatus::CHANGES_REQUESTED,
            'correction_challenge' => (string) Str::uuid(), 'correction_code_hash' => OtpHash::make('012345'),
            'correction_expires_at' => now()->addMinutes(10),
        ])->save();
        $this->travel(2)->minutes();
        MerchantApplication::updating(static fn () => false);
        $service = app(ApplicationCorrectionInterface::class);
        $this->rejected(fn () => $action === 'challenge'
            ? $service->challenge($application->reference, $application->phone)
            : $service->resubmit([
                'reference' => $application->reference, 'phone' => $application->phone,
                'challenge_id' => $application->correction_challenge, 'code' => $action === 'attempt' ? '999999' : '012345',
                'business_name' => 'Revised shop', 'owner_name' => 'Example Owner',
            ]), MerchantApplication::class);
        self::assertSame($application->correction_challenge, $application->fresh()->correction_challenge);
        self::assertSame(ApplicationStatus::CHANGES_REQUESTED, $application->fresh()->status);
        $this->assertDatabaseMissing('merchant_application_reviews', ['application_id' => $application->id]);
        Bus::assertNotDispatched(SendApplicationCorrectionCode::class);
    }

    #[TestWith(['challenge'])]
    #[TestWith(['attempt'])]
    #[TestWith(['owner'])]
    #[TestWith(['completion'])]
    public function test_refused_owner_setup_cannot_queue_an_invalid_code_or_complete_access(string $action): void
    {
        $application = $this->application();
        $tenant = Tenant::factory()->create();
        $owner = TenantAdmin::factory()->owner()->create(['tenant_id' => $tenant->id, 'phone' => $application->phone]);
        $application->update(['status' => ApplicationStatus::PROVISIONED, 'tenant_id' => $tenant->id]);
        $setup = MerchantOwnerSetup::create(['application_id' => $application->id, 'tenant_id' => $tenant->id,
            'owner_id' => $owner->id, 'delivery_status' => MerchantOwnerSetup::SENT,
            'challenge_id' => (string) Str::uuid(), 'otp_hash' => OtpHash::make('012345'), 'expires_at' => now()->addMinutes(10)]);
        $this->travel(2)->minutes();
        $model = $action === 'owner' ? TenantAdmin::class : MerchantOwnerSetup::class;
        $model::updating(static fn () => false);
        $service = app(MerchantOwnerSetupServiceInterface::class);
        $this->rejected(fn () => $action === 'challenge'
            ? $service->challenge($application->reference, $application->phone)
            : $service->complete($application->reference, $application->phone, $setup->challenge_id,
                $action === 'attempt' ? '999999' : '012345', 'Owner-Test!42'), $model);
        self::assertSame($owner->getAuthPassword(), $owner->fresh()->getAuthPassword());
        self::assertNull($setup->fresh()->completed_at);
        self::assertSame($setup->challenge_id, $setup->fresh()->challenge_id);
        self::assertFalse(DB::table('audit_logs')->where('event', 'merchant.owner_setup_completed')->exists());
        Bus::assertNotDispatched(DeliverMerchantOwnerSetupCode::class);
    }
}
