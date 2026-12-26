<?php

declare(strict_types=1);

namespace Modules\User\App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\User\App\Contracts\CustomerDataExportInterface;
use Modules\User\App\Contracts\CustomerDataExportRepositoryInterface;
use Modules\User\App\Contracts\UserRepositoryInterface;
use Modules\User\App\Enums\UserExportJobStatus;
use Modules\User\App\Enums\UserExportJobType;
use Modules\User\App\Jobs\GenerateCustomerDataExport;
use Modules\User\App\Models\User;
use Modules\User\App\Models\UserExportJob;
use Symfony\Component\HttpFoundation\StreamedResponse;

final readonly class CustomerDataExportService implements CustomerDataExportInterface
{
    public function __construct(
        private CustomerDataExportRepositoryInterface $exports,
        private UserRepositoryInterface $users,
        private AuditLogServiceInterface $audit,
    ) {}

    public function request(User $user, #[\SensitiveParameter] string $password): array
    {
        $job = DB::transaction(function () use ($user, $password): UserExportJob {
            $actor = $this->users->lockCentralCustomer((int) $user->id);
            abort_unless($actor && ! $actor->is_guest && $actor->token_version === $user->token_version, 401);
            if (! Hash::check($password, $actor->password)) {
                throw ValidationException::withMessages(['current_password' => __('validation.current_password')]);
            }
            $existing = $this->exports->forCustomer((int) $user->id)->latest('id')->first();
            if ($existing && ! $existing->isExpired() && $existing->status !== UserExportJobStatus::FAILED
                && $this->sameVersion($existing, $actor)) {
                if ($existing->status === UserExportJobStatus::QUEUED) {
                    GenerateCustomerDataExport::dispatch($existing->public_id)->afterCommit();
                }

                return $existing;
            }

            $job = new UserExportJob([
                'public_id' => Str::uuid()->toString(),
                'type' => UserExportJobType::CUSTOMER_PORTABILITY,
                'status' => UserExportJobStatus::QUEUED,
                'requester_guard' => 'user-api',
                'requester_id' => $actor->id,
                'filters_snapshot' => ['token_version' => $actor->token_version],
                'requested_at' => now(),
                'expires_at' => now()->addDay(),
            ]);
            $this->exports->persistRequest($job);
            $this->audit->recordTransactional(null, 'customer.data_export_requested', $job, [], $actor);
            GenerateCustomerDataExport::dispatch($job->public_id)->afterCommit();

            return $job;
        }, 3);

        return $this->present($job);
    }

    public function status(User $user): ?array
    {
        $job = $this->exports->forCustomer((int) $user->id)->latest('id')->first();

        return $job && $this->sameVersion($job, $user) ? $this->present($job) : null;
    }

    public function download(User $user, string $id): StreamedResponse
    {
        $job = $this->exports->forCustomer((int) $user->id)->where('public_id', $id)->firstOrFail();
        abort_unless($this->sameVersion($job, $user) && $job->status === UserExportJobStatus::COMPLETED
            && ! $job->isExpired() && $job->file_path && $job->storage_disk, 404);
        $disk = Storage::disk($job->storage_disk);
        abort_unless($disk->exists($job->file_path), 404);

        return $disk->download($job->file_path, 'cartjoin-customer-data.json', [
            'Content-Type' => 'application/json',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function sameVersion(UserExportJob $job, User $user): bool
    {
        return (int) ($job->filters_snapshot['token_version'] ?? 0) === (int) $user->token_version;
    }

    private function present(UserExportJob $job): array
    {
        return [
            'id' => $job->public_id,
            'status' => $job->isExpired() ? 'expired' : strtolower($job->status->name),
            'expires_at' => $job->expires_at?->toIso8601String(),
        ];
    }
}
