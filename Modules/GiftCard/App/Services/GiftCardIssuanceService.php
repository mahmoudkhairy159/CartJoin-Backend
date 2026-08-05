<?php
declare(strict_types=1);
namespace Modules\GiftCard\App\Services;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\GiftCard\App\DTOs\IssueGiftCardData;
use Modules\GiftCard\App\Enums\GiftCardStatus;
use Modules\GiftCard\App\Enums\GiftCardTransactionType;
use Modules\GiftCard\App\Enums\GiftCardType;
use Modules\GiftCard\App\Enums\GiftCardPolicyStatus;
use Modules\GiftCard\App\Models\GiftCard;
use Modules\GiftCard\App\Models\GiftCardPolicy;
use Modules\GiftCard\App\Events\GiftCardActivated;
final class GiftCardIssuanceService
{
    public function __construct(private GiftCardCodeService $codes,private GiftCardLedgerService $ledger,private GiftCardStateService $states) {}
    public function issueCompensatory(int $tenantId,IssueGiftCardData $data): GiftCard { return $this->issue($tenantId,$data,GiftCardType::COMPENSATORY,GiftCardStatus::ACTIVE); }
    public function issuePurchased(int $tenantId,IssueGiftCardData $data,string $purchaseSourceKey,?int $orderId=null): GiftCard { return $this->issue($tenantId,$data,GiftCardType::PURCHASED,GiftCardStatus::PENDING_PAYMENT,$purchaseSourceKey,$orderId); }
    private function issue(int $tenantId,IssueGiftCardData $data,GiftCardType $type,GiftCardStatus $status,?string $purchaseSourceKey=null,?int $orderId=null): GiftCard
    {
        if(bccomp($data->amount,'0.00',2)<=0) throw ValidationException::withMessages(['amount'=>__('giftcard::app.invalid_amount')]);
        return DB::transaction(function() use($tenantId,$data,$type,$status,$purchaseSourceKey,$orderId): GiftCard {
            $existing=GiftCard::query()->where('tenant_id',$tenantId)->where('idempotency_key',$data->idempotencyKey)->first(); if($existing) return $existing;
            $policy=GiftCardPolicy::query()->where('tenant_id',$tenantId)->where('card_type',$type->value)->where('status',GiftCardPolicyStatus::ACTIVE->value)->first();
            $raw=$this->codes->generate();
            $card=GiftCard::query()->create(['tenant_id'=>$tenantId,'public_id'=>(string)Str::uuid(),'card_type'=>$type->value,'code_digest'=>$this->codes->digest($tenantId,$raw),'code_prefix'=>$this->codes->prefix($raw),'code_last_four'=>$this->codes->lastFour($raw),'initial_balance'=>$data->amount,'current_balance'=>'0.00','currency_id'=>$data->currencyId,'lifecycle_status'=>$status->value,'purchaser_user_id'=>$data->purchaserUserId,'purchase_order_id'=>$orderId,'recipient_email'=>$data->recipientEmail,'recipient_name'=>$data->recipientName,'gift_message'=>$data->giftMessage,'policy_snapshot'=>$policy?->toArray()??[],'idempotency_key'=>$data->idempotencyKey,'purchase_source_key'=>$purchaseSourceKey,'activated_at'=>$status===GiftCardStatus::ACTIVE?now():null]);
            Cache::put('gift-card-delivery:'.$card->public_id,Crypt::encryptString($raw),now()->addDay());
            if($status===GiftCardStatus::ACTIVE) $this->ledger->append($card,GiftCardTransactionType::COMPENSATORY_CREDIT,$data->amount,'issue:'.$data->idempotencyKey,'issue:'.$data->idempotencyKey,['reason'=>$data->reason]);
            return $card->refresh();
        },3);
    }
    public function activatePurchased(int $tenantId,string $sourceEventKey): GiftCard
    {
        return DB::transaction(function() use($tenantId,$sourceEventKey): GiftCard { $card=GiftCard::query()->where('tenant_id',$tenantId)->where('purchase_source_key',$sourceEventKey)->lockForUpdate()->firstOrFail(); if($card->lifecycle_status===GiftCardStatus::ACTIVE) return $card; $this->states->transition($card,GiftCardStatus::PENDING_ACTIVATION); $this->ledger->append($card,GiftCardTransactionType::ACTIVATION_CREDIT,(string)$card->initial_balance,'activate:'.$sourceEventKey,$sourceEventKey); $this->states->transition($card,GiftCardStatus::ACTIVE); GiftCardActivated::dispatch($tenantId,(string)$card->public_id,(string)$card->initial_balance); return $card->refresh(); },3);
    }
}
