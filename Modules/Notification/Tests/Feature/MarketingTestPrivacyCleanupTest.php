<?php

declare(strict_types=1);

namespace Modules\Notification\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Notification\App\Jobs\ExpireMarketingTestPayloads;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

final class MarketingTestPrivacyCleanupTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        app(TenantContextInterface::class)->end();
        parent::tearDown();
    }

    private function insert(int $tenantId, string $key, bool $expired = true): void
    {
        DB::table('marketing_test_acceptances')->insert(['tenant_id' => $tenantId, 'delivery_key' => hash('sha256', $key),
            'channel' => 2, 'encrypted_payload' => 'opaque-test-ciphertext', 'accepted_at' => now()->subDay(),
            'expires_at' => $expired ? now()->subMinute() : now()->addHour()]);
    }

    public function test_expiry_cleans_active_and_suspended_stores_without_reading_or_losing_dedup_keys(): void
    {
        $active = Tenant::factory()->create(['is_active' => 1]);
        $inactive = Tenant::factory()->create(['is_active' => 0]);
        $deleted = Tenant::factory()->create(['is_active' => 1]);
        $this->insert((int) $active->id, 'active');
        $this->insert((int) $inactive->id, 'inactive');
        $this->insert((int) $deleted->id, 'deleted');
        $this->insert((int) $inactive->id, 'unexpired', false);
        DB::table('tenants')->where('id', $deleted->id)->delete();
        app(TenantContextInterface::class)->initialize($active, Surface::CUSTOMER, Origin::STOREFRONT_ADDRESS);
        (new ExpireMarketingTestPayloads)->handle();
        (new ExpireMarketingTestPayloads)->handle();
        self::assertSame((int) $active->id, app(TenantContextInterface::class)->id());
        self::assertSame(0, DB::table('marketing_test_acceptances')->where('expires_at', '<=', now())->whereNotNull('encrypted_payload')->count());
        self::assertSame('opaque-test-ciphertext', DB::table('marketing_test_acceptances')->where('delivery_key', hash('sha256', 'unexpired'))->value('encrypted_payload'));
        self::assertTrue(DB::table('marketing_test_acceptances')->where('tenant_id', $inactive->id)->where('delivery_key', hash('sha256', 'inactive'))->exists());
        self::assertTrue(DB::table('marketing_test_acceptances')->where('tenant_id', $active->id)->where('delivery_key', hash('sha256', 'active'))->exists());
    }

    public function test_each_bounded_batch_commits_independently_and_failure_can_resume(): void
    {
        $tenant = Tenant::factory()->create();
        $rows = [];
        for ($i = 0; $i < 450; $i++) {
            $rows[] = ['tenant_id' => $tenant->id, 'delivery_key' => hash('sha256', 'batch:'.$i), 'channel' => 2,
                'encrypted_payload' => 'opaque-test-ciphertext', 'accepted_at' => now()->subDay(), 'expires_at' => now()->subMinute()];
        }
        DB::table('marketing_test_acceptances')->insert($rows);
        $updates = 0;
        $injectFailure = true;
        DB::listen(function ($query) use (&$updates, &$injectFailure): void {
            if (str_starts_with(strtolower($query->sql), 'update "marketing_test_acceptances"')) {
                $updates++;
                if ($injectFailure && $updates === 2) {
                    throw new \RuntimeException('Injected cleanup batch failure');
                }
            }
        });
        try {
            (new ExpireMarketingTestPayloads)->handle();
            self::fail('Second cleanup batch should fail.');
        } catch (\RuntimeException $error) {
            self::assertSame('Injected cleanup batch failure', $error->getMessage());
        }
        self::assertSame(200, DB::table('marketing_test_acceptances')->whereNull('encrypted_payload')->count());
        self::assertSame(250, DB::table('marketing_test_acceptances')->whereNotNull('encrypted_payload')->count());
        $injectFailure = false;
        (new ExpireMarketingTestPayloads)->handle();
        self::assertSame(450, DB::table('marketing_test_acceptances')->count());
        self::assertSame(0, DB::table('marketing_test_acceptances')->whereNotNull('encrypted_payload')->count());
    }
}
