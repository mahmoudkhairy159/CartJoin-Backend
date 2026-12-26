<?php

declare(strict_types=1);

namespace Modules\Auth\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Modules\Auth\App\Contracts\User\CustomerSocialLinkInterface;
use Modules\User\App\Models\User;
use Tests\TestCase;

final class CustomerSocialLinkBoundaryTest extends TestCase
{
    use RefreshDatabase;

    private const LINK = '/api/platform/v1/customer/social-links/google';

    public function test_callback_bounds_bytes_and_refuses_structured_values_before_token_exchange(): void
    {
        Http::preventStrayRequests();
        $this->mock(CustomerSocialLinkInterface::class)->shouldNotReceive('receive');
        foreach ([['code' => ['code']], ['code' => str_repeat('é', 1025)], ['state' => ['state']]] as $fields) {
            $this->getJson(self::LINK.'/callback?'.http_build_query($fields + ['state' => 'state', 'code' => 'code']))
                ->assertUnprocessable()->assertJsonPath('success', false)->assertJsonPath('statusCode', 422);
        }
        Http::assertNothingSent();
    }

    public function test_callback_consumes_only_query_values_and_returns_a_private_confirmation(): void
    {
        $this->mock(CustomerSocialLinkInterface::class)->shouldReceive('receive')->once()->with('state', 'code');
        $this->getJson(self::LINK.'/callback?state=state&code=code')->assertOk()
            ->assertHeader('Referrer-Policy', 'no-referrer')->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_confirmation_requires_a_string_and_the_authenticated_customer(): void
    {
        $customer = User::factory()->create();
        $this->mock(CustomerSocialLinkInterface::class)->shouldReceive('confirm')->once()->with($customer, 'linked');
        $this->actingAs($customer, 'user-api')->postJson(self::LINK.'/confirm', ['state' => ['bad']])
            ->assertUnprocessable()->assertJsonValidationErrors('state');
        $this->postJson(self::LINK.'/confirm', ['state' => 'linked'])->assertOk();
    }
}
