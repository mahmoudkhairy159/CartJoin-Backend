<?php

declare(strict_types=1);

namespace Modules\Subscription\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Auth\App\Support\OtpHash;
use Modules\Subscription\App\Contracts\MerchantOnboardingServiceInterface;
use Modules\Subscription\App\Enums\ApplicationStatus;
use Tests\TestCase;

final class ApplicationCorrectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_missing_upload_preserves_the_challenge_until_all_requested_documents_arrive(): void
    {
        $application = app(MerchantOnboardingServiceInterface::class)->submit([
            'business_name' => 'Example Store', 'owner_name' => 'Example Owner',
            'phone' => '+201012345678', 'email' => null, 'requested_mode' => 2,
            'idempotency_key' => (string) Str::uuid(),
        ]);
        $application->forceFill([
            'status' => ApplicationStatus::CHANGES_REQUESTED,
            'correction_challenge' => (string) Str::uuid(),
            'correction_code_hash' => OtpHash::make('012345'),
            'correction_expires_at' => now()->addMinutes(10),
        ])->saveOrFail();
        $documents = DB::table('merchant_application_documents');
        foreach (['registration', 'licence'] as $type) {
            $documents->insert([
                'application_id' => $application->id, 'reference' => (string) Str::uuid(), 'type' => $type,
            ]);
        }
        $upload = fn (string $type) => DB::table('merchant_application_documents')
            ->where('application_id', $application->id)->where('type', $type)
            ->update(['uploaded_at' => now(), 'storage_key' => 'fixture/'.$type]);
        $upload('registration');

        $url = '/api/platform/v1/merchant-applications/resubmit';
        $data = [
            'reference' => $application->reference, 'phone' => $application->phone,
            'challenge_id' => $application->correction_challenge, 'code' => '012345',
            'business_name' => 'Corrected Store', 'owner_name' => 'Example Owner',
        ];
        $this->postJson($url, [...$data, 'code' => '999999'])->assertUnprocessable()
            ->assertJsonValidationErrors('code')->assertJsonMissingPath('errors.documents');
        $this->assertSame(1, (int) $application->refresh()->correction_attempts);
        $this->postJson($url, $data)->assertUnprocessable()->assertJsonValidationErrors('documents')
            ->assertJsonPath('success', false)->assertJsonPath('statusCode', 422);
        $this->assertSame(ApplicationStatus::CHANGES_REQUESTED, $application->refresh()->status);
        $this->assertSame('Example Store', $application->business_name);

        $upload('licence');
        $other = app(MerchantOnboardingServiceInterface::class)->submit([
            'business_name' => 'Another Store', 'owner_name' => 'Another Owner',
            'phone' => '+201012345679', 'email' => null, 'requested_mode' => 1,
            'idempotency_key' => (string) Str::uuid(),
        ]);
        $documents->insert([
            'application_id' => $other->id, 'reference' => (string) Str::uuid(), 'type' => 'licence',
        ]);
        $this->postJson($url, $data)->assertOk()->assertJsonPath('data.status', ApplicationStatus::SUBMITTED->value);
        $this->assertSame('Corrected Store', $application->refresh()->business_name);
        $this->assertNull($application->correction_challenge);
        $this->postJson($url, $data)->assertUnprocessable()->assertJsonValidationErrors('code');
    }
}
