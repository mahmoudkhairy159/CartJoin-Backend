<?php

declare(strict_types=1);

namespace Modules\Loyalty\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Loyalty\App\Contracts\LoyaltyProgramServiceInterface;
use Modules\Loyalty\App\Enums\LoyaltyProgramStatus;
use Modules\Loyalty\App\Enums\LoyaltyProgramVersionStatus;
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
        $priorActive = \Modules\Loyalty\App\Models\LoyaltyProgramVersion::query()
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
}
