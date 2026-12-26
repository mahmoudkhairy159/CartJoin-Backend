<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Faqs\App\Models\Faq;
use Modules\Tenant\App\Models\Tenant;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Feature 077 recorded the old manual scoping and FAQ toggle/vendor defects
 * in package-surface.md. These assertions exercise current model isolation
 * after each guard's workspace is resolved, independently of HTTP permissions.
 */
final class BaselineIsolationTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{Surface, Origin}> */
    public static function guardProvider(): array
    {
        return [
            'admin-api acting in a tenant' => [Surface::PLATFORM_ADMIN, Origin::EXPLICIT_ADMIN_ACT_AS],
            'tenant-api' => [Surface::TENANT_ADMIN, Origin::AUTH_CLAIM],
            'vendor-api' => [Surface::VENDOR_ADMIN, Origin::APPROVED_WORKSPACE],
            'user-api' => [Surface::CUSTOMER, Origin::STOREFRONT_ADDRESS],
        ];
    }

    #[DataProvider('guardProvider')]
    public function test_resolved_workspace_isolates_reads_updates_and_deletes(Surface $surface, Origin $origin): void
    {
        $first = Tenant::factory()->create(['is_active' => 1]);
        $second = Tenant::factory()->create(['is_active' => 1]);
        $context = app(TenantContextInterface::class);
        $create = static fn () => Faq::query()->create(['sort_order' => 1, 'is_active' => 1]);
        $foreign = $context->run($second, $surface, $origin, $create);

        $context->run($first, $surface, $origin, function () use ($first, $foreign, $create): void {
            $own = $create();
            self::assertSame((int) $first->id, (int) $own->tenant_id);
            self::assertNotNull(Faq::query()->find($own->id));
            self::assertNull(Faq::query()->find($foreign->id));
            self::assertNull((new Faq)->resolveRouteBinding($foreign->id));
            self::assertSame(0, Faq::query()->whereKey($foreign->id)->update(['sort_order' => 9]));
            self::assertSame(0, Faq::query()->whereKey($foreign->id)->delete());
            self::assertSame(1, Faq::query()->whereKey($own->id)->update(['sort_order' => 2]));
            self::assertSame(1, Faq::query()->whereKey($own->id)->delete());
        });

        self::assertNull($context->id());
        self::assertFalse($context->check());
        $this->assertDatabaseHas('faqs', ['id' => $foreign->id, 'tenant_id' => $second->id, 'sort_order' => 1]);
        $this->assertDatabaseMissing('faqs', ['tenant_id' => $first->id]);
    }
}
