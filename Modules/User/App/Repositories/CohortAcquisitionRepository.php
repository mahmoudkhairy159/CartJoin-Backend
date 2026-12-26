<?php

declare(strict_types=1);

namespace Modules\User\App\Repositories;

use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\User\App\Contracts\CohortAcquisitionRepositoryInterface;
use Modules\User\App\Enums\CustomerRegistrationOrigin;
use Modules\User\App\Models\User;

final class CohortAcquisitionRepository extends CustomBaseRepository implements CohortAcquisitionRepositoryInterface
{
    public function model(): string
    {
        return User::class;
    }

    public function registration(User $user): void
    {
        if ($user->is_guest) {
            return;
        }
        DB::table('customer_registration_facts')->insertOrIgnore([
            'user_id' => $user->id, 'origin_tenant_id' => $user->tenant_id,
            'origin_kind' => $user->tenant_id !== null ? CustomerRegistrationOrigin::STORE->value : ($user->registered_from === 'platform' ? CustomerRegistrationOrigin::PLATFORM->value : CustomerRegistrationOrigin::UNKNOWN->value),
            'is_test' => (int) config('reports.cohort_source_is_test', false), 'occurred_at' => now(), 'recorded_at' => now(),
        ]);
    }

    public function relationship(int $tenantId, int $userId): void
    {
        DB::table('customer_relationship_facts')->insertOrIgnore(['tenant_id' => $tenantId, 'user_id' => $userId,
            'is_test' => (int) config('reports.cohort_source_is_test', false), 'occurred_at' => now(), 'recorded_at' => now()]);
    }

    public function counts(?int $tenantId, string $from, string $end, string $asOf): array
    {
        $registration = DB::table('customer_registration_facts')->when($tenantId !== null, fn ($q) => $q->where('origin_tenant_id', $tenantId));
        $unknown = DB::table('users as u')->where('u.is_guest', 0)->where('u.created_at', '<', $asOf)->when($tenantId !== null, fn ($q) => $q->where('u.tenant_id', $tenantId))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('customer_registration_facts as f')->whereColumn('f.user_id', 'u.id'))->count();
        $relationship = DB::table('customer_relationship_facts')->when($tenantId !== null, fn ($q) => $q->where('tenant_id', $tenantId));
        $count = fn ($q) => (clone $q)->where('is_test', 0)->where('occurred_at', '>=', $from)->where('occurred_at', '<', $end)->where('recorded_at', '<', $asOf)->count();

        $unknownRelationships = DB::table('tenant_customers as r')->where('r.created_at', '<', $asOf)->when($tenantId !== null, fn ($q) => $q->where('r.tenant_id', $tenantId))->whereNotExists(fn ($q) => $q->selectRaw('1')->from('customer_relationship_facts as f')->whereColumn('f.user_id', 'r.user_id')->whereColumn('f.tenant_id', 'r.tenant_id'))->count();

        return ['registrations' => $count($registration), 'relationships' => $count($relationship), 'unknown_registration' => $unknown, 'unknown_relationships' => $unknownRelationships];
    }
}
