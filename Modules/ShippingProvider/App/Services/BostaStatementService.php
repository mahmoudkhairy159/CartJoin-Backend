<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Modules\ShippingProvider\App\Contracts\BostaStatementRepositoryInterface;
use Modules\ShippingProvider\App\Contracts\BostaStatementServiceInterface;
use Modules\ShippingProvider\App\Enums\BostaStatementEntryType as EntryType;
use Modules\ShippingProvider\App\Enums\BostaStatementReviewReason as Reason;
use Modules\ShippingProvider\App\Models\BostaStatementReview;
use Modules\ShippingProvider\App\Repositories\BostaRemittanceRepository;
use Modules\TenantAdmin\App\Models\TenantAdmin;

final readonly class BostaStatementService implements BostaStatementServiceInterface
{
    public const VERSION = 2;

    private const REVIEW_LINKS = ['booking_id', 'shipment_id', 'order_id', 'payment_id'];

    public function __construct(
        private TenantContextInterface $context,
        private BostaRemittanceRepository $remittances,
        private BostaStatementRepositoryInterface $ledger,
        private BostaStatementEvidenceResolver $evidence,
    ) {}

    public function preview(TenantAdmin $actor, int $bindingId, string $reference, array $rows): array
    {
        return DB::transaction(fn () => $this->process($this->tenantId($actor), $bindingId, $reference, $rows, null));
    }

    public function import(TenantAdmin $actor, int $bindingId, string $reference, array $rows): array
    {
        $tenantId = $this->tenantId($actor);

        return DB::transaction(function () use ($tenantId, $bindingId, $reference, $rows, $actor): array {
            $this->lockTenant($tenantId);

            return $this->process($tenantId, $bindingId, $reference, $rows, (int) $actor->id);
        }, 3);
    }

    public function recheck(TenantAdmin $actor, int $batchId): array
    {
        $tenantId = $this->tenantId($actor);

        return DB::transaction(function () use ($tenantId, $batchId, $actor): array {
            $this->lockTenant($tenantId);
            $batch = $this->ledger->findBatch($tenantId, $batchId);
            $this->ensureBinding($tenantId, (int) $batch->binding_id, lock: true);

            return $this->recheckBatch($tenantId, (int) $batch->binding_id, $batchId, $batch->statement_reference, (int) $actor->id);
        }, 3);
    }

    public function paginateAttention(int $tenantId, int $perPage, int $page): LengthAwarePaginator
    {
        return $this->ledger->attentionQuery()->where('review.tenant_id', $tenantId)
            ->orderByDesc('review.id')->paginate(min(100, max(1, $perPage)), ['*'], 'page', max(1, $page));
    }

    private function process(int $tenantId, int $bindingId, string $reference, array $rows, ?int $actorId): array
    {
        $this->ensureBinding($tenantId, $bindingId, lock: $actorId !== null);

        $rows = $this->normalized($rows);
        $statementKey = hash('sha256', $reference);
        $hashes = array_column($rows, 'source_hash', 'source_key');
        ksort($hashes);
        $sourceHash = hash('sha256', json_encode($hashes, JSON_THROW_ON_ERROR));
        $batch = $this->ledger->batch($tenantId, $bindingId, $statementKey);
        $existing = $this->ledger->entries($tenantId, $bindingId, array_keys($hashes));
        $result = $this->result($bindingId, $reference, $batch?->id, $batch !== null);

        if ($batch !== null) {
            $this->assertSameSource($batch->source_hash, $sourceHash);
        }
        foreach ($existing as $key => $entry) {
            $this->assertSameSource($entry->source_hash, $hashes[$key]);
        }
        if ($batch === null && $actorId !== null) {
            $batch = $this->ledger->createBatch([
                'tenant_id' => $tenantId, 'binding_id' => $bindingId, 'version' => self::VERSION,
                'statement_reference' => $reference, 'statement_key' => $statementKey,
                'source_hash' => $sourceHash, 'submitted_by_id' => $actorId,
            ]);
            $result['batch_id'] = $batch->id;
        }
        $writeBatchId = $result['replayed'] ? null : $batch?->id;
        $bookings = [];
        foreach ($rows as $position => $row) {
            $entry = $existing[$row['source_key']] ?? null;
            if ($entry !== null) {
                if ($writeBatchId !== null) {
                    $this->ledger->attach($tenantId, $writeBatchId, $entry->id, $position);
                }
                $original = $this->ledger->entryEvidence($tenantId, $entry->id, original: true);
                $result['rows'][] = $this->displayRow($row, $original, 'replayed');
                if ($batch !== null && ! $result['recheck_available'] && Reason::tryFromWire($original['reason'])?->canRecheck()) {
                    $current = $this->ledger->entryEvidence($tenantId, $entry->id);
                    $result['recheck_available'] = Reason::tryFromWire($current['reason'])?->canRecheck() ?? false;
                }

                continue;
            }

            [$booking, $reason] = $this->matchRow($row, $bookings, $tenantId, $bindingId, $writeBatchId !== null);
            $result['rows'][] = $this->displayRow($row, [...$booking, 'reason' => $reason?->wireName()],
                $reason === null ? 'matched' : 'unmatched');
            $entryId = $writeBatchId === null ? null : $this->recordEntry($tenantId, $bindingId, $writeBatchId, $position, $row, $booking, $reason);
            if ($reason !== null) {
                $review = $this->review($row['tracking_number'], $booking, $reason);
                $this->recordReview($tenantId, $bindingId, $writeBatchId, $entryId, $review);
                $result['reviews'][] = $review;
                $result['recheck_available'] = $result['recheck_available'] || ($batch !== null && $reason->canRecheck());
            }
        }
        foreach ($bookings as $tracking => $booking) {
            if (! $booking['has_new_evidence']) {
                continue;
            }
            $review = $this->balanceReview((string) $tracking, $booking);
            $this->recordReview($tenantId, $bindingId, $writeBatchId, null, $review);
            if ($review['reason'] !== null) {
                $result['reviews'][] = $review;
            }
        }
        if ($result['replayed']) {
            foreach ($this->ledger->batchReviews($tenantId, $batch->id) as $review) {
                $result['reviews'][] = $this->displayReview($review);
            }
        }

        return $result;
    }

    private function recheckBatch(int $tenantId, int $bindingId, int $batchId, string $reference, int $actorId): array
    {
        $result = $this->result($bindingId, $reference, $batchId);
        $bookings = [];
        $resolvedBookingIds = [];
        foreach ($this->ledger->batchEntries($tenantId, $bindingId, $batchId) as $entry) {
            $row = [...Arr::only($entry->getAttributes(), ['line_reference', 'tracking_number', 'occurred_at', 'currency']),
                'type' => $entry->type->wireName(), 'amount' => $entry->amount];
            $current = $this->ledger->entryEvidence($tenantId, $entry->id);
            $reason = Reason::tryFromWire($current['reason']);
            $disposition = $reason === null ? 'replayed' : 'unmatched';

            if ($reason?->canRecheck()) {
                [$booking, $reason] = $this->matchRow($row, $bookings, $tenantId, $bindingId, true);
                $refreshed = [...Arr::only($booking, self::REVIEW_LINKS), 'reason' => $reason?->wireName()];
                if ($reason === null) {
                    $this->recordAllocation($tenantId, $bindingId, $entry->id, $booking);
                    $disposition = 'matched';
                }
                if ($refreshed !== $current) {
                    $this->recordReview($tenantId, $bindingId, $batchId, $entry->id,
                        $this->review($row['tracking_number'], $booking, $reason), $actorId);
                }
                $current = $refreshed;
            }

            $result['rows'][] = $this->displayRow($row, $current, $disposition);
            if ($reason === null && $current['booking_id'] !== null) {
                $resolvedBookingIds[$current['booking_id']] = true;
            }
            if ($reason !== null) {
                $result['reviews'][] = $this->review($row['tracking_number'], $current, $reason);
                $result['recheck_available'] = $result['recheck_available'] || $reason->canRecheck();
            }
        }
        foreach ($bookings as $tracking => $booking) {
            if ($booking['has_new_evidence']) {
                $this->recordReview($tenantId, $bindingId, $batchId, null, $this->balanceReview((string) $tracking, $booking), $actorId);
            }
        }
        foreach (array_keys($resolvedBookingIds) as $bookingId) {
            $review = $this->ledger->latestBookingReview($tenantId, $bindingId, $bookingId);
            if ($review?->reason !== null) {
                $result['reviews'][] = $this->displayReview($review);
            }
        }

        return $result;
    }

    private function result(int $bindingId, string $reference, ?int $batchId, bool $replayed = false): array
    {
        return ['version' => self::VERSION, 'binding_id' => $bindingId, 'statement_reference' => $reference,
            'batch_id' => $batchId, 'replayed' => $replayed, 'recheck_available' => false, 'rows' => [], 'reviews' => []];
    }

    private function normalized(array $rows): array
    {
        $normalized = [];
        foreach ($rows as $row) {
            $data = [
                'line_reference' => $row['line_reference'], 'tracking_number' => $row['tracking_number'],
                'occurred_at' => $row['occurred_at'], 'currency' => $row['currency'],
                'type' => $row['type'], 'amount' => bcadd($row['amount'], '0', 2),
            ];
            $normalized[] = [...$data, 'source_key' => hash('sha256', $data['line_reference']),
                'source_hash' => hash('sha256', json_encode($data, JSON_THROW_ON_ERROR))];
        }
        usort($normalized, fn (array $first, array $second): int => strcmp($first['line_reference'], $second['line_reference']));

        return $normalized;
    }

    private function bookingContext(int $tenantId, int $bindingId, string $tracking, bool $lock): array
    {
        $evidence = $this->evidence->resolve($tenantId, $bindingId, $tracking, $lock);
        $totals = array_fill_keys(array_map(fn (EntryType $type): string => $type->wireName(), EntryType::cases()), '0.00');
        if ($evidence['reason'] === null) {
            foreach ($this->ledger->bookingEntries($tenantId, $bindingId, $evidence['booking_id']) as $entry) {
                $type = $entry->type->wireName();
                $totals[$type] = bcadd($totals[$type], $entry->amount, 2);
            }
        }

        return [...$evidence, 'totals' => $totals, 'has_new_evidence' => false];
    }

    private function matchRow(array $row, array &$bookings, int $tenantId, int $bindingId, bool $lock): array
    {
        $tracking = $row['tracking_number'];
        $booking = $bookings[$tracking] ?? $this->bookingContext($tenantId, $bindingId, $tracking, $lock);
        $reason = $this->entryReason($row, $booking);
        if ($reason === null) {
            $type = $row['type'];
            $booking['totals'][$type] = bcadd($booking['totals'][$type], $row['amount'], 2);
            $booking['has_new_evidence'] = true;
        }
        $bookings[$tracking] = $booking;

        return [$booking, $reason];
    }

    private function entryReason(array $row, array $booking): ?Reason
    {
        if ($booking['reason'] !== null) {
            return $booking['reason'];
        }
        if ($row['occurred_at'] < $booking['collected_on']) {
            return Reason::TIMING_MISMATCH;
        }
        if ($row['type'] === EntryType::COLLECTION->wireName()) {
            if (bccomp($row['amount'], $booking['collected_amount'], 2) !== 0) {
                return Reason::CHARGE_MISMATCH;
            }
            if (bccomp($booking['totals']['collection'], '0', 2) > 0) {
                return Reason::DUPLICATE_COLLECTION;
            }
            if ($row['occurred_at'] !== $booking['collected_on']) {
                return Reason::TIMING_MISMATCH;
            }
        }

        return null;
    }

    private function balanceReview(string $tracking, array $booking): array
    {
        $totals = $booking['totals'];
        $expected = bcadd(bcsub($booking['collected_amount'], $totals['fee'], 2), $totals['adjustment'], 2);
        $variance = bcsub($totals['transfer'], $expected, 2);
        foreach ([$expected, $totals['transfer'], $variance] as $amount) {
            if (bccomp($amount, '99999999.99', 2) > 0 || bccomp($amount, '-99999999.99', 2) < 0) {
                return $this->review($tracking, $booking, Reason::INVALID_NET);
            }
        }
        $reason = bccomp($expected, '0', 2) < 0 ? Reason::INVALID_NET : match (bccomp($variance, '0', 2)) {
            -1 => Reason::TRANSFER_SHORT,
            1 => Reason::TRANSFER_OVERAGE,
            default => null,
        };

        return $this->review($tracking, $booking, $reason, $expected, $totals['transfer'], $variance);
    }

    private function review(string $tracking, array $booking, ?Reason $reason, ?string $expected = null, ?string $transfer = null, ?string $variance = null): array
    {
        return [...Arr::only($booking, self::REVIEW_LINKS), 'tracking_number' => $tracking, 'currency' => 'EGP',
            'expected_amount' => $expected, 'transfer_amount' => $transfer, 'variance_amount' => $variance, 'reason' => $reason?->wireName()];
    }

    private function recordEntry(int $tenantId, int $bindingId, int $batchId, int $position, array $row, array $booking, ?Reason $reason): int
    {
        $entry = $this->ledger->createEntry([
            ...$row, 'tenant_id' => $tenantId, 'binding_id' => $bindingId, 'batch_id' => $batchId,
            'type' => EntryType::fromWire($row['type']),
        ]);
        $this->ledger->attach($tenantId, $batchId, $entry->id, $position);
        if ($reason === null) {
            $this->recordAllocation($tenantId, $bindingId, $entry->id, $booking);
        }

        return $entry->id;
    }

    private function recordAllocation(int $tenantId, int $bindingId, int $entryId, array $booking): void
    {
        $this->ledger->allocate([
            ...Arr::only($booking, [...self::REVIEW_LINKS, 'observation_id']),
            'tenant_id' => $tenantId, 'binding_id' => $bindingId, 'entry_id' => $entryId,
        ]);
    }

    private function recordReview(int $tenantId, int $bindingId, ?int $batchId, ?int $entryId, array $review, ?int $recheckedById = null): void
    {
        if ($batchId !== null) {
            $this->ledger->review([
                ...$review, 'tenant_id' => $tenantId, 'binding_id' => $bindingId, 'batch_id' => $batchId,
                'entry_id' => $entryId, 'reason' => Reason::tryFromWire($review['reason']), 'rechecked_by_id' => $recheckedById,
            ]);
        }
    }

    private function displayReview(BostaStatementReview $review): array
    {
        return [...Arr::only($review->toArray(), [...self::REVIEW_LINKS, 'tracking_number', 'currency',
            'expected_amount', 'transfer_amount', 'variance_amount']), 'reason' => $review->reason?->wireName()];
    }

    private function displayRow(array $row, array $evidence, string $disposition): array
    {
        return [...Arr::except($row, ['source_key', 'source_hash']), ...Arr::only($evidence, [...self::REVIEW_LINKS, 'reason']),
            'disposition' => $disposition];
    }

    private function assertSameSource(string $existingHash, string $incomingHash): void
    {
        abort_unless(hash_equals($existingHash, $incomingHash), 409, __('shippingprovider::bosta.statement-conflict'));
    }

    private function ensureBinding(int $tenantId, int $bindingId, bool $lock): void
    {
        if (! $this->remittances->bindingExists($tenantId, $bindingId, $lock)) {
            throw new ModelNotFoundException;
        }
    }

    private function lockTenant(int $tenantId): void
    {
        if (! DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first()) {
            throw new ModelNotFoundException;
        }
    }

    private function tenantId(TenantAdmin $actor): int
    {
        $tenantId = $this->context->id();
        if ($tenantId === null || (int) $actor->tenant_id !== $tenantId) {
            throw new ModelNotFoundException;
        }
        if (! $actor->hasPermission('shipping-providers.reconcile-cod')) {
            throw new AuthorizationException;
        }

        return $tenantId;
    }
}
