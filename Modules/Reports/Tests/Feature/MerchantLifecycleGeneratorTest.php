<?php

declare(strict_types=1);

namespace Modules\Reports\Tests\Feature;

use Carbon\CarbonImmutable;
use Mockery;
use Modules\Core\App\DTOs\RetainedEvidenceBatch;
use Modules\Order\App\Contracts\MerchantLifecycleCommerceReadInterface;
use Modules\Product\App\Contracts\MerchantLifecycleOfferReadInterface;
use Modules\Reports\App\Services\Generators\MerchantLifecycleGenerator;
use Modules\Reports\App\Support\MerchantLifecycleAccumulator;
use Modules\SettlementPayout\App\Contracts\MerchantLifecycleStatementReadInterface;
use Modules\Subscription\App\Contracts\MerchantApplicationLifecycleReadInterface;
use Modules\Subscription\App\Contracts\MerchantBillingLifecycleReadInterface;
use Modules\Tenant\App\Contracts\MerchantLifecycleReadInterface;
use Modules\Vendor\App\Contracts\MerchantWorkspaceLifecycleReadInterface;
use Tests\TestCase;

final class MerchantLifecycleGeneratorTest extends TestCase
{
    private function row(int $id = 1, int $tenant = 1, ?int $vendor = 9): array
    {
        return ['id' => $id, 'tenant_id' => $tenant, 'vendor_id' => $vendor, 'occurred_at' => '2026-08-01T10:00:00Z', 'recorded_at' => '2026-08-01T10:00:00Z',
            'is_test' => false, 'provenance_known' => true, 'baseline_proven' => true, 'coverage' => ['complete' => true],
            'owner_access' => ['observed' => false, 'occurred_at' => null, 'recorded_at' => null, 'first_proven' => false]];
    }

    private function ports(): array
    {
        return array_map(fn ($type) => Mockery::mock($type), [MerchantLifecycleReadInterface::class, MerchantWorkspaceLifecycleReadInterface::class,
            MerchantApplicationLifecycleReadInterface::class, MerchantBillingLifecycleReadInterface::class, MerchantLifecycleOfferReadInterface::class,
            MerchantLifecycleCommerceReadInterface::class, MerchantLifecycleStatementReadInterface::class]);
    }

    private function milestones(): array
    {
        return array_fill_keys(['funded_purchase', 'complete_dispatch', 'complete_delivery'],
            ['state' => 'not_observed', 'occurred_at' => null, 'recorded_at' => null, 'first_proven' => false, 'coverage_complete' => true]);
    }

    public function test_vendor_source_pipeline_never_reads_private_business_application_or_billing_populations(): void
    {
        $ports = $this->ports();
        foreach ([0, 2, 3] as $index) {
            $ports[$index]->shouldNotReceive('inceptionsBatch', 'applicationsBatch', 'episodesBatch', 'eventsBatch');
        }
        $ports[1]->shouldReceive('approvalsBatch')->once()->with(1, 9, Mockery::type(CarbonImmutable::class), Mockery::type(CarbonImmutable::class), Mockery::type(CarbonImmutable::class), 0)
            ->andReturn(new RetainedEvidenceBatch([$this->row()], 1, false, ['complete' => true]));
        $ports[4]->shouldReceive('forMerchant')->once()->with(1, 9, Mockery::type(CarbonImmutable::class), Mockery::type(CarbonImmutable::class))
            ->andReturn(['eligible_offer' => $this->milestones()['funded_purchase'], 'coverage' => ['complete' => true]]);
        $ports[5]->shouldReceive('forMerchant')->once()->andReturn(['milestones' => $this->milestones(), 'activity_months' => ['2026-08', '2026-09'], 'coverage' => ['complete' => true]]);
        $ports[6]->shouldReceive('forMerchant')->once()->andReturn(['reconciled_statement' => $this->milestones()['funded_purchase'], 'coverage' => ['complete' => true]]);
        $out = (new MerchantLifecycleGenerator(...$ports))->generateAt(1, 9, '2026-08-01', '2026-10-31', '2026-11-19 00:00:00');
        self::assertFalse($out['applications']['applicable']);
        self::assertFalse($out['billing_recovery']['applicable']);
        self::assertSame(['workspaces', 'offers', 'commerce', 'statements'], array_keys($out['coverage']['sources']));
        self::assertSame(1, $out['workspaces']['count']);
        self::assertSame(1, $out['activation']['workspaces']['milestones']['owner_access']['not_applicable']);
        self::assertSame('100.00', $out['commercial_retention']['workspaces']['cohorts'][0]['cells'][1]['repeat_retention_pct']);
    }

    public function test_wrong_workspace_source_is_rejected_before_any_milestone_query(): void
    {
        $ports = $this->ports();
        $ports[1]->shouldReceive('approvalsBatch')->once()->andReturn(new RetainedEvidenceBatch([$this->row(1, 2)], 1, false, ['complete' => true]));
        foreach ([4, 5, 6] as $index) {
            $ports[$index]->shouldNotReceive('forMerchant');
        }
        $this->expectException(\DomainException::class);
        (new MerchantLifecycleGenerator(...$ports))->generateAt(1, 9, '2026-08-01', '2026-10-31', '2026-11-19 00:00:00');
    }

    public function test_nonadvancing_page_fails_instead_of_looping_or_inventing_complete_coverage(): void
    {
        $ports = $this->ports();
        $ports[1]->shouldReceive('approvalsBatch')->once()->andReturn(new RetainedEvidenceBatch([], 0, true, ['complete' => true]));
        $this->expectException(\DomainException::class);
        (new MerchantLifecycleGenerator(...$ports))->generateAt(1, 9, '2026-08-01', '2026-10-31', '2026-11-19 00:00:00');
    }

    public function test_known_test_workspace_never_queries_live_milestones_or_enters_denominators(): void
    {
        $ports = $this->ports();
        $row = $this->row();
        $row['is_test'] = true;
        $ports[1]->shouldReceive('approvalsBatch')->once()->andReturn(new RetainedEvidenceBatch([$row], 1, false, ['complete' => true]));
        foreach ([4, 5, 6] as $index) {
            $ports[$index]->shouldNotReceive('forMerchant');
        }
        $out = (new MerchantLifecycleGenerator(...$ports))->generateAt(1, 9, '2026-08-01', '2026-10-31', '2026-11-19 00:00:00');
        self::assertSame(0, $out['workspaces']['count']);
        self::assertSame(1, $out['coverage']['test_excluded']);
    }

    public function test_unrelated_billing_history_does_not_fabricate_commercial_inactivity_or_suppress_supported_rate(): void
    {
        $report = new MerchantLifecycleAccumulator(false, CarbonImmutable::parse('2026-11-19T00:00:00Z'));
        $report->coverage('billing_episodes', ['complete' => false, 'reason' => 'sensitive text must never escape']);
        $report->merchant('businesses', $this->row(1, 1, null), [], ['2026-08'], true);
        $out = $report->result();
        self::assertFalse($out['coverage']['complete']);
        self::assertSame('source_incomplete', $out['coverage']['sources']['billing_episodes']['reason']);
        self::assertSame('100.00', $out['commercial_retention']['businesses']['cohorts'][0]['cells'][0]['activity_share_pct']);
    }

    public function test_retained_inception_with_unavailable_scope_is_counted_without_foreign_reads_or_fake_inactivity_rate(): void
    {
        $ports = $this->ports();
        $row = $this->row();
        $row['scope_unavailable'] = true;
        $ports[1]->shouldReceive('approvalsBatch')->once()->andReturn(new RetainedEvidenceBatch([$row], 1, false, ['complete' => false]));
        foreach ([4, 5, 6] as $index) {
            $ports[$index]->shouldNotReceive('forMerchant');
        }
        $out = (new MerchantLifecycleGenerator(...$ports))->generateAt(1, 9, '2026-08-01', '2026-10-31', '2026-11-19 00:00:00');
        self::assertSame(1, $out['workspaces']['count']);
        self::assertSame(1, $out['activation']['workspaces']['milestones']['funded_purchase']['unknown']);
        self::assertNull($out['commercial_retention']['workspaces']['cohorts'][0]['cells'][0]['activity_share_pct']);
    }
}
