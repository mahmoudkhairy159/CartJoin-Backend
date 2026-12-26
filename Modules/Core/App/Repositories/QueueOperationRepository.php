<?php

declare(strict_types=1);

namespace Modules\Core\App\Repositories;

use Illuminate\Contracts\Pagination\CursorPaginator;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Core\App\Contracts\QueueOperationRepositoryInterface;
use Modules\Core\App\Enums\QueueOperationStatus;
use Modules\Core\App\Models\QueueOperation;

final class QueueOperationRepository extends CustomBaseRepository implements QueueOperationRepositoryInterface
{
    public function model(): string
    {
        return QueueOperation::class;
    }

    public function record(string $uuid, string $kind, string $connection, string $queue, QueueOperationStatus $status, int $attempt, ?string $reference): void
    {
        $row = QueueOperation::query()->firstOrCreate(['uuid' => $uuid], [
            'kind' => $kind, 'connection' => $connection, 'queue' => $queue, 'status' => $status, 'attempts' => $attempt,
            'operation_reference' => $reference,
        ]);

        if ($reference !== null && $row->operation_reference === null) {
            QueueOperation::query()->whereKey($row->id)->whereNull('operation_reference')->update(['operation_reference' => $reference]);
        }

        if ($row->wasRecentlyCreated) {
            return;
        }

        QueueOperation::query()->whereKey($row->id)
            ->where(fn ($query) => $query->where('attempts', '<', $attempt)
                ->orWhere(fn ($sameAttempt) => $sameAttempt->where('attempts', $attempt)->where('status', '<', $status->value)))
            ->update(['status' => $status->value, 'attempts' => $attempt]);
    }

    public function latestOperations(?string $queue, ?QueueOperationStatus $status): CursorPaginator
    {
        return QueueOperation::query()
            ->when($queue !== null, fn ($query) => $query->where('queue', $queue))
            ->when($status !== null, fn ($query) => $query->where('status', $status->value))
            ->orderByDesc('id')->cursorPaginate(25)
            ->through(fn (QueueOperation $row) => [
                'id' => $row->uuid, 'kind' => $row->kind, 'queue' => $row->queue, 'reference' => $row->operation_reference,
                'status' => $row->status->wireName(), 'attempts' => $row->attempts,
                'created_at' => $row->created_at->toIso8601String(), 'updated_at' => $row->updated_at->toIso8601String(),
            ]);
    }

    public function prune(): void
    {
        $cutoff = now()->subDays(30);
        $batches = 0;
        QueueOperation::query()->where('updated_at', '<', $cutoff)->chunkById(1000, function ($rows) use ($cutoff, &$batches): bool {
            QueueOperation::query()->whereKey($rows->modelKeys())->where('updated_at', '<', $cutoff)->delete();

            return ++$batches < 20;
        }, column: 'id');
    }
}
