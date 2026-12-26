<?php

declare(strict_types=1);

namespace Modules\Loyalty\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Loyalty\App\Contracts\LoyaltyProgramServiceInterface;
use Modules\Loyalty\App\Enums\LoyaltyOutstandingPointsDisposition;
use Modules\Loyalty\App\Enums\LoyaltyProgramStatus;
use Modules\Loyalty\App\Enums\LoyaltyProgramVersionStatus;
use Modules\Loyalty\App\Enums\LoyaltyQualificationMetric;
use Modules\Loyalty\App\Exceptions\LoyaltyStateConflictException;
use Modules\Loyalty\App\Models\LoyaltyProgramVersion;
use Modules\Loyalty\App\Models\LoyaltyTierTranslation;
use Modules\Loyalty\Tests\CreatesLoyaltyFixtures;
use Tests\TestCase;

/**
 * Program/version lifecycle, one-default enforcement, monotonic tiers, and
 * guard/permission scoping. US4.
 */
final class LoyaltyGovernanceApiTest extends TestCase
{
    use CreatesLoyaltyFixtures, RefreshDatabase;

    public function test_show_program_returns_active_program(): void
    {
        [$tenant, , $program] = $this->loyaltyFixture();
        $service = app(LoyaltyProgramServiceInterface::class);

        $result = $service->showProgram($tenant->id);
        $this->assertSame($program->public_id, $result['public_id']);
        $this->assertSame(LoyaltyProgramStatus::ACTIVE->key(), $result['status']);
    }

    public function test_create_and_activate_version_retires_prior(): void
    {
        [$tenant, , $program] = $this->loyaltyFixture();
        $service = app(LoyaltyProgramServiceInterface::class);

        $draft = $service->createDraftVersion($tenant->id, actorId: 1, rules: ['earn_numerator' => 2]);
        $this->assertSame(LoyaltyProgramVersionStatus::DRAFT->key(), $draft['status'] ?? 'draft');

        $activated = $service->activateVersion($tenant->id, 1, $draft['public_id']);
        $this->assertSame(LoyaltyProgramVersionStatus::ACTIVE->key(), $activated['status']);

        // Prior version must now be retired.
        $priorActive = LoyaltyProgramVersion::query()
            ->where('tenant_id', $tenant->id)
            ->where('loyalty_program_id', $program->id)
            ->where('status', LoyaltyProgramVersionStatus::ACTIVE->value)
            ->count();
        $this->assertSame(1, $priorActive);
    }

    public function test_pause_resume_lifecycle(): void
    {
        [$tenant] = $this->loyaltyFixture();
        $service = app(LoyaltyProgramServiceInterface::class);

        $paused = $service->pauseProgram($tenant->id, 1);
        $this->assertSame(LoyaltyProgramStatus::PAUSED->key(), $paused['status']);

        $resumed = $service->resumeProgram($tenant->id, 1);
        $this->assertSame(LoyaltyProgramStatus::ACTIVE->key(), $resumed['status']);
    }

    public function test_wind_down_persists_disposition_and_blocks_early_deactivation(): void
    {
        [$tenant, , $program] = $this->loyaltyFixture();
        $service = app(LoyaltyProgramServiceInterface::class);

        $result = $service->beginWindDown($tenant->id, 1, [
            'outstanding_points_disposition' => LoyaltyOutstandingPointsDisposition::REDEEM_DURING_WIND_DOWN->value,
            'wind_down_ends_at' => now()->addDay(),
        ]);

        $this->assertSame(LoyaltyProgramStatus::WINDING_DOWN->key(), $result['status']);
        $program->refresh();
        $this->assertSame(
            LoyaltyOutstandingPointsDisposition::REDEEM_DURING_WIND_DOWN->value,
            $program->metadata['outstanding_points_disposition'],
        );

        $this->expectException(LoyaltyStateConflictException::class);
        $service->deactivateProgram($tenant->id, 1);
    }

    public function test_tier_governance_persists_translation_effective_dates_and_grace(): void
    {
        [$tenant] = $this->loyaltyFixture();
        $service = app(LoyaltyProgramServiceInterface::class);

        $created = $service->createTier($tenant->id, 1, [
            'code' => 'GOLD',
            'qualification_metric' => LoyaltyQualificationMetric::ROLLING_POINTS->value,
            'threshold_value' => 1000,
            'earn_multiplier_numerator' => 2,
            'earn_multiplier_denominator' => 1,
            'grace_period_days' => 30,
            'effective_from' => now(),
            'translations' => [
                ['locale' => 'en', 'name' => 'Gold'],
                ['locale' => 'ar', 'name' => 'ذهبي'],
            ],
        ]);

        $tier = $service->showTier($tenant->id, $created['public_id']);
        $this->assertSame(30, $tier['grace_period_days']);
        $this->assertCount(2, $tier['translations']);
        $this->assertNotNull($tier['effective_from']);
    }

    public function test_tier_translations_keep_the_verified_tenant_and_tier(): void
    {
        [$tenant] = $this->loyaltyFixture();
        $service = app(LoyaltyProgramServiceInterface::class);
        $tier = $service->createTier($tenant->id, 1, [
            'code' => 'BRONZE', 'threshold_value' => 1500,
            'translations' => [['locale' => 'en', 'name' => 'Bronze', 'tenant_id' => $tenant->id + 300]],
        ]);
        $row = LoyaltyTierTranslation::where('name', 'Bronze')->sole();
        self::assertSame((int) $tenant->id, (int) $row->tenant_id);
        $service->updateTier($tenant->id, 1, $tier['public_id'], [
            'translations' => [['locale' => 'en', 'name' => 'Metal', 'tenant_id' => 7800, 'loyalty_tier_id' => 7800]],
        ]);
        self::assertSame((int) $tenant->id, (int) $row->fresh()->tenant_id);
        self::assertSame((int) $row->loyalty_tier_id, (int) $row->fresh()->loyalty_tier_id);
        self::assertSame('Metal', $row->fresh()->name);
    }

    public function test_rejected_translation_rolls_back_the_tier(): void
    {
        [$tenant] = $this->loyaltyFixture();
        LoyaltyTierTranslation::creating(static fn () => false);
        try {
            app(LoyaltyProgramServiceInterface::class)->createTier($tenant->id, 1, [
                'code' => 'BRONZE', 'threshold_value' => 1500,
                'translations' => [['locale' => 'en', 'name' => 'Bronze']],
            ]);
            self::fail('Could not create a tier with a rejected translation.');
        } catch (\RuntimeException $e) {
            self::assertSame('Loyalty record could not be persisted.', $e->getMessage());
        }
        $this->assertDatabaseMissing('loyalty_tiers', ['tenant_id' => $tenant->id, 'code' => 'BRONZE']);
    }
}
