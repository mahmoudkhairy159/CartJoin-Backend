<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Repositories;

use DateTimeInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\GiftCard\App\Contracts\GiftCardSecurityRepositoryInterface;

final class GiftCardSecurityRepository implements GiftCardSecurityRepositoryInterface
{
    public function recordProof(int $tenantId, array $event): void
    {
        DB::table('gift_card_proof_events')->insert(['tenant_id' => $tenantId] + $event);
    }

    public function proofFailuresSince(int $tenantId, DateTimeInterface $since): Builder
    {
        return DB::table('gift_card_proof_events')->where('tenant_id', $tenantId)
            ->whereIn('outcome', ['rejected', 'limited'])->where('occurred_at', '>=', $since);
    }

    public function pruneProofsBefore(int $tenantId, DateTimeInterface $before): void
    {
        DB::table('gift_card_proof_events')->where('tenant_id', $tenantId)->where('occurred_at', '<', $before)->delete();
    }

    public function movementsSince(int $tenantId, DateTimeInterface $since): Builder
    {
        return DB::table('gift_card_transactions as t')->join('gift_cards as c', function ($join): void {
            $join->on('c.id', '=', 't.gift_card_id')->on('c.tenant_id', '=', 't.tenant_id');
        })->where('t.tenant_id', $tenantId)->whereNull('c.legacy_quarantined_at')->where('t.created_at', '>=', $since);
    }

    public function migrationCounts(?int $tenantId): array
    {
        $cards = DB::table('gift_cards')->when($tenantId !== null, fn ($query) => $query->where('tenant_id', $tenantId));
        $legacyColumn = Schema::hasColumn('gift_cards', 'code');
        $rawCount = $legacyColumn ? (clone $cards)->whereNotNull('code')->where('code', '!=', '')->count() : 0;

        return [
            'quarantined_cards' => (clone $cards)->whereNotNull('legacy_quarantined_at')->count(),
            'raw_code_rows_pending_cleanup' => $rawCount,
            'legacy_column_present' => $legacyColumn,
        ];
    }
}
