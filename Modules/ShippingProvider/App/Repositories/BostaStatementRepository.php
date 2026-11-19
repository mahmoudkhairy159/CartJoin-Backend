<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Repositories;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Modules\ShippingProvider\App\Contracts\BostaStatementRepositoryInterface;
use Modules\ShippingProvider\App\Models\BostaStatementAllocation;
use Modules\ShippingProvider\App\Models\BostaStatementBatch;
use Modules\ShippingProvider\App\Models\BostaStatementBatchEntry;
use Modules\ShippingProvider\App\Models\BostaStatementEntry;
use Modules\ShippingProvider\App\Models\BostaStatementReview;

final class BostaStatementRepository implements BostaStatementRepositoryInterface
{
    private const LINKS = ['booking_id', 'shipment_id', 'order_id', 'payment_id'];

    public function batch(int $tenantId, int $bindingId, string $statementKey): ?BostaStatementBatch
    {
        return BostaStatementBatch::where('tenant_id', $tenantId)->where('binding_id', $bindingId)
            ->where('statement_key', $statementKey)->first();
    }

    public function findBatch(int $tenantId, int $batchId): BostaStatementBatch
    {
        return BostaStatementBatch::where('tenant_id', $tenantId)->whereKey($batchId)->firstOrFail();
    }

    public function batchEntries(int $tenantId, int $bindingId, int $batchId): iterable
    {
        return BostaStatementEntry::where('bosta_statement_entries.tenant_id', $tenantId)
            ->where('bosta_statement_entries.binding_id', $bindingId)
            ->join('bosta_statement_batch_entries as membership', function ($join): void {
                $join->on('membership.entry_id', '=', 'bosta_statement_entries.id')
                    ->on('membership.tenant_id', '=', 'bosta_statement_entries.tenant_id');
            })->where('membership.batch_id', $batchId)->orderBy('membership.position')
            ->get(['bosta_statement_entries.*']);
    }

    public function entries(int $tenantId, int $bindingId, array $sourceKeys): array
    {
        return BostaStatementEntry::where('tenant_id', $tenantId)->where('binding_id', $bindingId)
            ->whereIn('source_key', $sourceKeys)->get()->keyBy('source_key')->all();
    }

    public function entryEvidence(int $tenantId, int $entryId, bool $original = false): array
    {
        $review = BostaStatementReview::where('tenant_id', $tenantId)->where('entry_id', $entryId)
            ->orderBy('id', $original ? 'asc' : 'desc')->first();
        $evidence = $review ?? BostaStatementAllocation::where('tenant_id', $tenantId)->where('entry_id', $entryId)->first();

        return [
            ...array_fill_keys(self::LINKS, null),
            ...Arr::only($evidence?->getAttributes() ?? [], self::LINKS),
            'reason' => $review?->reason?->wireName(),
        ];
    }

    public function bookingEntries(int $tenantId, int $bindingId, int $bookingId): iterable
    {
        return BostaStatementEntry::where('bosta_statement_entries.tenant_id', $tenantId)
            ->where('bosta_statement_entries.binding_id', $bindingId)
            ->join('bosta_statement_allocations as allocation', function ($join): void {
                $join->on('allocation.entry_id', '=', 'bosta_statement_entries.id')
                    ->on('allocation.tenant_id', '=', 'bosta_statement_entries.tenant_id')
                    ->on('allocation.binding_id', '=', 'bosta_statement_entries.binding_id');
            })->where('allocation.booking_id', $bookingId)
            ->select(['bosta_statement_entries.type', 'bosta_statement_entries.amount'])->cursor();
    }

    public function batchReviews(int $tenantId, int $batchId): iterable
    {
        return BostaStatementReview::where('tenant_id', $tenantId)->where('batch_id', $batchId)
            ->whereNull('rechecked_by_id')->whereNotNull('reason')->orderBy('id')->get();
    }

    public function latestBookingReview(int $tenantId, int $bindingId, int $bookingId): ?BostaStatementReview
    {
        return BostaStatementReview::where('tenant_id', $tenantId)->where('binding_id', $bindingId)
            ->where('booking_id', $bookingId)->whereNull('entry_id')->latest('id')->first();
    }

    public function createBatch(array $attributes): BostaStatementBatch
    {
        return BostaStatementBatch::create($attributes);
    }

    public function createEntry(array $attributes): BostaStatementEntry
    {
        return BostaStatementEntry::create($attributes);
    }

    public function attach(int $tenantId, int $batchId, int $entryId, int $position): void
    {
        BostaStatementBatchEntry::create([
            'tenant_id' => $tenantId, 'batch_id' => $batchId, 'entry_id' => $entryId, 'position' => $position,
        ]);
    }

    public function allocate(array $attributes): void
    {
        BostaStatementAllocation::create($attributes);
    }

    public function review(array $attributes): void
    {
        BostaStatementReview::create($attributes);
    }

    public function attentionQuery(): Builder
    {
        return DB::table('bosta_statement_reviews as review')
            ->join('bosta_statement_batches as batch', function ($join): void {
                $join->on('batch.id', '=', 'review.batch_id')
                    ->on('batch.tenant_id', '=', 'review.tenant_id')
                    ->on('batch.binding_id', '=', 'review.binding_id');
            })
            ->whereNotNull('review.reason')
            ->whereNotExists(function (Builder $later): void {
                $later->selectRaw('1')->from('bosta_statement_reviews as later')
                    ->whereColumn('later.tenant_id', 'review.tenant_id')
                    ->whereColumn('later.binding_id', 'review.binding_id')
                    ->whereColumn('later.id', '>', 'review.id')
                    ->where(function (Builder $source): void {
                        $source->whereColumn('later.entry_id', 'review.entry_id')
                            ->orWhere(function (Builder $booking): void {
                                $booking->whereNull('later.entry_id')->whereNull('review.entry_id')
                                    ->whereColumn('later.booking_id', 'review.booking_id');
                            });
                    });
            })
            ->select('review.*', 'batch.statement_reference');
    }
}
