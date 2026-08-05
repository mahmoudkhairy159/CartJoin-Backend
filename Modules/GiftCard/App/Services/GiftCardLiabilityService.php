<?php
declare(strict_types=1);
namespace Modules\GiftCard\App\Services;
use Illuminate\Support\Collection;
use Modules\GiftCard\App\Contracts\GiftCardRepositoryInterface;
use Modules\GiftCard\App\Contracts\GiftCardReservationRepositoryInterface;
use Modules\GiftCard\App\Enums\GiftCardReservationStatus;
use Modules\GiftCard\App\Enums\GiftCardStatus;
final class GiftCardLiabilityService
{
    public function __construct(private GiftCardRepositoryInterface $cards,private GiftCardReservationRepositoryInterface $reservations) {}
    public function forTenant(int $tenantId): Collection { return $this->cards->queryForTenant($tenantId)->selectRaw('currency_id, SUM(initial_balance) issued, SUM(current_balance) available, SUM(CASE WHEN lifecycle_status = ? THEN current_balance ELSE 0 END) active_value',[GiftCardStatus::ACTIVE->value])->groupBy('currency_id')->get()->map(function($row) use($tenantId){$row->reserved=$this->reservations->queryForTenant($tenantId)->where('currency_id',$row->currency_id)->where('status',GiftCardReservationStatus::ACTIVE->value)->sum('amount'); return $row;}); }
    public function overview(): Collection { return \Modules\GiftCard\App\Models\GiftCard::query()->selectRaw('tenant_id, currency_id, COUNT(*) cards, SUM(current_balance) liability')->whereNull('legacy_quarantined_at')->groupBy('tenant_id','currency_id')->get(); }
}
