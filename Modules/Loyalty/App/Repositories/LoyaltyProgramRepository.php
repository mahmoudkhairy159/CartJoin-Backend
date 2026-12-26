<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Modules\Loyalty\App\Contracts\LoyaltyProgramRepositoryInterface;
use Modules\Loyalty\App\Enums\LoyaltyProgramStatus;
use Modules\Loyalty\App\Models\LoyaltyProgram;
use Modules\Loyalty\App\Models\LoyaltyProgramVersion;
use Modules\Loyalty\App\Models\LoyaltyTier;
use Modules\Loyalty\App\Repositories\Concerns\PersistsLoyaltyRecords;
use Modules\Loyalty\App\Repositories\Concerns\TenantScopedRepository;

final class LoyaltyProgramRepository extends TenantScopedRepository implements LoyaltyProgramRepositoryInterface
{
    use PersistsLoyaltyRecords;

    public function model(): string
    {
        return LoyaltyProgram::class;
    }

    public function findByPublicId(int $tenantId, string $publicId, bool $lock = false): ?LoyaltyProgram
    {
        $query = $this->queryForTenant($tenantId)->where('public_id', $publicId);

        /** @var LoyaltyProgram|null $result */
        $result = ($lock ? $query->lockForUpdate() : $query)->first();

        return $result;
    }

    public function findDefaultForTenant(int $tenantId, bool $lock = false): ?LoyaltyProgram
    {
        $query = $this->queryForTenant($tenantId)
            ->where('is_default', 1)
            ->whereIn('status', [LoyaltyProgramStatus::ACTIVE->value, LoyaltyProgramStatus::PAUSED->value]);

        /** @var LoyaltyProgram|null $result */
        $result = ($lock ? $query->lockForUpdate() : $query)->first();

        return $result;
    }

    public function findActiveForTenant(int $tenantId, bool $lock = false): ?LoyaltyProgram
    {
        $query = $this->queryForTenant($tenantId)
            ->where('status', LoyaltyProgramStatus::ACTIVE->value)
            ->orderByDesc('is_default')
            ->orderBy('id');

        /** @var LoyaltyProgram|null $result */
        $result = ($lock ? $query->lockForUpdate() : $query)->first();

        return $result;
    }

    public function versionQueryForTenant(int $tenantId): Builder
    {
        return LoyaltyProgramVersion::query()->where('tenant_id', $tenantId);
    }

    public function findVersionByPublicId(int $tenantId, string $publicId, bool $lock = false): ?LoyaltyProgramVersion
    {
        $query = $this->versionQueryForTenant($tenantId)->where('public_id', $publicId);

        /** @var LoyaltyProgramVersion|null $result */
        $result = ($lock ? $query->lockForUpdate() : $query)->first();

        return $result;
    }

    public function tierQueryForTenant(int $tenantId): Builder
    {
        return LoyaltyTier::query()->where('tenant_id', $tenantId);
    }

    public function findTierByPublicId(int $tenantId, string $publicId, bool $lock = false): ?LoyaltyTier
    {
        $query = $this->tierQueryForTenant($tenantId)->where('public_id', $publicId);

        /** @var LoyaltyTier|null $result */
        $result = ($lock ? $query->lockForUpdate() : $query)->first();

        return $result;
    }

    public function createProgram(array $attributes): LoyaltyProgram
    {
        $record = new LoyaltyProgram($attributes);
        $this->persist($record);

        return $record;
    }

    public function createProgramVersion(array $attributes): LoyaltyProgramVersion
    {
        $record = new LoyaltyProgramVersion($attributes);
        $this->persist($record);

        return $record;
    }

    public function createTier(array $attributes): LoyaltyTier
    {
        $record = new LoyaltyTier($attributes);
        $this->persist($record);

        return $record;
    }

    public function updateProgram(LoyaltyProgram $record, array $values): void
    {
        $this->persist($record->fill($values));
    }

    public function updateProgramVersion(LoyaltyProgramVersion $record, array $values): void
    {
        $this->persist($record->fill($values));
    }

    public function updateTier(LoyaltyTier $record, array $values): void
    {
        $this->persist($record->fill($values));
    }

    public function saveTierTranslations(LoyaltyTier $tier, array $translations): void
    {
        $existing = $tier->translations()->where('tenant_id', $tier->tenant_id)
            ->lockForUpdate()->get()->keyBy('locale');

        foreach ($translations as $data) {
            $locale = $data['locale'];
            $translation = $existing->get($locale) ?? $tier->translations()->make([
                'tenant_id' => $tier->tenant_id,
                'locale' => $locale,
            ]);
            $this->persist($translation->fill(array_intersect_key($data, ['name' => true, 'description' => true])));
            $existing->put($locale, $translation);
        }
    }
}
