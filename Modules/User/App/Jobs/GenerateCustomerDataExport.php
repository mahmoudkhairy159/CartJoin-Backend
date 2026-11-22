<?php

declare(strict_types=1);

namespace Modules\User\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Modules\User\App\Enums\UserExportJobStatus as Status;
use Modules\User\App\Models\User;
use Modules\User\App\Repositories\CustomerDataExportRepository;
use RuntimeException;

final class GenerateCustomerDataExport implements RunsWithoutTenancy, ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 900;

    public int $tries = 2;

    public function __construct(public readonly string $publicId)
    {
        $this->onQueue('exports');
    }

    public function uniqueId(): string
    {
        return $this->publicId;
    }

    public function handle(CustomerDataExportRepository $exports): void
    {
        $job = $exports->forJob($this->publicId)->firstOrFail();
        if ($job->status->isTerminal() || $job->isExpired()) {
            return;
        }

        $user = User::query()->whereKey($job->requester_id)->where('is_guest', 0)
            ->where('is_active', 1)->where('blocked', 0)
            ->where('token_version', $job->filters_snapshot['token_version'] ?? 0)->first();
        if ($user === null) {
            $job->update(['status' => Status::EXPIRED]);

            return;
        }
        $job->update(['status' => Status::PROCESSING, 'started_at' => now()]);
        $path = 'customer-data/'.$this->publicId.'.json';
        $disk = Storage::disk('local');
        $output = fopen('php://temp', 'w+b');
        if ($output === false) {
            throw new RuntimeException('Customer export could not allocate storage.');
        }
        try {
            fwrite($output, '{"profile":'.json_encode($user->only([
                'id', 'name', 'username', 'email', 'phone', 'preferable_language', 'created_at',
                'email_verified_at', 'phone_verified_at',
            ]), JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
            foreach ($exports->sections((int) $user->id) as $section => $rows) {
                fwrite($output, ','.json_encode($section, JSON_THROW_ON_ERROR).':[');
                $first = true;
                foreach ($rows as $row) {
                    fwrite($output, ($first ? '' : ',').json_encode($row, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
                    $first = false;
                }
                fwrite($output, ']');
            }
            fwrite($output, '}');
            rewind($output);
            if (! $disk->put($path, $output, 'private')) {
                throw new RuntimeException('Customer export could not write storage.');
            }
            $job->update(['status' => Status::COMPLETED, 'completed_at' => now(), 'storage_disk' => 'local', 'file_path' => $path]);
        } catch (\Throwable) {
            $disk->delete($path);
            throw new RuntimeException('Customer export could not be generated.');
        } finally {
            fclose($output);
        }
    }

    public function failed(): void
    {
        app(CustomerDataExportRepository::class)->forJob($this->publicId)->update(['status' => Status::FAILED->value]);
    }
}
