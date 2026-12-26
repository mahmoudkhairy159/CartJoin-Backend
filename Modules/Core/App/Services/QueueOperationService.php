<?php

declare(strict_types=1);

namespace Modules\Core\App\Services;

use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\JobQueued;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\Core\App\Contracts\QueueOperationReference;
use Modules\Core\App\Contracts\QueueOperationRepositoryInterface;
use Modules\Core\App\Contracts\QueueOperationServiceInterface;
use Modules\Core\App\Enums\QueueOperationStatus;
use Throwable;

final readonly class QueueOperationService implements QueueOperationServiceInterface
{
    public function __construct(private QueueOperationRepositoryInterface $repository) {}

    public function list(?string $queue, ?QueueOperationStatus $status): CursorPaginator
    {
        return $this->repository->latestOperations($queue, $status);
    }

    public function observe(JobQueued|JobProcessing|JobProcessed|JobFailed|JobExceptionOccurred $event): void
    {
        try {
            $reference = null;
            if ($event instanceof JobQueued) {
                $payload = $event->payload();
                $uuid = $payload['uuid'] ?? null;
                $kind = $payload['displayName'] ?? '';
                $queue = $event->queue ?: config('queue.connections.'.$event->connectionName.'.queue', 'default');
                $candidate = $event->job instanceof QueueOperationReference ? $event->job->operationReference() : null;
                $reference = is_string($candidate) && Str::isUuid($candidate) ? $candidate : null;
                $attempt = 0;
                $status = QueueOperationStatus::QUEUED;
            } else {
                $uuid = $event->job->uuid();
                $kind = $event->job->resolveName();
                $queue = $event->job->getQueue();
                $attempt = $event->job->attempts();
                $status = match (true) {
                    $event instanceof JobFailed => QueueOperationStatus::FAILED,
                    $event instanceof JobProcessing => QueueOperationStatus::RUNNING,
                    $event instanceof JobExceptionOccurred, $event->job->isReleased() => QueueOperationStatus::RETRYING,
                    default => QueueOperationStatus::HANDLED,
                };
            }

            if (! is_string($uuid) || ! Str::isUuid($uuid) || $queue === 'search-telemetry' || $event->connectionName === 'sync') {
                return;
            }

            // Only persist class names. Payloads, tags and exception contents can contain personal data.
            $class = is_string($kind) ? class_basename($kind) : '';
            $safeKind = preg_match('/\A[A-Za-z_][A-Za-z0-9_]{0,159}\z/D', $class) ? $class : 'Queued job';
            $safeQueue = preg_match('/\\A[A-Za-z0-9._:-]{1,128}\\z/D', (string) $queue) ? $queue : 'other';
            $this->repository->record($uuid, $safeKind, $event->connectionName, $safeQueue, $status, $attempt, $reference);
        } catch (Throwable $exception) {
            Log::warning('Queue operation history write failed.', ['exception_type' => $exception::class]);
        }
    }
}
