<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Exceptions\Tenancy\TenantNotResolvable;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class UniformFailureEnvelopeTest extends TestCase
{
    public function test_all_resolution_failures_render_byte_identically(): void
    {
        Route::middleware('api')
            ->get('/api/__tenancy-failure/{cause}', static fn (): never => throw new TenantNotResolvable)
            ->name('admin-api.tenancy-failure-test');

        $bodies = [];
        foreach (['missing', 'malformed', 'unknown', 'suspended', 'non-member', 'unapproved-vendor', 'claim-mismatch'] as $cause) {
            $response = $this->getJson("/api/__tenancy-failure/{$cause}");
            $response->assertNotFound()->assertExactJson([
                'data' => null,
                'success' => false,
                'statusCode' => 404,
                'message' => __('basemodule::app.route-not-found'),
            ]);
            $bodies[] = $response->getContent();
        }

        self::assertCount(1, array_unique($bodies));
    }
}
