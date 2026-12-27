<?php

declare(strict_types=1);

namespace Modules\Auth\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

final class CustomerContactValidationTest extends TestCase
{
    use RefreshDatabase;

    #[TestWith(['/api/platform/v1/customer/registration/challenges', 'phone'])]
    #[TestWith(['/api/platform/v1/customer/forgot-password', 'identity'])]
    #[TestWith(['/api/platform/v1/customer/reset-password', 'identity'])]
    #[TestWith(['/api/user/v1/auth/forgot-password', 'identity'])]
    #[TestWith(['/api/user/v1/auth/forgot-password/resend-code', 'identity'])]
    #[TestWith(['/api/user/v1/auth/reset-password', 'identity'])]
    #[TestWith(['/api/user/v1/auth/reset-password/verify-code', 'identity'])]
    #[TestWith(['/api/user/v1/auth/phone/change/request', 'phone'])]
    #[TestWith(['/api/user/v1/auth/login', 'password'])]
    #[TestWith(['/api/platform/v1/customer/login', 'password'])]
    public function test_non_text_contact_fields_produce_validation_errors(string $route, string $field): void
    {
        $tenant = Tenant::factory()->create(['is_active' => 1]);
        if (str_contains($route, '/phone/change/')) {
            $this->actingAs(User::factory()->create(['tenant_id' => $tenant->id]), 'user-api');
        }
        $this->postJson($route, ['identity' => 'customer@example.test', $field => ['invalid']], [
            'X-Tenant-ID' => (string) $tenant->id,
        ])->assertUnprocessable()->assertJsonPath('success', false)->assertJsonValidationErrors($field);
    }

    public function test_storefront_recovery_localizes_the_legacy_phone_alias(): void
    {
        $tenant = Tenant::factory()->create(['is_active' => 1]);
        foreach (['forgot-password', 'reset-password'] as $action) {
            $this->postJson('/api/user/v1/auth/'.$action, ['phone' => 'invalid'], [
                'Accept-Language' => 'ar',
                'X-Tenant-ID' => (string) $tenant->id,
            ])->assertUnprocessable()->assertJsonPath('errors.identity.0', __('auth::customer.invalid_identity', [], 'ar'));
        }
    }

    public function test_customer_rejection_is_distinct_from_the_admin_contact_restriction(): void
    {
        $tenant = Tenant::factory()->create(['is_active' => 1]);
        $customer = User::factory()->create(['tenant_id' => $tenant->id])->refresh();
        $token = $this->postJson('/api/platform/v1/customer/login', [
            'identity' => $customer->email,
            'password' => 'Sup3rSecret!1',
        ])->assertOk()->json('data.token');
        foreach (['en', 'ar'] as $locale) {
            $this->app['auth']->forgetGuards();
            $message = __('auth::customer.contact_change_rejected', [], $locale);
            self::assertTrue(app('translator')->hasForLocale('auth::customer.contact_change_rejected', $locale));
            self::assertNotSame(__('auth::customer.contact_change_unavailable', [], $locale), $message);
            $this->postJson('/api/user/v1/auth/phone/change/request', [
                'phone' => '+201099880092',
                'current_password' => 'incorrect',
            ], [
                'Accept-Language' => $locale,
                'Authorization' => 'Bearer '.$token,
                'X-Tenant-ID' => (string) $tenant->id,
            ])->assertUnprocessable()->assertJsonPath('errors.current_password.0', $message);
        }
    }
}
