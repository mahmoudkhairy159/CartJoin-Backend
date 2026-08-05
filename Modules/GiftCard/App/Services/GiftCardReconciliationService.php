<?php
declare(strict_types=1);
namespace Modules\GiftCard\App\Services;
use Illuminate\Support\Collection;
use Modules\GiftCard\App\Contracts\GiftCardRepositoryInterface;
use Modules\GiftCard\App\Enums\GiftCardReservationStatus;
final class GiftCardReconciliationService
{
    public function __construct(private GiftCardRepositoryInterface $cards) {}
    public function forTenant(int $tenantId): Collection { return $this->cards->queryForTenant($tenantId)->withSum('transactions as ledger_balance','amount')->withSum(['reservations as active_reserved'=>fn($q)=>$q->where('status',GiftCardReservationStatus::ACTIVE->value)],'amount')->get()->filter(fn($card)=>bccomp((string)$card->current_balance,(string)($card->ledger_balance??'0.00'),2)!==0||bccomp((string)($card->active_reserved??'0.00'),(string)$card->current_balance,2)>0)->map(fn($card)=>['public_id'=>$card->public_id,'masked_code'=>$card->masked_code,'cached_balance'=>$card->current_balance,'ledger_balance'=>$card->ledger_balance??'0.00','active_reserved'=>$card->active_reserved??'0.00'])->values(); }
}
