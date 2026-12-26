<?php

declare(strict_types=1);

namespace Modules\User\App\Repositories;

use App\Support\PhoneNormalizer;
use Illuminate\Database\Query\Builder;
use Modules\User\App\Contracts\CustomerIdentityAuditRepositoryInterface;
use Modules\User\App\Models\User;
use Prettus\Repository\Eloquent\BaseRepository;

/** Explicit console-only central read: includes inactive/deleted legacy identities. */
final class CustomerIdentityAuditRepository extends BaseRepository implements CustomerIdentityAuditRepositoryInterface
{
    public function model(): string
    {
        return User::class;
    }

    public function summarize(): array
    {
        $identities = null;
        foreach (['email', 'username', 'phone', 'normalized_phone'] as $column) {
            $part = $this->customers()
                ->select(['id', 'tenant_id'])
                ->selectRaw("LOWER(TRIM({$column})) AS identity_key")
                ->whereNotNull($column)
                ->whereRaw("TRIM({$column}) <> ''");
            $identities = $identities === null ? $part : $identities->unionAll($part);
        }

        $collisions = $this->model->getConnection()->query()->fromSub($identities, 'identity_candidates')
            ->select('identity_key')
            ->selectRaw('COUNT(DISTINCT id) AS accounts')
            ->selectRaw('COUNT(DISTINCT tenant_id) AS tenants')
            ->groupBy('identity_key')
            ->havingRaw('COUNT(DISTINCT id) > 1');

        $summary = $this->model->getConnection()->query()->fromSub($collisions, 'identity_collisions')
            ->selectRaw('COUNT(*) AS collision_groups')
            ->selectRaw('COALESCE(SUM(CASE WHEN tenants > 1 THEN 1 ELSE 0 END), 0) AS cross_tenant_collision_groups')
            ->first();

        $invalidPhoneRows = 0;
        $missingIdentityRows = 0;
        $this->customers()->select(['id', 'email', 'username', 'phone', 'normalized_phone'])
            ->orderBy('id')->chunkById(500, function ($rows) use (&$invalidPhoneRows, &$missingIdentityRows): void {
                foreach ($rows as $row) {
                    $phone = trim((string) $row->phone);
                    $normalized = PhoneNormalizer::normalizePhone($phone);
                    if (($phone !== '' || $row->normalized_phone !== null)
                        && ($normalized === null || $normalized !== $phone || $normalized !== $row->normalized_phone)) {
                        $invalidPhoneRows++;
                    }
                    if (trim((string) $row->email) === '' && trim((string) $row->username) === '' && $phone === '') {
                        $missingIdentityRows++;
                    }
                }
            });

        return [
            'customer_accounts' => $this->customers()->count(),
            'guest_records_excluded' => $this->model->getConnection()->table('users')->where('is_guest', 1)->count(),
            'collision_groups' => (int) $summary->collision_groups,
            'cross_tenant_collision_groups' => (int) $summary->cross_tenant_collision_groups,
            'phone_rows_requiring_normalization' => $invalidPhoneRows,
            'accounts_without_login_identity' => $missingIdentityRows,
        ];
    }

    private function customers(): Builder
    {
        return $this->model->getConnection()->table('users')
            ->where(fn (Builder $query) => $query->where('is_guest', 0)->orWhereNull('is_guest'));
    }
}
