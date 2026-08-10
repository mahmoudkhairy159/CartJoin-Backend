<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Modules\GiftCard\App\Contracts\GiftCardRepositoryInterface;

final class ExportGiftCardsJob implements ShouldQueue
{
    use Dispatchable,InteractsWithQueue,Queueable,SerializesModels,TenantAwareJob;

    public function __construct(public readonly int $tenantId, public readonly int $actorId, public readonly string $exportId)
    {
        $this->onQueue((string) config('giftcard.queues.exports', 'exports'));
    }

    public function handle(GiftCardRepositoryInterface $cards): void
    {
        $stream = fopen('php://temp', 'w+');
        fputcsv($stream, ['public_id', 'masked_code', 'type', 'status', 'currency_id', 'initial_balance', 'current_balance', 'created_at']);
        $cards->queryForTenant($this->tenantId)->whereNull('legacy_quarantined_at')->orderBy('id')->chunk(500, function ($rows) use ($stream): void {
            foreach ($rows as $card) {
                fputcsv($stream, array_map([$this, 'safe'], [(string) $card->public_id, $card->masked_code, $card->card_type?->key() ?? (string) $card->card_type, $card->lifecycle_status?->key() ?? (string) $card->lifecycle_status, (string) $card->currency_id, (string) $card->initial_balance, (string) $card->current_balance, (string) $card->created_at]));
            }
        });
        rewind($stream);
        Storage::disk('local')->put('gift-card-exports/'.$this->tenantId.'/'.$this->exportId.'.csv', stream_get_contents($stream));
        fclose($stream);
    }

    private function safe(string $value): string
    {
        return preg_match('/^[=+\-@]/', $value) === 1 ? "'".$value : $value;
    }
}
