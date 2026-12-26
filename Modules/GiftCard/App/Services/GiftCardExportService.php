<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Services;

use App\Support\ApiPagination;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\GiftCard\App\Contracts\GiftCardOperationsRepositoryInterface;
use Modules\GiftCard\App\Enums\GiftCardWorkStatus;
use Modules\GiftCard\App\Jobs\ExportGiftCardsJob;
use Modules\GiftCard\App\Models\GiftCardExport;
use Symfony\Component\HttpFoundation\StreamedResponse;

final readonly class GiftCardExportService
{
    public function __construct(private GiftCardOperationsRepositoryInterface $repository) {}

    public function queue(int $tenantId, int $actorId): string
    {
        $export = $this->repository->exports($tenantId)->create([
            'tenant_id' => $tenantId,
            'public_id' => (string) Str::uuid(),
            'actor_id' => $actorId,
            'status' => GiftCardWorkStatus::QUEUED->value,
        ]);
        ExportGiftCardsJob::dispatch($tenantId, $actorId, $export->public_id)->afterCommit();

        return $export->public_id;
    }

    public function status(int $tenantId, int $actorId, string $publicId): array
    {
        $export = $this->repository->exports($tenantId)->where('actor_id', $actorId)->where('public_id', $publicId)->firstOrFail();

        return $this->project($export);
    }

    public function recent(int $tenantId, int $actorId, array $filters): LengthAwarePaginator
    {
        return $this->repository->exports($tenantId)->where('actor_id', $actorId)->latest('id')->paginate(ApiPagination::limit($filters['per_page'] ?? 25));
    }

    public function project(GiftCardExport $export): array
    {
        return [
            'public_id' => $export->public_id,
            'status' => $export->expires_at?->isPast() ? 'expired' : $export->status->key(),
            'created_at' => $export->created_at?->toISOString(),
            'finished_at' => $export->finished_at?->toISOString(),
            'expires_at' => $export->expires_at?->toISOString(),
        ];
    }

    public function download(int $tenantId, int $actorId, string $publicId): StreamedResponse
    {
        $export = $this->status($tenantId, $actorId, $publicId);
        abort_unless($export['status'] === GiftCardWorkStatus::SUCCEEDED->key(), 404);
        $disk = Storage::disk('local');
        $path = self::path($tenantId, $publicId);
        abort_unless($disk->exists($path), 404);

        return $disk->download($path, 'gift-cards-'.$publicId.'.csv', ['Cache-Control' => 'private, no-store']);
    }

    public function recoverQueued(int $tenantId): void
    {
        $this->repository->exports($tenantId)->where('status', GiftCardWorkStatus::QUEUED->value)
            ->where('created_at', '<=', now()->subMinutes(5))->select('id', 'public_id', 'actor_id')
            ->chunkById(100, function ($exports) use ($tenantId): void {
                foreach ($exports as $export) {
                    ExportGiftCardsJob::dispatch($tenantId, (int) $export->actor_id, $export->public_id);
                }
            });
    }

    public function prune(int $tenantId): void
    {
        $this->repository->exports($tenantId)->whereNotNull('expires_at')->where('expires_at', '<=', now())
            ->select('id', 'public_id')->chunkById(100, function ($exports) use ($tenantId): void {
                foreach ($exports as $export) {
                    $disk = Storage::disk('local');
                    $path = self::path($tenantId, $export->public_id);
                    if ($disk->missing($path) || $disk->delete($path)) {
                        $this->repository->exports($tenantId)->whereKey($export->id)->delete();
                    }
                }
            });
    }

    public static function path(int $tenantId, string $publicId): string
    {
        return 'gift-card-exports/'.$tenantId.'/'.$publicId.'.csv';
    }
}
