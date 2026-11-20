<?php

declare(strict_types=1);

namespace Modules\Loyalty\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use Modules\Core\Database\Seeders\Concerns\ReportsSeederStatistics;
use Modules\Core\Database\Seeders\Concerns\SeedsWithUtcTimestamps;
use Modules\Currency\App\Models\Currency;
use Modules\Loyalty\App\Enums\LoyaltyProgramStatus;
use Modules\Loyalty\App\Enums\LoyaltyProgramVersionStatus;
use Modules\Loyalty\App\Models\LoyaltyProgramVersion;
use Modules\Loyalty\App\Models\LoyaltyProgram;
use Modules\Tenant\App\Models\Tenant;

/**
 * Default Egyptian loyalty program per tenant (1 EGP spent ≈ 1 point).
 */
class LoyaltySeeder extends Seeder
{
    use ReportsSeederStatistics;
    use SeedsWithUtcTimestamps;

    public function run(): void
    {
        $egpId = Currency::query()->where('code', 'EGP')->value('id');
        $tenants = Tenant::query()->get(['id']);

        if ($tenants->isEmpty() || $egpId === null) {
            $this->command?->warn('LoyaltySeeder: tenants or EGP missing.');

            return;
        }

        $created = 0;

        foreach ($tenants as $tenant) {
            $program = LoyaltyProgram::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->where('code', 'EG-REWARDS')
                ->first();

            if ($program === null) {
                $program = new LoyaltyProgram;
                $program->tenant_id = $tenant->id;
                $program->code = 'EG-REWARDS';
                $program->public_id = (string) Str::uuid();
                $created++;
            }

            $program->status = LoyaltyProgramStatus::ACTIVE;
            $program->is_active = 1;
            $program->is_default = 1;
            $program->points_per_currency_unit = '1.0000';
            $program->currency_per_point_redemption = '0.0100';
            $program->min_redemption_points = 100;
            $program->max_redemption_percentage = '30.00';
            $program->points_expiry_days = 365;
            $program->first_order_bonus = 50;
            $program->referral_bonus = 100;
            $program->birthday_bonus = 75;
            $program->review_published_bonus = 25;
            $program->starts_at = $this->seedNow()->subMonth();
            $program->ends_at = null;
            $program->timezone = 'Africa/Cairo';
            $program->currency_id = $egpId;
            $program->translateOrNew('en')->name = 'Egypt Rewards';
            $program->translateOrNew('en')->slug = 'egypt-rewards';
            $program->translateOrNew('en')->description = 'Earn 1 point per 1 EGP spent. Redeem from 100 points.';
            $program->translateOrNew('ar')->name = 'مكافآت مصر';
            $program->translateOrNew('ar')->slug = 'egypt-rewards-ar';
            $program->translateOrNew('ar')->description = 'اكسب نقطة لكل جنيه مصري. الاستبدال يبدأ من ١٠٠ نقطة.';
            $program->save();
            if ($program->current_rule_version_id === null && ! LoyaltyProgramVersion::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)->where('loyalty_program_id', $program->id)->exists()) {
                $version = LoyaltyProgramVersion::create([
                    'public_id' => (string) Str::uuid(), 'tenant_id' => $tenant->id, 'loyalty_program_id' => $program->id,
                    'version_number' => 1, 'status' => LoyaltyProgramVersionStatus::ACTIVE, 'effective_from' => $program->starts_at,
                    'earn_numerator' => 1, 'earn_denominator' => 1, 'value_numerator' => 1, 'value_denominator' => 100,
                    'minimum_redemption_points' => 100, 'percentage_cap' => '30.00', 'expiry_days' => 365,
                    'first_order_bonus_enabled' => 1, 'first_order_bonus_points' => 50, 'tenant_timezone' => 'Africa/Cairo',
                ]);
                $program->update(['current_rule_version_id' => $version->id]);
            }
        }

        $this->seedStatistics('LoyaltySeeder', [
            'Programs created' => $created,
            'Programs in DB' => LoyaltyProgram::withoutGlobalScopes()->count(),
        ]);
    }
}
