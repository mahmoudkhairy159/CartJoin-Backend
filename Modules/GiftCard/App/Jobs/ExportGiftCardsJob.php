<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Storage;
use Modules\GiftCard\App\Contracts\GiftCardOperationsRepositoryInterface;
use Modules\GiftCard\App\Contracts\GiftCardRepositoryInterface;
use Modules\GiftCard\App\Enums\GiftCardWorkStatus;
use Modules\GiftCard\App\Services\GiftCardExportService;
use RuntimeException;
use Throwable;

final class ExportGiftCardsJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, TenantAwareJob;

    public int $tries = 4;

    public int $uniqueFor = 900;

    public function __construct(public readonly int $tenantId, public readonly int $actorId, public readonly string $exportId)
    {
        $this->onQueue((string) config('giftcard.queues.exports', 'exports'));
    }

    public function uniqueId(): string
    {
        return $this->tenantId.':'.$this->exportId;
    }

    public function handle(GiftCardRepositoryInterface $cards, GiftCardOperationsRepositoryInterface $operations): void
    {
        $export = $operations->exports($this->tenantId)->firstOrCreate([
            'tenant_id' => $this->tenantId,
            'public_id' => $this->exportId,
        ], ['actor_id' => $this->actorId, 'status' => GiftCardWorkStatus::QUEUED->value]);
        if ($export->status === GiftCardWorkStatus::SUCCEEDED) {
            return;
        }
        $export->update(['status' => GiftCardWorkStatus::RUNNING]);

        $stream = fopen('php://temp', 'w+');
        if ($stream === false) {
            throw new RuntimeException('Could not open the gift-card export stream.');
        }
        try {
            fputcsv($stream, ['public_id', 'masked_code', 'type', 'status', 'currency_id', 'initial_balance', 'current_balance', 'created_at'], escape: '');
            $cards->queryForTenant($this->tenantId)->whereNull('legacy_quarantined_at')
                ->chunkById(500, function ($rows) use ($stream): void {
                    foreach ($rows as $card) {
                        fputcsv($stream, array_map([$this, 'safe'], [
                            (string) $card->public_id,
                            $card->masked_code,
                            $card->card_type?->key() ?? '',
                            $card->lifecycle_status?->key() ?? '',
                            (string) $card->currency_id,
                            \Modules\BaseModule\App\Support\ExportMoney::format($card->initial_balance),
                            \Modules\BaseModule\App\Support\ExportMoney::format($card->current_balance),
                            (string) $card->created_at,
                        ]), escape: '');
                    }
                });
            rewind($stream);
            $written = Storage::disk('local')->put(GiftCardExportService::path($this->tenantId, $this->exportId), $stream);
            if (! $written) {
                throw new RuntimeException('Could not store the gift-card export.');
            }
            $export->update([
                'status' => GiftCardWorkStatus::SUCCEEDED,
                'finished_at' => now(),
                'expires_at' => now()->addDays(7),
            ]);
        } finally {
            fclose($stream);
        }
    }

    public function failed(?Throwable $exception): void
    {
        app(GiftCardOperationsRepositoryInterface::class)->exports($this->tenantId)->where('public_id', $this->exportId)
            ->where('status', '!=', GiftCardWorkStatus::SUCCEEDED->value)->update([
                'status' => GiftCardWorkStatus::FAILED->value,
                'finished_at' => now(),
                'expires_at' => now()->addDays(7),
            ]);
    }

    private function safe(string $value): string
    {
        return preg_match('/^[\s]*[=+\-@]/', $value) === 1
            && ! preg_match('/^-?[\d,]+\.\d{2}$/D', $value) ? "'".$value : $value;
    }
}
