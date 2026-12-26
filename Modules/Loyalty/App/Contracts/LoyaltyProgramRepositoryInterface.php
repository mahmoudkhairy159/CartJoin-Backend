<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Modules\Loyalty\App\Models\LoyaltyProgram;
use Modules\Loyalty\App\Models\LoyaltyProgramVersion;
use Modules\Loyalty\App\Models\LoyaltyTier;

interface LoyaltyProgramRepositoryInterface
{
    public function queryForTenant(int $tenantId): Builder;

    public function findByPublicId(int $tenantId, string $publicId, bool $lock = false): ?LoyaltyProgram;

    public function findDefaultForTenant(int $tenantId, bool $lock = false): ?LoyaltyProgram;

    public function findActiveForTenant(int $tenantId, bool $lock = false): ?LoyaltyProgram;

    public function versionQueryForTenant(int $tenantId): Builder;

    public function findVersionByPublicId(int $tenantId, string $publicId, bool $lock = false): ?LoyaltyProgramVersion;

    public function tierQueryForTenant(int $tenantId): Builder;

    public function findTierByPublicId(int $tenantId, string $publicId, bool $lock = false): ?LoyaltyTier;

    public function createProgram(array $attributes): LoyaltyProgram;

    public function createProgramVersion(array $attributes): LoyaltyProgramVersion;

    public function createTier(array $attributes): LoyaltyTier;

    public function updateProgram(LoyaltyProgram $record, array $values): void;

    public function updateProgramVersion(LoyaltyProgramVersion $record, array $values): void;

    public function updateTier(LoyaltyTier $record, array $values): void;

    public function saveTierTranslations(LoyaltyTier $tier, array $translations): void;
}
