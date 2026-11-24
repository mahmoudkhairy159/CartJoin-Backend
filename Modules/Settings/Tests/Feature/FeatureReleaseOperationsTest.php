<?php

declare(strict_types=1);

namespace Modules\Settings\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Modules\Admin\App\Models\Admin;
use Modules\Settings\App\Contracts\FeatureReleaseOperationsInterface;
use Modules\Settings\App\Jobs\DeliverFeatureReleaseNoticeJob;
use Modules\Settings\App\Models\FeatureRelease;
use Modules\Settings\App\Support\FlashSaleRelease;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Tests\TestCase;

final class FeatureReleaseOperationsTest extends TestCase
{
    use RefreshDatabase;

    private const PATH = '/api/admin/v1/settings/feature-releases/flash-sales.buyer';

    public function test_merchant_notice_is_revision_bound_and_delivers_once_to_selected_active_owners(): void
    {
        Bus::fake([DeliverFeatureReleaseNoticeJob::class]);
        $store = Tenant::factory()->create();
        $otherStore = Tenant::factory()->create();
        $owner = TenantAdmin::factory()->create(['tenant_id' => $store->id, 'is_owner' => 1]);
        $otherOwner = TenantAdmin::factory()->create(['tenant_id' => $otherStore->id, 'is_owner' => 1]);
        $inactive = TenantAdmin::factory()->create(['tenant_id' => $store->id, 'is_owner' => 1, 'is_active' => 0]);
        $staff = TenantAdmin::factory()->create(['tenant_id' => $store->id, 'is_owner' => 0]);
        FeatureRelease::query()->where('key', FlashSaleRelease::KEY)->update([
            'enabled' => 1, 'percentage' => 100, 'completed' => 1, 'expires_at' => null,
        ]);

        $copy = [
            'tenant_ids' => [$store->id],
            'title' => ['en' => 'Flash sales are available', 'ar' => 'عروض البيع السريع متاحة'],
            'body' => ['en' => 'You can publish campaigns from your dashboard.', 'ar' => 'يمكنك نشر الحملات من لوحة التحكم.'],
        ];
        $this->actingAs(Admin::factory()->withPermissions(['settings.feature-releases.show'])->create(), 'admin-api');
        $this->postJson(self::PATH.'/notices', $copy, ['X-Settings-Revision' => '0'])->assertForbidden();

        $this->actingAs(Admin::factory()->withPermissions(['settings.feature-releases.communicate', 'settings.feature-releases.show'])->create(), 'admin-api');
        $this->postJson(self::PATH.'/notices', $copy, ['X-Settings-Revision' => '1'])->assertConflict();
        $this->postJson(self::PATH.'/notices', $copy, ['X-Settings-Revision' => '0'])
            ->assertAccepted()->assertJsonPath('data.status', 'queued');
        $this->postJson(self::PATH.'/notices', $copy, ['X-Settings-Revision' => '0'])->assertAccepted();
        $this->assertDatabaseCount('feature_release_notices', 1);

        $noticeId = (int) DB::table('feature_release_notices')->value('id');
        $operations = app(FeatureReleaseOperationsInterface::class);
        $operations->deliverNotice($noticeId);
        $operations->deliverNotice($noticeId);

        $this->getJson(self::PATH.'/health')->assertOk()->assertJsonPath('data.notice.recipient_count', 1)
            ->assertJsonPath('data.notice.status', 'delivered');
        $this->assertDatabaseHas('system_notifications', [
            'tenant_id' => $store->id, 'user_type' => TenantAdmin::class, 'user_id' => $owner->id,
        ]);
        foreach ([$otherOwner, $inactive, $staff] as $recipient) {
            $this->assertDatabaseMissing('system_notifications', [
                'user_type' => TenantAdmin::class, 'user_id' => $recipient->id,
            ]);
        }
    }
}
