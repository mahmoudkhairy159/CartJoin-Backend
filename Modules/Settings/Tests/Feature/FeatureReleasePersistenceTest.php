<?php

declare(strict_types=1);

namespace Modules\Settings\Tests\Feature;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Modules\Admin\App\Models\Admin;
use Modules\Settings\App\Contracts\FeatureReleaseOperationsInterface;
use Modules\Settings\App\Contracts\FeatureReleaseServiceInterface;
use Modules\Settings\App\Contracts\FeatureReleaseWorkflowInterface;
use Modules\Settings\App\Jobs\DeliverFeatureReleaseNoticeJob;
use Modules\Settings\App\Models\FeatureRelease;
use Modules\Settings\App\Models\FeatureReleaseNotice;
use Modules\Settings\App\Models\FeatureReleaseRollout;
use Modules\Settings\App\Models\FeatureReleaseStage;
use Modules\Settings\App\Support\FlashSaleRelease;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class FeatureReleasePersistenceTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'storefront.catalog-quick-filters';

    private Admin $operator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeTime();
        $this->operator = Admin::factory()->withPermissions(['settings.feature-releases.manage', 'settings.feature-releases.show'])->create();
        $this->actingAs($this->operator, 'admin-api');
    }

    public static function rejectedUpdates(): array
    {
        return [
            'stage marker' => [FeatureReleaseStage::class],
            'next stage' => [FeatureReleaseRollout::class],
            'audience policy' => [FeatureRelease::class],
        ];
    }

    #[DataProvider('rejectedUpdates')]
    public function test_rejected_advance_preserves_the_pending_stage_revision_and_audience(string $model): void
    {
        $workflow = app(FeatureReleaseWorkflowInterface::class);
        $policies = app(FeatureReleaseServiceInterface::class);
        $pilot = Tenant::factory()->create(['is_active' => 1]);
        $workflow->draft(self::KEY, null, [$this->stage($pilot)], 'Create pilot', 0, $this->operator->id);
        $id = $policies->detail(self::KEY)['rollout']['id'];
        $workflow->transition(self::KEY, $id, 'submit', 'Schedule pilot', 1, $this->operator->id);
        $this->travel(6)->minutes();
        $before = $policies->detail(self::KEY);
        self::assertSame('scheduled', $before['rollout']['status']);
        $advance = fn () => $workflow->transition(self::KEY, $id, 'advance', 'Apply pilot', 2, $this->operator->id);

        $this->reject($model, 'updating', $advance);

        self::assertSame($before, $policies->detail(self::KEY));
        $this->assertDatabaseMissing('feature_release_snapshots', [
            'feature_release_id' => FeatureRelease::query()->where('key', self::KEY)->sole()->id,
            'revision' => 3,
        ]);
        $advance();
        $after = $policies->detail(self::KEY);
        self::assertSame(3, $after['revision']);
        self::assertSame([$pilot->id], $after['tenant_ids']);
        self::assertNotNull($after['rollout']['stages'][0]['applied_at']);
    }

    public static function stageChanges(): array
    {
        return [['creating'], ['deleting']];
    }

    #[DataProvider('stageChanges')]
    public function test_rejected_replacement_stage_restores_the_existing_draft(string $event): void
    {
        $workflow = app(FeatureReleaseWorkflowInterface::class);
        $policies = app(FeatureReleaseServiceInterface::class);
        $stage = $this->stage(Tenant::factory()->create(['is_active' => 1]));
        $workflow->draft(self::KEY, null, [$stage], 'First draft', 0, $this->operator->id);
        $before = $policies->detail(self::KEY);
        $stage['owner'] = 'New owner';
        $this->reject(FeatureReleaseStage::class, $event, fn () => $workflow->draft(
            self::KEY, $before['rollout']['id'], [$stage], 'Changed draft', 1, $this->operator->id,
        ));
        self::assertSame($before, $policies->detail(self::KEY));
    }

    public static function noticeOutcomes(): array
    {
        return ['sent to owner' => [false], 'cancelled after revision change' => [true]];
    }

    #[DataProvider('noticeOutcomes')]
    public function test_rejected_notice_state_rolls_back_inbox_writes_and_can_be_retried(bool $stale): void
    {
        Bus::fake([DeliverFeatureReleaseNoticeJob::class]);
        $store = Tenant::factory()->create(['is_active' => 1]);
        TenantAdmin::factory()->create(['tenant_id' => $store->id, 'is_owner' => 1, 'is_active' => 1]);
        FeatureRelease::query()->where('key', FlashSaleRelease::KEY)->update([
            'enabled' => 1, 'percentage' => 100, 'completed' => 1, 'expires_at' => null,
        ]);
        $operations = app(FeatureReleaseOperationsInterface::class);
        $operations->queueNotice(FlashSaleRelease::KEY, 0, $this->operator->id, [
            'tenant_ids' => [$store->id],
            'title' => ['en' => 'Flash sales', 'ar' => 'عروض سريعة'],
            'body' => ['en' => 'Ready to use', 'ar' => 'متاحة الآن'],
        ]);
        $notice = FeatureReleaseNotice::query()->sole();
        if ($stale) {
            app(FeatureReleaseWorkflowInterface::class)->emergencyDisable(FlashSaleRelease::KEY, 'Stop release', 0);
        }
        $deliver = fn () => $operations->deliverNotice($notice->id);
        $this->reject(FeatureReleaseNotice::class, 'updating', $deliver);
        $this->assertDatabaseCount('system_notifications', 0);
        self::assertNull($notice->refresh()->cancelled_at);
        self::assertNull($notice->delivered_at);

        $deliver();
        $deliver();
        $this->assertDatabaseCount('system_notifications', $stale ? 0 : 1);
        self::assertNotNull($stale ? $notice->refresh()->cancelled_at : $notice->refresh()->delivered_at);
    }

    private function stage(Tenant $pilot): array
    {
        return [
            'tenant_ids' => [$pilot->id], 'enabled' => true, 'percentage' => 0, 'owner' => 'Release operator',
            'expires_at' => now()->addHour()->toIso8601String(), 'scheduled_at' => now()->addMinutes(5)->toIso8601String(),
        ];
    }

    /** @param class-string<Model> $model */
    private function reject(string $model, string $event, callable $action): void
    {
        $dispatcher = $model::getEventDispatcher();
        $model::setEventDispatcher(clone $dispatcher);
        try {
            $model::$event(static fn () => false);
            $action();
        } catch (\RuntimeException $exception) {
            self::assertStringContainsString('was not saved', $exception->getMessage());

            return;
        } finally {
            $model::setEventDispatcher($dispatcher);
        }
        self::fail('A rejected write must abort the release transaction.');
    }
}
