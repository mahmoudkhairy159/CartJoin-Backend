<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\GiftCard\App\Enums\GiftCardTransactionType;
use Modules\GiftCard\App\Events\GiftCardValueRestored;
use Modules\GiftCard\App\Models\OrderGiftCardRedemption;

final class GiftCardRestorationService
{
    public function __construct(private GiftCardLedgerService $ledger) {}

    public function restore(int $tenantId, int $redemptionId, string $amount, string $sourceEventKey): void
    {
        DB::transaction(function () use ($tenantId, $redemptionId, $amount, $sourceEventKey): void {
            $r = OrderGiftCardRedemption::query()->where('tenant_id', $tenantId)->with('giftCard')->whereKey($redemptionId)->lockForUpdate()->firstOrFail();
            $remaining = bcsub((string) $r->amount_used, (string) $r->restored_amount, 2);
            if (bccomp($amount, '0.00', 2) <= 0 || bccomp($amount, $remaining, 2) > 0) {
                throw ValidationException::withMessages(['amount' => __('giftcard::app.invalid_restoration')]);
            }
            $this->ledger->append($r->giftCard, GiftCardTransactionType::RESTORATION_CREDIT, $amount, 'restore:'.$sourceEventKey, $sourceEventKey, ['redemption_id' => $r->id]);
            $r->update(['restored_amount' => bcadd((string) $r->restored_amount, $amount, 2)]);
            GiftCardValueRestored::dispatch($tenantId, (string) $r->giftCard->public_id, $amount, ['redemption_id' => $r->id]);
        }, 3);
    }
}
