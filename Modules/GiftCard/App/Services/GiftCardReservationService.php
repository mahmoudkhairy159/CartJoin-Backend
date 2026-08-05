<?php
declare(strict_types=1);
namespace Modules\GiftCard\App\Services;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\GiftCard\App\Contracts\GiftCardRepositoryInterface;
use Modules\GiftCard\App\Contracts\GiftCardReservationRepositoryInterface;
use Modules\GiftCard\App\DTOs\GiftCardApplicationData;
use Modules\GiftCard\App\DTOs\GiftCardReservationResult;
use Modules\GiftCard\App\Enums\GiftCardReservationStatus;
use Modules\GiftCard\App\Enums\GiftCardStatus;
use Modules\GiftCard\App\Models\GiftCardReservation;
use Modules\GiftCard\App\Events\GiftCardReserved; use Modules\GiftCard\App\Events\GiftCardReservationReleased;
final class GiftCardReservationService
{
    public function __construct(private GiftCardRepositoryInterface $cards,private GiftCardReservationRepositoryInterface $reservations) {}
    public function reserve(int $tenantId,int $currencyId,string $payableTotal,array $applications,string $idempotencyKey,?int $cartId=null,?int $orderId=null): GiftCardReservationResult
    {
        return DB::transaction(function() use($tenantId,$currencyId,$payableTotal,$applications,$idempotencyKey,$cartId,$orderId): GiftCardReservationResult {
            $existing=$this->reservations->queryForTenant($tenantId)->where('idempotency_key','like',$idempotencyKey.':%')->orderBy('id')->get(); if($existing->isNotEmpty()){ $total=$existing->sum('amount'); return new GiftCardReservationResult($existing->all(),(string)$total,bcsub($payableTotal,(string)$total,2)); }
            $remaining=$payableTotal; $created=[];
            foreach(array_values($applications) as $index=>$application){ if(!$application instanceof GiftCardApplicationData) continue; if(bccomp($remaining,'0.00',2)<=0) break; $card=$this->cards->findByPublicId($tenantId,$application->publicId,true); if(!$card||$card->currency_id!==$currencyId||$card->lifecycle_status!==GiftCardStatus::ACTIVE) throw ValidationException::withMessages(['gift_cards'=>__('giftcard::app.unusable')]); $active=(string)$this->reservations->queryForTenant($tenantId)->where('gift_card_id',$card->id)->where('status',GiftCardReservationStatus::ACTIVE->value)->sum('amount'); $available=bcsub((string)$card->current_balance,$active,2); $amount=$this->minimum($application->requestedAmount,$available,$remaining); if(bccomp($amount,'0.00',2)<=0) throw ValidationException::withMessages(['gift_cards'=>__('giftcard::app.insufficient_balance')]); $created[]=GiftCardReservation::query()->create(['tenant_id'=>$tenantId,'gift_card_id'=>$card->id,'currency_id'=>$currencyId,'cart_id'=>$cartId,'order_id'=>$orderId,'amount'=>$amount,'status'=>GiftCardReservationStatus::ACTIVE->value,'idempotency_key'=>$idempotencyKey.':'.$index,'expires_at'=>now()->addMinutes((int)config('giftcard.reservation_ttl_minutes',30))]); $remaining=bcsub($remaining,$amount,2); }
            foreach($created as $reservation) GiftCardReserved::dispatch($tenantId,(string)$reservation->giftCard()->value('public_id'),(string)$reservation->amount,['reservation_id'=>$reservation->id,'order_id'=>$orderId]); return new GiftCardReservationResult($created,bcsub($payableTotal,$remaining,2),$remaining);
        },3);
    }
    public function release(int $tenantId,int $reservationId,bool $expired=false): GiftCardReservation { return DB::transaction(function() use($tenantId,$reservationId,$expired): GiftCardReservation { $r=$this->reservations->queryForTenant($tenantId)->whereKey($reservationId)->lockForUpdate()->firstOrFail(); if($r->status!==GiftCardReservationStatus::ACTIVE) return $r; $r->update(['status'=>$expired?GiftCardReservationStatus::EXPIRED->value:GiftCardReservationStatus::RELEASED->value,'released_at'=>now()]); GiftCardReservationReleased::dispatch($tenantId,(string)$r->giftCard()->value('public_id'),(string)$r->amount,['reservation_id'=>$r->id,'expired'=>$expired]); return $r; },3); }
    public function expireStale(int $tenantId,int $limit=500): int { $ids=$this->reservations->queryForTenant($tenantId)->where('status',GiftCardReservationStatus::ACTIVE->value)->where('expires_at','<=',now())->limit($limit)->pluck('id'); foreach($ids as $id) $this->release($tenantId,(int)$id,true); return $ids->count(); }
    private function minimum(string ...$amounts): string { $min=array_shift($amounts)??'0.00'; foreach($amounts as $amount) if(bccomp($amount,$min,2)<0)$min=$amount; return $min; }
}
